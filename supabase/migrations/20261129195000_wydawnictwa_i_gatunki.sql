-- Strony wydawnictw i gatunkow.
--
-- Oba adresy byly w indeksie Google ze starej wersji i dzis zwracaja
-- 404 na zywej domenie, co wypisuje je z indeksu.
--
-- Wydawnictwa sa juz w katalogu (4 071 pozycji z importu TaniejKsiazki,
-- 150 091 ksiazek z przypisanym wydawca) - brakowalo licznika i funkcji
-- do listowania. Gatunki trzeba przeprowadzic przez import: element
-- <cat> jest w kazdym feedzie i parser go czyta przy sprawdzaniu, czy
-- to w ogole ksiazka, ale nigdzie go nie zapisywal.

alter table public.import_oferty
  add column if not exists gatunek text not null default '';

create table if not exists public.kategorie (
  id        bigserial primary key,
  slug      text not null unique,
  nazwa     text not null,
  ksiazek   integer not null default 0,
  utworzono timestamptz not null default now()
);

alter table public.kategorie enable row level security;
drop policy if exists "kategorie do odczytu" on public.kategorie;
create policy "kategorie do odczytu" on public.kategorie
  for select to anon, authenticated using (true);

alter table public.ksiazki
  add column if not exists kategoria_id bigint references public.kategorie(id);

create index if not exists ksiazki_kategoria on public.ksiazki (kategoria_id)
  where kategoria_id is not null;

-- Liczniki obu spisow. Licza sie raz, po imporcie, a nie przy kazdej
-- odslonie - ta sama zasada co przy liczbach na stronie glownej,
-- ktore szly 3,8 s i wywracaly sie na limicie 8 s PostgREST-a.
--
-- Licza TYLKO pozycje widoczne. Licznik obiecujacy 40 tytulow przy
-- liscie, na ktorej jest 12, to blad widoczny golym okiem.
create or replace function public.odswiez_liczniki_wydawnictw()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
  update public.wydawnictwa w
     set ksiazek = coalesce(p.ile, 0)
    from (
      select w2.id, count(k.id) as ile
        from public.wydawnictwa w2
        left join public.ksiazki k
          on k.wydawnictwo_id = w2.id and k.indeksowalna and not k.towar
       group by w2.id
    ) p
   where p.id = w.id and w.ksiazek is distinct from coalesce(p.ile, 0);
  get diagnostics n = row_count;
  return n;
end $$;

create or replace function public.odswiez_liczniki_kategorii()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
  update public.kategorie c
     set ksiazek = coalesce(p.ile, 0)
    from (
      select c2.id, count(k.id) as ile
        from public.kategorie c2
        left join public.ksiazki k
          on k.kategoria_id = c2.id and k.indeksowalna and not k.towar
       group by c2.id
    ) p
   where p.id = c.id and c.ksiazek is distinct from coalesce(p.ile, 0);
  get diagnostics n = row_count;
  return n;
end $$;

-- Listy pozycji. Ten sam ksztalt co ksiazki_autora. Najnowsze wydania
-- na gorze, z tego samego powodu co na bestsellerach: liczba ofert
-- jako pierwsze kryterium wyciaga lektury z domeny publicznej.
create or replace function public.ksiazki_wydawnictwa(
  p_slug text, p_limit integer default 60, p_od integer default 0
)
returns table(slug text, tytul text, podtytul text, autor_tekst text,
              okladka_url text, cena_min numeric, ofert integer,
              formaty format_ksiazki[])
language sql stable security definer set search_path = ''
as $$
  select k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
         k.cena_min, k.ofert, k.formaty
    from public.ksiazki k
    join public.wydawnictwa w on w.id = k.wydawnictwo_id
   where w.slug = p_slug and k.indeksowalna and not k.towar
   order by k.rok desc nulls last, k.ofert desc, k.cena_min asc nulls last, k.id
   limit greatest(1, least(coalesce(p_limit, 60), 200))
  offset greatest(0, coalesce(p_od, 0));
$$;

create or replace function public.ksiazki_kategorii(
  p_slug text, p_limit integer default 60, p_od integer default 0
)
returns table(slug text, tytul text, podtytul text, autor_tekst text,
              okladka_url text, cena_min numeric, ofert integer,
              formaty format_ksiazki[])
language sql stable security definer set search_path = ''
as $$
  select k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
         k.cena_min, k.ofert, k.formaty
    from public.ksiazki k
    join public.kategorie c on c.id = k.kategoria_id
   where c.slug = p_slug and k.indeksowalna and not k.towar
   order by k.rok desc nulls last, k.ofert desc, k.cena_min asc nulls last, k.id
   limit greatest(1, least(coalesce(p_limit, 60), 200))
  offset greatest(0, coalesce(p_od, 0));
$$;

-- Mapa strony: wydawnictwa i gatunki JEDNYM wierszem, zeby limit
-- 1000 wierszy PostgREST-a nie obcial spisu po cichu.
-- Patrz dokumentacja/postgrest-limit-wierszy.md.
create or replace function public.mapa_spisy_xml()
returns text
language sql stable security definer set search_path = ''
as $$
  select coalesce(string_agg(w.wiersz, E'\n' order by w.kolejnosc, w.wiersz), '')
    from (
      select 1 as kolejnosc,
             '  <url><loc>https://lowcaksiazek.pl/wydawnictwo/'
               || public.xml_tekst(slug)
               || '</loc><changefreq>weekly</changefreq><priority>0.5</priority></url>' as wiersz
        from public.wydawnictwa where ksiazek > 0
      union all
      select 0,
             '  <url><loc>https://lowcaksiazek.pl/kategoria/'
               || public.xml_tekst(slug)
               || '</loc><changefreq>weekly</changefreq><priority>0.7</priority></url>'
        from public.kategorie where ksiazek > 0
    ) w;
$$;

-- Przeniesienie gatunku na pozycje katalogu, w srodku scal_partia.
-- MUSI byc w srodku: ostatnia instrukcja tej funkcji kasuje
-- przerobione wiersze z import_oferty, wiec cokolwiek wolane po
-- scalaniu nie zastanie juz danych. Uzupelnia, nigdy nie nadpisuje -
-- tak samo jak rok, wydawnictwo i oznaczenie bestsellera.
create or replace function public.scal_gatunki_partia()
returns void
language plpgsql security definer set search_path = ''
as $$
begin
  insert into public.kategorie (slug, nazwa)
  select distinct public.slug_ksiazki(i.gatunek), i.gatunek
    from public.import_oferty i
    join partia p on p.id = i.id
   where i.gatunek <> '' and public.slug_ksiazki(i.gatunek) <> ''
  on conflict (slug) do nothing;

  update public.ksiazki k
     set kategoria_id = c.id
    from public.import_oferty i
    join partia p on p.id = i.id
    join public.kategorie c on c.slug = public.slug_ksiazki(i.gatunek)
   where i.ksiazka_id = k.id and i.gatunek <> '' and k.kategoria_id is null;
end $$;

revoke execute on function public.odswiez_liczniki_wydawnictw() from anon, authenticated, public;
revoke execute on function public.odswiez_liczniki_kategorii() from anon, authenticated, public;
revoke execute on function public.scal_gatunki_partia() from anon, authenticated, public;
grant execute on function public.odswiez_liczniki_wydawnictw() to service_role;
grant execute on function public.odswiez_liczniki_kategorii() to service_role;
grant execute on function public.scal_gatunki_partia() to service_role;
grant execute on function public.ksiazki_wydawnictwa(text, integer, integer) to anon, authenticated, service_role;
grant execute on function public.ksiazki_kategorii(text, integer, integer) to anon, authenticated, service_role;
grant execute on function public.mapa_spisy_xml() to anon, authenticated, service_role;

-- scal_partia wola scal_gatunki_partia tuz po przeniesieniu
-- wydawnictwa. Pelna tresc funkcji - w migracji 20261129195500.
