-- ======================================================================
-- Rozszerzenia i funkcje pomocnicze
-- ======================================================================

create extension if not exists unaccent with schema extensions;
create extension if not exists pg_trgm with schema extensions;

-- ----------------------------------------------------------------------
-- Zdejmowanie polskich znakow.
--
-- unaccent() jest oznaczony jako STABLE, a nie IMMUTABLE, bo teoretycznie
-- zalezy od slownika, ktory moze sie zmienic. Postgres nie pozwala uzyc
-- funkcji STABLE w indeksie ani w kolumnie generowanej. Obejscie jest
-- udokumentowane: opakowanie z JAWNIE wskazanym slownikiem jest juz
-- niezmienne, bo nie zalezy od search_path.
--
-- Bez tego nie da sie zbudowac wyszukiwania odpornego na brak ogonkow,
-- a to podstawowy przypadek - ludzie wpisuja "chlopki", nie "chłopki".
-- ----------------------------------------------------------------------
create or replace function public.bezznakow(txt text)
returns text
language sql
immutable
strict
parallel safe
as $$
  select extensions.unaccent('extensions.unaccent'::regdictionary, txt)
$$;

comment on function public.bezznakow(text) is
  'Zdejmuje znaki diakrytyczne. Niezmienna, wiec uzywalna w indeksach i kolumnach generowanych.';

-- ----------------------------------------------------------------------
-- Normalizacja do porownywania: bez ogonkow, male litery, bez nadmiarowych
-- spacji i bez znakow przestankowych. Uzywana przy dopasowywaniu autorow
-- i tytulow, gdzie "Kuciel-Frydryszak, Joanna" i "Joanna Kuciel Frydryszak"
-- musza dac ten sam wynik.
-- ----------------------------------------------------------------------
create or replace function public.normalizuj(txt text)
returns text
language sql
immutable
strict
parallel safe
as $$
  select regexp_replace(
           lower(public.bezznakow(txt)),
           '[^a-z0-9]+', ' ', 'g'
         )
$$;

comment on function public.normalizuj(text) is
  'Male litery, bez diakrytyki, znaki inne niz alfanumeryczne zamienione na spacje.';
