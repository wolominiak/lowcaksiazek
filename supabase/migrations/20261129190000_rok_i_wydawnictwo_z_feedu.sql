-- Rok wydania i wydawnictwo z feedu.
--
-- Kolumna ksiazki.rok istniala od poczatku i przez caly czas byla
-- PUSTA w calym katalogu - 0 ze 212 638 pozycji. Zaden feed nie byl
-- do niej podpiety; czytala ja tylko strona ksiazki. To samo
-- z wydawnictwo_id i cala tabela wydawnictwa.
--
-- Struktura feedu TaniejKsiazki (29.11.2026) pokazala Rok_wydania
-- i Wydawnictwo przy 100% rekordow. Narzedzie feed:struktura musialo
-- najpierw dostac poprawke, bo nie wypisywalo atrybutow XML samego
-- rekordu ani nie radzilo sobie z <a name="X"/>.
alter table public.import_oferty
  add column if not exists rok smallint,
  add column if not exists wydawnictwo text not null default '';

-- Przenoszenie na pozycje katalogu siedzi w scal_partia (migracja
-- 20261129190500). MUSI byc w srodku tej funkcji: jej ostatnia
-- instrukcja kasuje przerobione wiersze z import_oferty, wiec
-- cokolwiek wolane po scalaniu nie zastanie juz zadnych danych.
-- Pierwsze podejscie bylo osobna funkcja uzupelnij_rok_i_wydawce()
-- i z tego powodu nie dzialalo; zostala usunieta.
drop function if exists public.uzupelnij_rok_i_wydawce(text);
