-- ──────────────────────────────────────────────────────────────────
-- MIGRACJA DOGANIAJACA, czesc 1: rdzen importu
--
-- Te obiekty powstaly wprost w bazie, w trakcie walki z limitem czasu
-- zapytania przy 84 666 ofertach, i nigdy nie trafily do repozytorium.
-- Efekt: git NIE potrafil odtworzyc dzialajacej bazy - zabraklo
-- dokladnie tego, bez czego import nie rusza.
--
-- Tresc jest zrzutem stanu z bazy, nie nowym kodem. Wszystko jest
-- idempotentne (create or replace, if not exists), wiec ponowne
-- wykonanie na dzialajacej bazie niczego nie zmienia.
-- ──────────────────────────────────────────────────────────────────

-- Kolejka pozycji do przeliczenia po scaleniu partii.
-- UNLOGGED swiadomie: przy restarcie bazy tracimy kolejke, ale import
-- jest idempotentny, wiec kolejny przebieg i tak ja odtworzy. W zamian
-- nie placimy za WAL przy kilkudziesieciu tysiacach wierszy.
create unlogged table if not exists public.import_dotkniete (
  ksiazka_id bigint primary key
);
alter table public.import_dotkniete enable row level security;

CREATE OR REPLACE FUNCTION public.scal_partia(p_zrodlo text, p_limit integer DEFAULT 5000)
 RETURNS TABLE(przerobione bigint, pozostalo bigint)
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    n bigint;
    brakujace text;
begin
    drop table if exists partia;
    create temporary table partia on commit drop as
    select id from public.import_oferty
     where zrodlo = p_zrodlo
     order by id
     limit p_limit;

    create index on partia (id);

    select count(*) into n from partia;
    if n = 0 then
        przerobione := 0;
        select count(*) into pozostalo from public.import_oferty where zrodlo = p_zrodlo;
        return next;
        return;
    end if;

    -- 0. KONTROLA SKLEPOW - przed czymkolwiek innym.
    --
    -- Do tej pory zlaczenie "join sklepy" przy braku wiersza sklepu
    -- po prostu nie znajdowalo dopasowania i oferty wypadaly po cichu.
    -- Przy pierwszym imporcie TaniaKsiazka dalo to 145 749 nowych
    -- ksiazek, zero ofert i komunikat o sukcesie. Cicha utrata calego
    -- feedu jest gorsza niz przerwany import.
    select string_agg(distinct i.sklep, ', ')
      into brakujace
      from public.import_oferty i
      join partia p on p.id = i.id
     where i.sklep <> ''
       and not exists (
             select 1 from public.sklepy s
              where s.slug = public.slug_ksiazki(i.sklep)
           );

    if brakujace is not null then
        raise exception
          'Brak wiersza w tabeli sklepy dla: %. Wywolaj scal_sklepy() PRZED scalaniem - bez tego zlaczenie po cichu odrzuci wszystkie oferty tego feedu.',
          brakujace;
    end if;

    -- 1. dopasowanie po numerze
    update public.import_oferty i
       set ksiazka_id = k.id
      from public.ksiazki k, partia p
     where i.id = p.id
       and i.ksiazka_id is null
       and i.isbn <> ''
       and k.isbn = i.isbn;

    -- 2. dopasowanie po tytule I autorze razem
    with dopasowania as (
        select distinct on (i.id) i.id as import_id, k.id as ksiazka_id
          from public.import_oferty i
          join partia p on p.id = i.id
          join public.ksiazki k
            on public.normalizuj(k.tytul) = public.normalizuj(i.tytul)
         where i.ksiazka_id is null
           and i.tytul <> ''
           and i.autor <> ''
           and coalesce(k.autor_tekst, '') <> ''
           and public.autor_pasuje(i.autor, k.autor_tekst)
         order by i.id, k.ofert desc, k.id
    )
    update public.import_oferty i
       set ksiazka_id = d.ksiazka_id
      from dopasowania d
     where i.id = d.import_id;

    -- 3. nowe pozycje katalogu
    perform public.scal_nowe_partia();

    -- 4. oferty
    insert into public.oferty
        (ksiazka_id, sklep_id, format, cena, cena_katalogowa, url, zewn_id, zrodlo, dostepna, zebrano)
    select distinct on (i.ksiazka_id, s.id, i.format, i.zewn_id)
           i.ksiazka_id, s.id, i.format, i.cena, i.cena_katalogowa,
           i.url, nullif(i.zewn_id, ''), i.zrodlo, true, now()
      from public.import_oferty i
      join partia p on p.id = i.id
      join public.sklepy s on s.slug = public.slug_ksiazki(i.sklep)
     where i.ksiazka_id is not null
     order by i.ksiazka_id, s.id, i.format, i.zewn_id, i.cena
    on conflict (ksiazka_id, sklep_id, format, coalesce(zewn_id, ''))
    do update set cena            = excluded.cena,
                  cena_katalogowa = excluded.cena_katalogowa,
                  url             = excluded.url,
                  zrodlo          = excluded.zrodlo,
                  dostepna        = true,
                  zebrano         = now();

    -- 5. zapamietanie, co przeliczyc na koniec
    insert into public.import_dotkniete (ksiazka_id)
    select distinct i.ksiazka_id
      from public.import_oferty i
      join partia p on p.id = i.id
     where i.ksiazka_id is not null
    on conflict (ksiazka_id) do nothing;

    -- 6. porcja zrobiona
    delete from public.import_oferty i using partia p where i.id = p.id;

    przerobione := n;
    select count(*) into pozostalo from public.import_oferty where zrodlo = p_zrodlo;
    return next;
end $function$;

CREATE OR REPLACE FUNCTION public.scal_nowe_partia()
 RETURNS bigint
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    n bigint := 0;
    proba int := 0;
    dopisane bigint;
    nowy_slug text;
begin
    drop table if exists nowe_pozycje;
    create temporary table nowe_pozycje on commit drop as
    select distinct on (klucz)
           klucz, tytul, autor, isbn, okladka,
           public.slug_ksiazki(tytul, autor) as slug_bazowy,
           null::text as slug
      from (
        select case when i.isbn <> '' then 'i:' || i.isbn
                    else 't:' || public.normalizuj(i.tytul) || '|' || public.normalizuj(i.autor)
               end as klucz,
               i.tytul, i.autor, i.isbn, i.okladka
          from public.import_oferty i
          join partia p on p.id = i.id
         where i.ksiazka_id is null and i.tytul <> ''
      ) x
     order by klucz, length(tytul) desc;

    update nowe_pozycje set slug = slug_bazowy where slug is null;

    while proba < 5 loop
        insert into public.ksiazki (slug, tytul, autor_tekst, isbn, okladka_url, indeksowalna)
        select n2.slug, n2.tytul, nullif(n2.autor, ''), nullif(n2.isbn, ''),
               nullif(n2.okladka, ''), false
          from nowe_pozycje n2
         where not exists (select 1 from public.ksiazki k where k.slug = n2.slug)
        on conflict (slug) do nothing;

        get diagnostics dopisane = row_count;
        n := n + dopisane;

        delete from nowe_pozycje np using public.ksiazki k where k.slug = np.slug;
        exit when not exists (select 1 from nowe_pozycje);

        proba := proba + 1;
        nowy_slug := '-' || (proba + 1)::text;
        update nowe_pozycje set slug = slug_bazowy || nowy_slug
         where slug <> slug_bazowy || nowy_slug;
    end loop;

    update public.import_oferty i
       set ksiazka_id = k.id
      from public.ksiazki k, partia p
     where i.id = p.id and i.ksiazka_id is null
       and i.isbn <> '' and k.isbn = i.isbn;

    update public.import_oferty i
       set ksiazka_id = k.id
      from public.ksiazki k, partia p
     where i.id = p.id and i.ksiazka_id is null
       and i.tytul <> ''
       and public.normalizuj(k.tytul) = public.normalizuj(i.tytul)
       and public.autor_pasuje(i.autor, coalesce(k.autor_tekst, ''));

    return n;
end $function$;

CREATE OR REPLACE FUNCTION public.przelicz_partie(p_limit integer DEFAULT 5000)
 RETURNS TABLE(przeliczone bigint, pozostalo bigint)
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare n bigint;
begin
    drop table if exists do_przeliczenia;
    create temporary table do_przeliczenia on commit drop as
    select ksiazka_id from public.import_dotkniete order by ksiazka_id limit p_limit;
    create index on do_przeliczenia (ksiazka_id);

    select count(*) into n from do_przeliczenia;
    if n = 0 then
        przeliczone := 0; pozostalo := 0; return next; return;
    end if;

    -- Przeliczenie: liczba ofert, formaty, ceny, indeksowalnosc.
    with zliczone as (
        select d.ksiazka_id as id,
               count(o.id) filter (where o.dostepna) as ofert,
               array_agg(distinct o.format) filter (where o.dostepna) as formaty,
               -- najnizsza cena POMIJA uzywane i abonamenty
               min(o.cena) filter (
                   where o.dostepna and not o.plan and o.format <> 'uzywana'
               ) as cena_uczciwa,
               min(o.cena) filter (where o.dostepna) as cena_jakakolwiek,
               jsonb_object_agg(o.format, o.cena_min_formatu)
                   filter (where o.cena_min_formatu is not null) as ceny_min
          from do_przeliczenia d
          left join lateral (
              select o2.id, o2.dostepna, o2.plan, o2.format, o2.cena,
                     min(o2.cena) over (partition by o2.format) as cena_min_formatu
                from public.oferty o2
               where o2.ksiazka_id = d.ksiazka_id and o2.dostepna
          ) o on true
         group by d.ksiazka_id
    )
    update public.ksiazki k
       set ofert        = coalesce(z.ofert, 0),
           formaty      = coalesce(z.formaty, '{}'),
           cena_min     = coalesce(z.cena_uczciwa, z.cena_jakakolwiek),
           ceny_min     = coalesce(z.ceny_min, '{}'::jsonb),
           -- Znacznik "towar" ma pierwszenstwo nad liczba ofert.
           indeksowalna = coalesce(z.ofert, 0) > 0 and not k.towar,
           zaktualizowano  = now(),
           ceny_sprawdzone = now()
      from zliczone z
     where k.id = z.id;

    -- Historia cen dla tych samych pozycji.
    insert into public.ceny_dzien (ksiazka_id, format, dzien, cena_min, sklep_id)
    select distinct on (o.ksiazka_id, o.format)
           o.ksiazka_id, o.format, current_date, o.cena, o.sklep_id
      from public.oferty o
      join do_przeliczenia d on d.ksiazka_id = o.ksiazka_id
      join public.ksiazki k on k.id = o.ksiazka_id
     where o.dostepna and not o.plan and not k.towar
     order by o.ksiazka_id, o.format, o.cena
    on conflict (ksiazka_id, format, dzien)
    do update set cena_min = least(public.ceny_dzien.cena_min, excluded.cena_min),
                  sklep_id = case when excluded.cena_min < public.ceny_dzien.cena_min
                                  then excluded.sklep_id
                                  else public.ceny_dzien.sklep_id end;

    delete from public.import_dotkniete t
     using do_przeliczenia d
     where t.ksiazka_id = d.ksiazka_id;

    przeliczone := n;
    select count(*) into pozostalo from public.import_dotkniete;
    return next;
end $function$;

CREATE OR REPLACE FUNCTION public.scal_zakoncz(p_zrodlo text, p_od timestamp with time zone)
 RETURNS TABLE(etap text, ile bigint)
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare n bigint;
begin
    update public.oferty
       set dostepna = false
     where zrodlo = p_zrodlo and zebrano < p_od and dostepna;
    get diagnostics n = row_count;
    etap := 'ofert zniklych z feedu'; ile := n; return next;

    n := public.scal_plany();
    etap := 'ofert oznaczonych jako abonament'; ile := n; return next;
end $function$;


-- ──────────────────────────────────────────────────────────────────
-- POPRAWKA: scal_sklepy przy milionie rekordow
--
-- Pierwsza wersja liczyla slug_ksiazki() dla KAZDEGO rekordu tabeli
-- przejsciowej. Przy feedzie Empika to milion wywolan funkcji
-- tekstowej i przekroczony limit czasu zapytania - import przerywal
-- sie na "canceling statement due to statement timeout", zanim
-- cokolwiek scalil. Przy poprzednich feedach, stukrotnie mniejszych,
-- miescilo sie bez sladu problemu.
--
-- Teraz najpierw wyciagamy ROZNE nazwy sklepow, a funkcje liczymy
-- dla kilku wartosci zamiast dla miliona. W feedzie Empika rozna
-- nazwa jest dokladnie jedna.
-- ──────────────────────────────────────────────────────────────────
create or replace function public.scal_sklepy()
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare n bigint;
begin
    insert into public.sklepy (slug, nazwa)
    select public.slug_ksiazki(s.sklep), s.sklep
      from (select distinct i.sklep from public.import_oferty i where i.sklep <> '') s
    on conflict (slug) do nothing;

    get diagnostics n = row_count;
    return n;
end $$;

grant execute on function public.scal_sklepy() to service_role;
