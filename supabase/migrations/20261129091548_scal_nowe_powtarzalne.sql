-- ======================================================================
-- scal_nowe: odpornosc na powtorne wywolanie w jednej transakcji
--
-- Tabela tymczasowa ma klauzule ON COMMIT DROP, wiec znika dopiero
-- przy zatwierdzeniu transakcji. Dwa importy w jednej transakcji
-- konczylyby sie bledem "relation already exists". Przy imporcie
-- kilkunastu feedow pod rzad to realny przypadek, nie teoria.
--
-- Jedyna zmiana wobec poprzedniej wersji: drop table if exists
-- na poczatku. Reszta bez zmian.
-- ======================================================================

create or replace function public.scal_nowe()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare
    n bigint := 0;
    proba int := 0;
    dopisane bigint;
begin
    drop table if exists nowe_pozycje;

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
         where i.ksiazka_id is null and i.tytul <> ''
      ) x
     order by klucz, length(tytul) desc;

    alter table nowe_pozycje add column slug text;
    update nowe_pozycje set slug = slug_bazowy;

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
        update nowe_pozycje set slug = slug_bazowy || '-' || (proba + 1)::text;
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
