-- ======================================================================
-- INDEKSY KATALOGU
-- ======================================================================

-- Dwa uzupelniajace sie mechanizmy wyszukiwania:
--   1. GIN po tsvector - trafienia po calych slowach, z wagami
--   2. GIN trigramowy  - literowki i odmiana, ktorych 'simple' nie zlapie
-- Zapytanie idzie najpierw po wektorze, a gdy nie ma wynikow, schodzi
-- do podobienstwa trigramowego. Stary serwis mial tylko LIKE i nie
-- radzil sobie ani z literowkami, ani z brakiem ogonkow.
create index ksiazki_szukaj      on public.ksiazki using gin (szukaj);
create index ksiazki_tytul_trgm  on public.ksiazki using gin (public.normalizuj(tytul) extensions.gin_trgm_ops);
create index autorzy_nazwa_trgm  on public.autorzy using gin (nazwa_norm extensions.gin_trgm_ops);
create index wydaw_nazwa_trgm    on public.wydawnictwa using gin (nazwa_norm extensions.gin_trgm_ops);

-- ISBN czesto jest pusty, wiec indeks czesciowy.
create index ksiazki_isbn   on public.ksiazki (isbn) where isbn is not null and isbn <> '';
create index ksiazki_bb_oid on public.ksiazki (bb_oid) where bb_oid is not null and bb_oid <> '';

-- Strony przegladowe zawsze filtruja po indeksowalna, wiec indeksy
-- czesciowe obejmuja tylko te wiersze.
create index ksiazki_cena       on public.ksiazki (cena_min) where indeksowalna;
create index ksiazki_nowe       on public.ksiazki (utworzono desc) where indeksowalna;
create index ksiazki_formaty    on public.ksiazki using gin (formaty);
create index ksiazki_wydaw      on public.ksiazki (wydawnictwo_id) where wydawnictwo_id is not null;
create index ksiazki_zapowiedzi on public.ksiazki (utworzono desc) where zapowiedz;

-- Kolejka crona: najdawniej sprawdzane ceny ida pierwsze. NULLS FIRST,
-- bo pozycja bez ani jednego sprawdzenia jest najpilniejsza.
create index ksiazki_kolejka on public.ksiazki (ceny_sprawdzone asc nulls first);

create index autorzy_litera  on public.autorzy (litera, nazwa) where ksiazek > 0;
create index autorzy_plodni  on public.autorzy (ksiazek desc) where ksiazek > 0;
create index wydaw_ksiazek   on public.wydawnictwa (ksiazek desc) where ksiazek > 0;

create index ksiazka_autor_autor   on public.ksiazka_autor (autor_id);
create index ksiazka_kategoria_kat on public.ksiazka_kategoria (kategoria_id);
create index kategorie_rodzic      on public.kategorie (rodzic_id, kolejnosc);

create index stare_adresy_ksiazka on public.stare_adresy (ksiazka_id);
