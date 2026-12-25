# API BUY.BOX - czego nie ma w dokumentacji

Identyfikator wydawcy: **21555**

Ten plik jest zapisem kilku miesięcy ustalania, w czym to API wprowadza
w błąd. Każdy punkt powstał po konkretnym błędzie widocznym na żywej
stronie. Przeczytaj przed zmianą czegokolwiek w dopasowywaniu wyników.

## 1. Pole `name` to echo zapytania, nie tytuł znalezionej książki

Najważniejsza rzecz na tej liście. API odbija to, o co pytaliśmy,
w polu `name`, a często też w `info`. Walidacja wyniku przez
porównanie tytułów **zawsze wypada pozytywnie** i dlatego jest
bezużyteczna.

Jedyny sygnał o tym, co naprawdę wróciło, to pole `info` wtedy, gdy
zawiera autora produktu. Sprawdzone: przy zapytaniu bez podanego
autora wróciło "Praca zbiorowa" i "Callie Hart", czyli dane produktu,
a nie nasze.

Objaw: "Siedem sióstr" Lucindy Riley - w katalogu z literówką
"rilley" - dostawało 26 ofert książki Jeffa Bowlesa.

Obsługa: `public.autor_pasuje()`.

## 2. Autor zbiorowy przepuszcza wszystko, jeśli nie uważać

Nazwy w rodzaju "Praca zbiorowa", "Opracowanie zbiorowe", "Redakcja"
nie identyfikują nikogo. Pierwsza wersja przepuszczała wynik, gdy
**jedna** ze stron była nieokreślona - i "Umowa na weekend" wydawcy
Hegmit trafiała na stronę tej samej książki opisanej jako Praca
Zbiorowa.

Reguła poprawna: przepuszczamy tylko wtedy, gdy **obie** strony są
nieokreślone. Jedna konkretna i jedna zbiorowa to różne książki, nie
brak danych.

## 3. Scalanie po tytule to za mało

"Cierń" Przemysława Żarskiego dołączał się do "Cierń" T. Kingfishera.
Błąd nie był w dopasowaniu odpowiedzi z API, a w scalaniu pozycji
katalogu - stara funkcja łączyła po samym tytule.

Reguła: tytuł **i** autor. Zobacz `public.mozna_scalic()`.

Uwaga przy skracaniu tytułów: nie wolno automatycznie obcinać
podtytułu, bo rozwala serie - "Kasacja. Tom 1" i "Kasacja. Tom 2"
zlałyby się w jedno.

## 4. Warianty produktu bywają scalone, a bywają rozdzielone

API czasem łączy w jeden produkt wydania różniące się serią, językiem
albo formatem, a czasem rozdziela to, co jest jedną książką.

Przykład rozdzielenia: "Brama nad Bugiem. Czas rozdarty" Ronalda
Szafrańca. Wydanie papierowe siedzi pod pełnym tytułem z podtytułem,
a ebook pod tytułem skróconym - jako **osobny produkt**. Żadne
pojedyncze zapytanie nie zwróci obu, a przypięcie jednego `oid` daje
tylko jeden format.

Rozwiązanie na przyszłość: możliwość podania kilku zapytań albo kilku
`oid` na jedną pozycję katalogu, z ofertami scalanymi na stronie.
W starej wersji tego nie zbudowaliśmy.

## 5. Złe okładki i złe oferty przy poprawnym ISBN

Osiem udokumentowanych przypadków, zgłoszonych do BUY.BOX: API zwraca
okładkę albo oferty innego produktu, mimo że ISBN jest poprawny.
Po naszej stronie nie da się tego naprawić - stąd ręczne nadpisanie
okładki (`ksiazki.okladka_reczna`) i przypięcie oferty
(`ksiazki.bb_oid`), których import nie ma prawa nadpisać.

## 6. Parametr `oid`

Podany `oid` zwraca **wszystkie oferty jednego produktu**. To jedyny
pewny sposób wskazania właściwej pozycji, gdy API myli produkty.
Zapisujemy go w `ksiazki.bb_oid` i przy odświeżaniu próbujemy najpierw
po `oid`, a dopiero potem po tytule i autorze.

## 7. Sklepy abonamentowe podają cenę abonamentu

Legimi i Audioteka zwracają miesięczną opłatę za dostęp, nie cenę tej
książki. Potwierdzone 14,99 zł na dwóch różnych tytułach. Wliczenie
tego do najniższej ceny daje nonsens: "najtaniej 14,99 zł" przy
książce za 45 zł.

Obsługa: `sklepy.abonament = true`. Takie oferty pokazujemy, ale nie
liczymy do ceny minimalnej ani do wyliczania obniżek.

## 8. Szukanie po ISBN kontra po tytule

Ebooki i audiobooki mają **własne numery ISBN**, różne od wydania
papierowego. Zapytanie po ISBN jest trafniejsze, ale może zwrócić
tylko jeden format i zgubić pozostałe. Zapytanie po tytule łapie
wszystkie formaty, ale myli książki o tym samym tytule.

W starej wersji szukanie po ISBN było wyłączone domyślnie
(`szukaj_po_isbn`), właśnie z tego powodu. Decyzja do podjęcia na
nowo: najpewniej po ISBN z dociąganiem pozostałych formatów po
tytule, z weryfikacją autora.

## 9. Format "używana" to giełda, nie stan egzemplarza

Allegro sprzedaje nowe i używane książki pod tym samym typem, a API
nie podaje stanu. W starej wersji zakładka nazywała się "Giełda",
a nie "Używane" - podpis mówiący o źródle jest uczciwszy niż
zgadywanie stanu.

## 10. Feedy księgarń rozdymają bazę

Import z feedów rozdął starą bazę SQLite do 796 MB i wydłużył
ładowanie strony do 5,4 sekundy. Naprawa polegała na wyniesieniu
tabeli ofert do osobnego pliku i uruchomieniu VACUUM, co zbiło czas
do 55 ms. Dlatego `ceny_z_feedow` było ustawione na `false`, a serwis
chodził wyłącznie na API.

Wnioski do nowej wersji, już uwzględnione w schemacie: oferty bieżące
oddzielone od historii cen, historia partycjonowana miesięcznie,
usuwanie starych danych przez DROP partycji, nie DELETE.

## 11. Pozycje bez ofert zaśmiecają katalog

Zapytanie o nieistniejącą książkę zakłada pozycję w katalogu, która
nigdy nie dostanie ofert. Przy 136 tys. pozycji takich śmieci było
tyle, że psuły obraz serwisu w Google.

Obsługa: `ksiazki.indeksowalna` - do mapy strony i do indeksowania
wchodzą tylko pozycje z ofertami. Pozycje bez ofert starsze niż
tygodnia cron usuwa.

## 12. Znacznik abonamentu z API kontra statystyka cen

`dopisz_oferty_api` zapisuje `oferty.plan` z przedrostka ceny ("od"),
czyli z wlasnego znacznika BUY.BOX dla konkretnej oferty. Niezaleznie
od tego dziala regula statystyczna: cena powtarzajaca sie przy 30+
ksiazkach i przy 40%+ katalogu sklepu to oplata abonamentowa.

Regula statystyczna jest tylko domyslem dla feedow, ktore o abonamencie
nic nie mowia. Przez dlugi czas gasila tez znaczniki z API w kazdym
sklepie, ktory progu nie spelnial. Audioteka ma 607 ofert, a jej
najczestsza cena 49,99 zl stoi przy 15% katalogu - wiec jej znaczniki
padaly przy kazdym przeliczeniu, sklep tracil `sklepy.abonament`,
i miesieczna oplata wracala do "Najtaniej".

Zasada: **API decyduje o swoich ofertach, statystyka o ofertach
z feedow.** Oba kroki w `scal_plany_sklepu` pomijaja `zrodlo = 'buybox'`.

Zapamietaj przy okazji, ze `sklepy.abonament` jest POCHODNA ofert
(`exists(plan)`), a nie wlasnoscia sklepu wpisana recznie. Jesli kiedys
znaczniki z API znowu znikna, flaga sklepu zniknie razem z nimi i nic
juz nie chroni ceny minimalnej - dlatego ten jeden warunek jest wazny.

## Sklejone produkty (25.12.2026)

BUY.BOX potrafi polaczyc dwie rozne ksiazki w jeden produkt. Pytanie
o ISBN 9788380626980 ("Era supernowej") i 9788381882088 ("Wedrujaca
Ziemia") zwraca te sama liste ofert, a przy ofercie nie ma tytulu ani
ISBN. Autor jest ten sam, wiec `autor_pasuje()` tego nie lapie. Dotyczylo
to okolo 10,7 tys. ksiazek.

Obsluga siedzi w `public.dopisz_oferty_api()`: `sklejone_z()` szuka
innych ksiazek z tymi samymi numerami ofert, a `to_samo_dzielo()`
odroznia inne wydanie od innej ksiazki. Sklejona lista zapisuje sie
z `dostepna = false` i nie poprawia cen z plikow ksiegarn. Gdy BUY.BOX
rozdzieli produkty, oferty wroca same przy nastepnym sprawdzeniu.

Lista z pierwszego przegladu: tabela `sklejone_bb` (kod jej nie uzywa).
