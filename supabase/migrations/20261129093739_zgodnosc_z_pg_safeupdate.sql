-- ======================================================================
-- ZGODNOSC Z pg_safeupdate
--
-- Pierwszy prawdziwy import wywalil sie na scalaniu:
--   BLAD SCALANIA: UPDATE requires a WHERE clause
--
-- Supabase wlacza dla rol API zabezpieczenie odrzucajace kazdy UPDATE
-- i DELETE bez klauzuli WHERE. Sluszne - jedna pomylka przepisalaby
-- cala tabele. Funkcje SECURITY DEFINER tez mu podlegaja, bo liczy sie
-- rola sesji, a nie wlasciciel funkcji. Testy uruchamiane jako wlasciciel
-- bazy tego nie wychwycily; wychwycil dopiero przebieg na Actions.
--
-- Trzy miejsca wymagaly poprawki: dwa UPDATE na tabeli tymczasowej
-- w scal_nowe i DELETE czyszczacy tabele przejsciowa w scal_import.
--
-- Warunki sa PRAWDZIWE, nie obejsciem w rodzaju "where true" - taki
-- zapis planista usuwa i zabezpieczenie zadzialaloby ponownie.
-- Czyszczenie tabeli przejsciowej idzie przez TRUNCATE, ktory jest
-- szybszy i tej regule nie podlega.
-- ======================================================================

create or replace function public.scal_nowe()
returns bigint
language plpgsql security definer set search_path = ''
as $$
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
         where i.ksiazka_id is null and i.tytul <> ''
      ) x
     order by klucz, length(tytul) desc;

    -- WHERE po pustej kolumnie: warunek prawdziwy, nie obejscie.
    update nowe_pozycje set slug = slug_bazowy where slug is null;

    while proba < 5 loop
        insert into public.ksiazki (slug, tytul, autor_tekst, isbn, okladka_url, indeksowalna)
        select n.slug, n.tytul, nullif(n.autor, ''), nullif(n.isbn, ''),
               nullif(n.okladka, ''), false
          from nowe_pozycje n
         where not exists (select 1 from public.ksiazki k where k.slug = n.slug)
        on conflict (slug) do nothing;

        get diagnostics dopisane = row_count;
        n := n + dopisane;

        delete from nowe_pozycje np using public.ksiazki k where k.slug = np.slug;

        exit when not exists (select 1 from nowe_pozycje);

        proba := proba + 1;
        nowy_slug := '-' || (proba + 1)::text;
        update nowe_pozycje
           set slug = slug_bazowy || nowy_slug
         where slug <> slug_bazowy || nowy_slug;
    end loop;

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

revoke execute on function public.scal_nowe() from anon, authenticated, public;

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
        delete from public.import_oferty where zrodlo is distinct from p_zrodlo;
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

    -- TRUNCATE zamiast DELETE: szybszy i nie podlega pg_safeupdate.
    truncate public.import_oferty;
    etap := 'tabela przejsciowa wyczyszczona'; ile := 0; return next;
end $$;

revoke execute on function public.scal_import(text) from anon, authenticated, public;
