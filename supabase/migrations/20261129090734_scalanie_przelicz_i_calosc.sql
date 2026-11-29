-- ======================================================================
-- PRZELICZANIE POZYCJI I SPIECIE CALOSCI
-- ======================================================================

-- ----------------------------------------------------------------------
-- KROK 6: przeliczenie pozycji dotknietych importem
--
-- Najnizsza cena POMIJA egzemplarze uzywane i oferty abonamentowe.
-- "Najtaniej" w naglowku i w wynikach Google ma dotyczyc nowej ksiazki
-- kupionej bez abonamentu. Gdy nie ma nic innego - bierzemy, co jest.
-- ----------------------------------------------------------------------
create or replace function public.przelicz_ksiazki(p_ids bigint[] default null)
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
    with dotkniete as (
        select k.id from public.ksiazki k
         where p_ids is null or k.id = any(p_ids)
    ),
    zliczone as (
        select d.id,
               count(o.id) filter (where o.dostepna) as ofert,
               array_agg(distinct o.format) filter (where o.dostepna) as formaty,
               min(o.cena) filter (
                   where o.dostepna and not o.plan and o.format <> 'uzywana'
               ) as cena_uczciwa,
               min(o.cena) filter (where o.dostepna) as cena_jakakolwiek,
               jsonb_object_agg(o.format, o.cena_min_formatu)
                   filter (where o.cena_min_formatu is not null) as ceny_min
          from dotkniete d
          left join lateral (
              select o2.id, o2.dostepna, o2.plan, o2.format, o2.cena,
                     min(o2.cena) over (partition by o2.format) as cena_min_formatu
                from public.oferty o2
               where o2.ksiazka_id = d.id and o2.dostepna
          ) o on true
         group by d.id
    )
    update public.ksiazki k
       set ofert        = coalesce(z.ofert, 0),
           formaty      = coalesce(z.formaty, '{}'),
           cena_min     = coalesce(z.cena_uczciwa, z.cena_jakakolwiek),
           ceny_min     = coalesce(z.ceny_min, '{}'::jsonb),
           -- Do mapy strony i do indeksowania wpuszczamy tylko pozycje
           -- z ofertami. Puste strony rozcienczaja serwis w oczach Google.
           indeksowalna = coalesce(z.ofert, 0) > 0 and not z.towar,
           zaktualizowano  = now(),
           ceny_sprawdzone = now()
      from zliczone z
     where k.id = z.id;

    get diagnostics n = row_count;
    return n;
end $$;

-- ----------------------------------------------------------------------
-- KROK 7: historia cen
--
-- Jeden wiersz na ksiazke, format i dzien - najnizsza cena tego dnia.
-- Powtorne uruchomienie tego samego dnia nadpisuje wiersz, a nie
-- dokłada drugiego.
-- ----------------------------------------------------------------------
create or replace function public.zapisz_historie_cen()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
    insert into public.ceny_dzien (ksiazka_id, format, dzien, cena_min, sklep_id)
    select distinct on (o.ksiazka_id, o.format)
           o.ksiazka_id, o.format, current_date, o.cena, o.sklep_id
      from public.oferty o
     where o.dostepna and not o.plan
     order by o.ksiazka_id, o.format, o.cena
    on conflict (ksiazka_id, format, dzien)
    do update set cena_min = least(public.ceny_dzien.cena_min, excluded.cena_min),
                  sklep_id = case when excluded.cena_min < public.ceny_dzien.cena_min
                                  then excluded.sklep_id
                                  else public.ceny_dzien.sklep_id end;
    get diagnostics n = row_count;
    return n;
end $$;

-- ----------------------------------------------------------------------
-- CALOSC
--
-- Jedna transakcja: albo caly feed wchodzi do katalogu, albo nic.
-- Polowicznie wlany feed bylby gorszy niz brak importu, bo czesc
-- ksiazek mialaby ceny sprzed tygodnia obok dzisiejszych.
-- ----------------------------------------------------------------------
create or replace function public.scal_import(p_zrodlo text default null)
returns table (etap text, ile bigint)
language plpgsql security definer set search_path = ''
as $$
declare
    n bigint;
    start timestamptz := now();
    dotkniete bigint[];
begin
    if p_zrodlo is not null then
        delete from public.import_oferty where zrodlo <> p_zrodlo;
    end if;

    etap := 'wierszy w tabeli przejsciowej';
    select count(*) into ile from public.import_oferty;
    return next;

    n := public.scal_sklepy();
    etap := 'nowych sklepow'; ile := n; return next;

    for etap, ile in select * from public.scal_dopasuj() loop
        return next;
    end loop;

    n := public.scal_nowe();
    etap := 'nowych pozycji katalogu'; ile := n; return next;

    select count(*) into n from public.import_oferty where ksiazka_id is null;
    etap := 'niedopasowanych (pominiete)'; ile := n; return next;

    select array_agg(distinct ksiazka_id) into dotkniete
      from public.import_oferty where ksiazka_id is not null;

    n := public.scal_oferty();
    etap := 'ofert zapisanych'; ile := n; return next;

    /*
     * Oferty, ktorych w feedzie juz nie ma.
     *
     * Bez tego katalog pokazywalby ceny ksiazek wycofanych ze sprzedazy,
     * a uzytkownik po kliknieciu trafialby na puste strony sklepow.
     * Warunek po zrodle, zeby import jednej ksiegarni nie gasil ofert
     * pozostalych.
     */
    if p_zrodlo is not null then
        update public.oferty
           set dostepna = false
         where zrodlo = p_zrodlo and zebrano < start and dostepna;
        get diagnostics n = row_count;
        etap := 'ofert zniklych z feedu'; ile := n; return next;
    end if;

    n := public.scal_plany();
    etap := 'ofert oznaczonych jako abonament'; ile := n; return next;

    n := public.przelicz_ksiazki(dotkniete);
    etap := 'pozycji przeliczonych'; ile := n; return next;

    n := public.zapisz_historie_cen();
    etap := 'wpisow historii cen'; ile := n; return next;

    delete from public.import_oferty;
    etap := 'tabela przejsciowa wyczyszczona'; ile := 0; return next;
end $$;

revoke execute on function public.scal_import(text) from anon, authenticated, public;
revoke execute on function public.przelicz_ksiazki(bigint[]) from anon, authenticated, public;
revoke execute on function public.zapisz_historie_cen() from anon, authenticated, public;
revoke execute on function public.scal_plany(int) from anon, authenticated, public;
revoke execute on function public.scal_oferty() from anon, authenticated, public;
revoke execute on function public.scal_nowe() from anon, authenticated, public;
revoke execute on function public.scal_dopasuj() from anon, authenticated, public;
revoke execute on function public.scal_sklepy() from anon, authenticated, public;
