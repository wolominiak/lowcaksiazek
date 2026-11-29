-- ──────────────────────────────────────────────────────────────────
-- "TO NIE JEST KSIAZKA"
--
-- Feed TaniaKsiazka zawiera CALY asortyment sklepu, nie tylko ksiazki.
-- Po imporcie w katalogu wyladowalo 11 535 puzzli, brelokow, figurek,
-- kubkow i kalendarzy - z wlasnymi stronami, w mapie strony i gotowych
-- do zaindeksowania przez Google jako ksiazki. "Brelok Malpa I -
-- wypukla, najtaniej 37,99 zl" na porownywarce ksiazek.
--
-- Rozpoznanie wymaga DWOCH sygnalow naraz:
--
--   1. Numer spoza zakresu 978/979 (prefiks Bookland). Sam nie
--      wystarcza: "Przyladek Dobrej Nadziei" Nowakowskiego tez ma
--      numer spoza tego zakresu, a jest ksiazka.
--   2. Tytul zaczynajacy sie od nazwy towaru. Sam tez nie wystarcza:
--      "Chipsy" moze byc ksiazka kucharska.
--
-- Razem daja regule bez ofiar wsrod prawdziwych ksiazek. Nie lapie
-- wszystkiego - zostaje okolo 5800 pozycji z numerem spoza zakresu
-- i zwyklym tytulem, wsrod nich i ksiazki, i gry planszowe. Te
-- rozstrzygnie dopiero kategoria z feedu.
-- ──────────────────────────────────────────────────────────────────
alter table public.ksiazki add column if not exists towar boolean not null default false;

comment on column public.ksiazki.towar is
  'Pozycja z feedu, ktora nie jest ksiazka: puzzle, brelok, kubek, kalendarz. Ustawiane regula importu i recznie; przelicz_partie tego nie nadpisuje.';

create index if not exists ksiazki_towar on public.ksiazki (towar) where towar;

update public.ksiazki
   set towar = true, indeksowalna = false
 where coalesce(isbn,'') <> ''
   and isbn not like '978%' and isbn not like '979%' and isbn not like '977%'
   and tytul ~* '^(puzzle|brelok|figurka|kubek|kalendarz|terminarz|notes|magnes|zakładka|torba|maskotka|plecak|piórnik|długopis|gra |gry |zestaw|skarpet|koszulka|poduszka|lampka|świeca|naklejk|karty do gry|domino|klocki)'
   and not towar;

-- przelicz_partie musi szanowac znacznik, inaczej kazdy import
-- przywroci breloki na strone: oferty one maja, po prostu nie sa
-- ksiazkami. Pelna tresc funkcji - patrz migracja
-- 20261129120000_brakujace_funkcje_importu.sql, tu zmienia sie
-- wylacznie warunek indeksowalnosci i pominiecie towarow w historii cen.
