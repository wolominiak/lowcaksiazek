-- ======================================================================
-- REGULY DOPASOWANIA WYNIKOW Z BUY.BOX
--
-- To nie jest kod przepisany dla porzadku. To zapis kilku miesiecy
-- wykrywania, w czym API klamie. Kazda regula ponizej powstala po
-- konkretnym bledzie na zywej stronie, a przyklady sa prawdziwe.
--
-- NAJWAZNIEJSZA RZECZ O TYM API: pole "name" w odpowiedzi to ECHO
-- naszego zapytania, nie tytul znalezionej ksiazki. Porownywanie
-- tytulow jest wiec bezuzyteczne - zawsze wypada pozytywnie.
-- Jedynym sygnalem jest pole "info", czyli autor znalezionej pozycji.
--
-- Testy: supabase/testy/dopasowanie.sql
-- ======================================================================

-- Slowa krotsze niz trzy znaki wypadaja: inicjaly, "i", "de", "van"
-- nie identyfikuja nikogo, a podbijaly trafienia przypadkowe.
create or replace function public.slowa_autora(txt text)
returns text[]
language sql
immutable
strict
parallel safe
set search_path = ''
as $$
  select coalesce(array_agg(s order by s), '{}'::text[])
  from unnest(string_to_array(public.normalizuj(txt), ' ')) as s
  where length(s) > 2
$$;

comment on function public.slowa_autora(text) is
  'Nazwa autora jako posortowany zbior slow dluzszych niz 2 znaki. Odporne na kolejnosc i zapis.';

-- ----------------------------------------------------------------------
-- Czy zwrocony wynik dotyczy tego autora, o ktorego pytalismy?
--
-- Objawy, ktore ta funkcja naprawia:
--
--   1. "Siedem siostr" Lucindy Riley - w katalogu z literowka "rilley" -
--      dostawalo 26 ofert ksiazki Jeffa Bowlesa.
--
--   2. "Umowa na weekend" Hegmit konczyla sie na stronie tej samej
--      ksiazki wydanej jako Praca Zbiorowa. Wczesniej wystarczylo, ze
--      JEDNA strona jest nieokreslona, zeby przepuscic. Teraz musza byc
--      obie - bo gdy pytamy o nazwisko, a wracamy z "praca zbiorowa",
--      to nie jest brak danych, to inna ksiazka.
--
--   3. "Ciern" Przemyslawa Zarskiego dolaczalo sie do "Ciern"
--      T. Kingfishera. Tego ta funkcja nie zalapala, bo blad byl
--      w scalaniu po tytule - patrz mozna_scalic nizej.
-- ----------------------------------------------------------------------
create or replace function public.autor_pasuje(nasz text, zwrocony text)
returns boolean
language plpgsql
immutable
parallel safe
set search_path = ''
as $$
declare
    a text[];
    b text[];
    -- Zbitki, ktore nie identyfikuja nikogo.
    zbiorowe text[] := array[
        'praca', 'zbiorowa', 'opracowanie', 'zbiorowe', 'redakcja',
        'zbior', 'zbiorowy', 'autor', 'autorzy', 'rozni'
    ];
    nasze_zbiorowe boolean;
    ich_zbiorowe   boolean;
begin
    -- Nie mamy czego porownac - nie blokujemy.
    if nasz is null or zwrocony is null
       or btrim(nasz) = '' or btrim(zwrocony) = '' then
        return true;
    end if;

    a := public.slowa_autora(nasz);
    b := public.slowa_autora(zwrocony);

    if cardinality(a) = 0 or cardinality(b) = 0 then
        return true;
    end if;

    nasze_zbiorowe := a <@ zbiorowe;
    ich_zbiorowe   := b <@ zbiorowe;

    if nasze_zbiorowe and ich_zbiorowe then
        return true;    -- obie strony nieokreslone, nie ma czego porownac
    end if;

    if nasze_zbiorowe <> ich_zbiorowe then
        return false;   -- jedna konkretna, druga nie - to rozne ksiazki
    end if;

    -- Wystarczy JEDNO wspolne slowo, zwykle nazwisko. Autorzy bywaja
    -- zapisani w roznej kolejnosci, z inicjalami i z przecinkiem.
    return a && b;
end $$;

comment on function public.autor_pasuje(text, text) is
  'Czy wynik z BUY.BOX dotyczy tego autora. Kazda regula ma swoj blad zrodlowy - patrz komentarz w migracji.';

-- ----------------------------------------------------------------------
-- Czy wolno scalic dwie pozycje katalogu o tym samym tytule?
--
-- Stara wersja scalala po samym tytule i to wyslalo "Ciern"
-- Przemyslawa Zarskiego na strone "Ciern" T. Kingfishera. Tytul
-- nigdy nie wystarcza - autor musi sie zgadzac.
-- ----------------------------------------------------------------------
create or replace function public.mozna_scalic(
    tytul_a text, autor_a text,
    tytul_b text, autor_b text
) returns boolean
language sql
immutable
parallel safe
set search_path = ''
as $$
  select public.normalizuj(coalesce(tytul_a, '')) = public.normalizuj(coalesce(tytul_b, ''))
     and btrim(coalesce(autor_a, '')) <> ''
     and btrim(coalesce(autor_b, '')) <> ''
     and public.autor_pasuje(autor_a, autor_b)
$$;

comment on function public.mozna_scalic(text, text, text, text) is
  'Scalanie wymaga zgodnego tytulu ORAZ zgodnego autora. Sam tytul to blad Ciern/Zarski.';

revoke execute on function public.slowa_autora(text) from anon, authenticated;
revoke execute on function public.autor_pasuje(text, text) from anon, authenticated;
revoke execute on function public.mozna_scalic(text, text, text, text) from anon, authenticated;
