-- ======================================================================
-- SCALANIE IMPORTU Z KATALOGIEM
-- ======================================================================

-- Oferta abonamentowa: cena dostepu, nie cena tej ksiazki.
alter table public.oferty add column if not exists plan boolean not null default false;

-- ----------------------------------------------------------------------
-- KROK 1: sklepy
-- ----------------------------------------------------------------------
create or replace function public.scal_sklepy()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
    insert into public.sklepy (slug, nazwa)
    select distinct public.slug_ksiazki(i.sklep), i.sklep
      from public.import_oferty i
     where i.sklep <> ''
    on conflict (slug) do nothing;
    get diagnostics n = row_count;
    return n;
end $$;

-- ----------------------------------------------------------------------
-- KROK 2: dopasowanie do istniejacego katalogu
--
-- Najpierw po numerze, bo to klucz mocny. Dopiero to, co zostalo,
-- probujemy dopasowac po tytule I autorze razem - nigdy po samym
-- tytule, bo tak powstal blad Ciern/Zarski.
-- ----------------------------------------------------------------------
create or replace function public.scal_dopasuj()
returns table (etap text, ile bigint)
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
    update public.import_oferty i
       set ksiazka_id = k.id
      from public.ksiazki k
     where i.ksiazka_id is null
       and i.isbn <> ''
       and k.isbn = i.isbn;
    get diagnostics n = row_count;
    etap := 'po numerze'; ile := n; return next;

    /*
     * Dopasowanie po tytule i autorze.
     *
     * DISTINCT ON zabezpiecza przed sytuacja, w ktorej kilka pozycji
     * katalogu ma ten sam znormalizowany tytul - bierzemy te z wieksza
     * liczba ofert, czyli zwykle wydanie glowne. Warunek autor_pasuje
     * jest nieuchylny: bez niego rozne ksiazki o tym samym tytule
     * zlalyby sie w jedna.
     */
    with dopasowania as (
        select distinct on (i.id) i.id as import_id, k.id as ksiazka_id
          from public.import_oferty i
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
    get diagnostics n = row_count;
    etap := 'po tytule i autorze'; ile := n; return next;
end $$;

-- ----------------------------------------------------------------------
-- KROK 3: zakladanie nowych pozycji katalogu
--
-- Pozycje grupujemy po kluczu: numer, a gdy go brak - znormalizowany
-- tytul z autorem. Dzieki temu jeden tytul w pieciu ksiegarniach daje
-- JEDNA pozycje katalogu z pieciona ofertami, a nie piec osobnych stron.
-- ----------------------------------------------------------------------
create or replace function public.scal_nowe()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare
    n bigint := 0;
    proba int := 0;
    dopisane bigint;
begin
    create temporary table nowe_pozycje on commit drop as
    select distinct on (klucz)
           klucz, tytul, autor, isbn, okladka,
           public.slug_ksiazki(tytul, autor) as slug_bazowy
      from (
        select case when i.isbn <> '' then 'i:' || i.isbn
                    else 't:' || public.normalizuj(i.tytul) || '|' || public.normalizuj(i.autor)
               end as klucz,
               i.tytul, i.autor, i.isbn, i.okladka
          from public.import_oferty i
         where i.ksiazka_id is null
           and i.tytul <> ''
      ) x
     order by klucz, length(tytul) desc;

    alter table nowe_pozycje add column slug text;
    update nowe_pozycje set slug = slug_bazowy;

    /*
     * Kolizje adresow.
     *
     * Rozne ksiazki potrafia dac ten sam adres - rozne wydania tego
     * samego tytulu albo dwoch autorow o tym samym nazwisku. Doklejamy
     * licznik, az adres bedzie wolny. Piec prob wystarcza z zapasem.
     */
    while proba < 5 loop
        insert into public.ksiazki (slug, tytul, autor_tekst, isbn, okladka_url, indeksowalna)
        select n.slug, n.tytul, nullif(n.autor, ''), nullif(n.isbn, ''),
               nullif(n.okladka, ''), false
          from nowe_pozycje n
         where not exists (select 1 from public.ksiazki k where k.slug = n.slug)
        on conflict (slug) do nothing;

        get diagnostics dopisane = row_count;
        n := n + dopisane;

        delete from nowe_pozycje np
         using public.ksiazki k
         where k.slug = np.slug;

        exit when not exists (select 1 from nowe_pozycje);

        proba := proba + 1;
        update nowe_pozycje set slug = slug_bazowy || '-' || (proba + 1)::text;
    end loop;

    -- Powiazanie swiezo zalozonych pozycji z wierszami importu.
    update public.import_oferty i
       set ksiazka_id = k.id
      from public.ksiazki k
     where i.ksiazka_id is null and i.isbn <> '' and k.isbn = i.isbn;

    update public.import_oferty i
       set ksiazka_id = k.id
      from public.ksiazki k
     where i.ksiazka_id is null
       and i.tytul <> ''
       and public.normalizuj(k.tytul) = public.normalizuj(i.tytul)
       and public.autor_pasuje(i.autor, coalesce(k.autor_tekst, ''));

    return n;
end $$;

-- ----------------------------------------------------------------------
-- KROK 4: oferty
-- ----------------------------------------------------------------------
create or replace function public.scal_oferty()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
    insert into public.oferty
        (ksiazka_id, sklep_id, format, cena, cena_katalogowa, url, zewn_id, zrodlo, dostepna, zebrano)
    select distinct on (i.ksiazka_id, s.id, i.format, i.zewn_id)
           i.ksiazka_id, s.id, i.format, i.cena, i.cena_katalogowa,
           i.url, nullif(i.zewn_id, ''), i.zrodlo, true, now()
      from public.import_oferty i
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
    get diagnostics n = row_count;
    return n;
end $$;

-- ----------------------------------------------------------------------
-- KROK 5: rozpoznanie cen abonamentowych
--
-- Audioteka podaje te sama kwote przy KAZDYM tytule - w podgladzie
-- feedu wszystkie 50 ofert mialo 22,90 zl. To nie jest cena ksiazki,
-- tylko oplata za dostep. Bez tego rozroznienia Audioteka wychodzilaby
-- jako "najtaniej" na tysiacach tytulow, a uzytkownik po kliknieciu
-- odkrywalby, ze musi wykupic abonament. Dokladnie ten rodzaj
-- obietnicy, ktory kosztuje zaufanie.
--
-- Regula: ta sama kwota u jednego sklepu przy wiecej niz 30 ROZNYCH
-- ksiazkach to cena planu, nie cena tytulu.
-- ----------------------------------------------------------------------
create or replace function public.scal_plany(prog int default 30)
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
    with podejrzane as (
        select o.sklep_id, o.cena
          from public.oferty o
         group by o.sklep_id, o.cena
        having count(distinct o.ksiazka_id) > prog
    )
    update public.oferty o
       set plan = true
      from podejrzane p
     where o.sklep_id = p.sklep_id and o.cena = p.cena and not o.plan;
    get diagnostics n = row_count;

    update public.sklepy s
       set abonament = true
     where not s.abonament
       and exists (select 1 from public.oferty o where o.sklep_id = s.id and o.plan);

    return n;
end $$;
