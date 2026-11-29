-- Wydawca z JEDNA ksiazka nie wchodzi do mapy strony.
--
-- 1 340 z 4 001 wydawnictw ma dokladnie jeden tytul - to zwykle
-- literowka w nazwie albo pojedyncze wydanie. Taka strona niczego nie
-- dodaje, a w skali tysiaca sztuk rozciencza serwis w oczach Google.
-- Ta sama zasada co przy autorach, gdzie mapa_autorzy_xml ma prog 2.
--
-- Strony NIE znikaja: dzialaja pod wlasnym adresem i sa podlinkowane
-- ze stron ksiazek. Nie zapraszamy do nich tylko wyszukiwarki.
--
-- Gatunkow jest 33 i kazdy ma setki tytulow, wiec prog ich nie dotyczy.
create or replace function public.mapa_spisy_xml(p_min_ksiazek integer default 2)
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
        from public.kategorie where rodzic_id is null and ksiazek > 0
    ) w;
$$;

grant execute on function public.mapa_spisy_xml(integer) to anon, authenticated, service_role;
drop function if exists public.mapa_spisy_xml();

-- "Ebooki i audiobooki" to nazwa dzialu sklepu, nie gatunek. Wpadlo,
-- bo lista czlonow ogolnych w parserze miala "ebooki" i "audiobooki"
-- osobno, a nie ten zlozony zwrot. Poprawione w lib/feedy.ts.
delete from public.ksiazka_kategoria kk
 using public.kategorie c
 where c.id = kk.kategoria_id and c.rodzic_id is null
   and c.slug = 'ebooki-i-audiobooki';

delete from public.kategorie
 where rodzic_id is null and slug = 'ebooki-i-audiobooki';
