-- Prog dla gatunkow w mapie strony.
--
-- Sklepy maja rozne drzewa kategorii: jedne plytkie ("Ksiazki /
-- poradniki"), inne bardzo szczegolowe. Pierwszy czlon po "Ksiazki"
-- daje raz "Literatura obyczajowa", a raz "Bal przebierancow".
-- Po dolozeniu kolejnego feedu gatunkow zrobilo sie 352, z czego 92
-- ma mniej niz dziesiec tytulow - i to wlasnie te przypadkowe.
--
-- Nie zgaduje po nazwie, tylko licze pozycje. Gatunek z kilkoma
-- ksiazkami nie jest dzialem do przegladania, tylko skutkiem tego,
-- ze ktos w sklepie tak nazwal polke. Prog siedzi tez w app/kategorie
-- (PROG_TYTULOW) i w robots strony gatunku - musza byc te same.
create or replace function public.mapa_spisy_xml(
  p_min_ksiazek integer default 2,
  p_min_w_gatunku integer default 10
)
returns text
language sql stable security definer set search_path = ''
as $$
  select coalesce(string_agg(w.wiersz, E'\n' order by w.kolejnosc, w.wiersz), '')
    from (
      select 1 as kolejnosc,
             '  <url><loc>https://lowcaksiazek.pl/wydawnictwo/' || public.xml_tekst(slug)
               || '</loc><changefreq>weekly</changefreq><priority>0.5</priority></url>' as wiersz
        from public.wydawnictwa where ksiazek >= p_min_ksiazek
      union all
      select 0,
             '  <url><loc>https://lowcaksiazek.pl/kategoria/' || public.xml_tekst(slug)
               || '</loc><changefreq>weekly</changefreq><priority>0.7</priority></url>'
        from public.kategorie
       where rodzic_id is null and ksiazek >= p_min_w_gatunku
    ) w;
$$;

grant execute on function public.mapa_spisy_xml(integer, integer) to anon, authenticated, service_role;
drop function if exists public.mapa_spisy_xml(integer);
