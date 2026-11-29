-- Mapa strony skladana po stronie bazy.
--
-- PostgREST ma ustawiony limit 1000 wierszy na odpowiedz (Settings ->
-- API -> Max rows). Obciecie nie jest dla niego bledem, wiec kazda
-- czesc mapy zwracala 1000 adresow zamiast 20 000 i nikt sie nie
-- dowiedzial. Potwierdzone pomiarem na zywej stronie: 11 czesci po
-- rowno 1000 plus 1038 w pliku ze stronami, razem 12 038 adresow przy
-- 201 103 pozycjach indeksowalnych i 9 502 autorach. Google widzial
-- 6% serwisu.
--
-- Podnoszenie limitu w panelu zadziala, ale ten sam limit wroci przy
-- pierwszym zapytaniu, ktore kiedys przekroczy nowa wartosc - znowu po
-- cichu. Dlatego XML sklada baza i zwraca go jako JEDEN wiersz:
-- limit wierszy przestaje miec tu jakiekolwiek znaczenie, a po drodze
-- leci mniej danych. Calosc opisana w dokumentacja/postgrest-limit-
-- wierszy.md.

create or replace function public.xml_tekst(t text)
returns text
language sql immutable parallel safe set search_path = ''
as $$
  select replace(replace(replace(replace(coalesce(t, ''),
    '&', '&amp;'), '<', '&lt;'), '>', '&gt;'), '"', '&quot;');
$$;

-- Jedna czesc mapy ksiazek. Porzadek i podzial MUSZA byc te same,
-- co w mapa_czesci(), inaczej adresy sie rozjada miedzy plikami.
create or replace function public.mapa_ksiazki_xml(
  p_czesc integer, p_na_plik integer default 20000
)
returns text
language sql stable security definer set search_path = ''
as $$
  select coalesce(string_agg(
    '  <url><loc>https://lowcaksiazek.pl/ksiazka/'
      || public.xml_tekst(k.slug)
      || '</loc><changefreq>weekly</changefreq></url>',
    E'\n' order by k.id), '')
    from (
      select k2.id, k2.slug
        from public.ksiazki k2
       where k2.indeksowalna
       order by k2.id
      offset greatest(0, (p_czesc - 1) * p_na_plik)
       limit p_na_plik
    ) k;
$$;

-- Strony autorow. Autor z jedna ksiazka to zwykle pojedyncze wydanie
-- albo blad w danych zrodlowych - takie strony rozcienczaja serwis.
create or replace function public.mapa_autorzy_xml(p_min_ksiazek integer default 2)
returns text
language sql stable security definer set search_path = ''
as $$
  select coalesce(string_agg(
    '  <url><loc>https://lowcaksiazek.pl/autor/'
      || public.xml_tekst(a.slug)
      || '</loc><changefreq>weekly</changefreq><priority>0.6</priority></url>',
    E'\n' order by a.ksiazek desc, a.slug), '')
    from public.autorzy a
   where a.ksiazek >= p_min_ksiazek;
$$;

-- Strona laczy sie kluczem publicznym, czyli jako anon. Bez tego
-- grantu mapa_czesci() wracala PUSTA bez bledu i plik nadrzedny
-- pokazalby jedna czesc zamiast jedenastu, czyli powiedzialby Google,
-- ze serwis zniknal. Uratowal nas tylko cache poprzedniej wersji.
grant execute on function public.xml_tekst(text) to anon, authenticated, service_role;
grant execute on function public.mapa_czesci(integer) to anon;
grant execute on function public.mapa_ksiazki_xml(integer, integer) to anon, authenticated, service_role;
grant execute on function public.mapa_autorzy_xml(integer) to anon, authenticated, service_role;
