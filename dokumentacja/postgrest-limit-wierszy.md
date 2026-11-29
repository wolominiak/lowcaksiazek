# Limit 1000 wierszy w PostgREST

**Przeczytaj, zanim napiszesz zapytanie, ktore ma zwrocic wiecej niz
tysiac wierszy.** Dotyczy to zarowno `.select()` z tabeli, jak i
wywolan `.rpc()`.

## Co sie dzieje

Projekt ma w Supabase ustawiony limit wierszy na odpowiedz API
(Settings -> API -> Max rows), domyslnie **1000**. Przekroczenie tego
limitu **nie jest bledem**: PostgREST zwraca pierwsze 1000 wierszy,
status 200 i nic nie mowi. Po stronie aplikacji wyglada to jak
poprawna, kompletna odpowiedz.

To znaczy, ze `.limit(20000)` i `.range(0, 19999)` sa cichym
klamstwem. Nie ma wyjatku, nie ma ostrzezenia w logu, nie ma pola
w odpowiedzi, ktore by o tym mowilo.

## Co to kosztowalo

**Mapa strony podawala Google 6% serwisu.** Kazda z jedenastu czesci
zwracala rowno 1000 adresow zamiast 20 000, a plik z autorami 1000
zamiast 9 502. Razem 12 038 adresow przy 210 643 istniejacych. Blad
chodzil tygodniami, bo Search Console pokazuje jedna liczbe i nie
mowi, skad sie wziela - a ta liczba przez chwile wygladala wrecz
dobrze ("rowne 100 000"), bo Google raportowal z cache starszy plik
nadrzedny.

**Nocne odswiezanie cen robilo piata czesc roboty.** Skrypt prosil
o 5000 pozycji, dostawal 1000, wypisywal "Do odswiezenia: 1000"
i konczyl sie przed czasem - wygladajac na skonczony. Przy budzecie
50 minut i tempie 1,5/s miejsca bylo na ponad cztery razy tyle.
Katalog 201 tys. pozycji przy 1000 na noc to pol roku.

## Jak to robic

**Nie podnos limitu w panelu.** Zadziala, ale ten sam limit wroci przy
pierwszym zapytaniu, ktore kiedys przekroczy nowa wartosc - i znowu po
cichu. Katalog rosnie, wiec to kwestia czasu, nie ryzyka.

Dwa rozwiazania, zaleznie od tego, co zwracasz:

1. **Jeden duzy tekst zamiast wielu wierszy.** Limit dotyczy wierszy,
   nie rozmiaru. Mapa strony sklada caly XML w bazie i zwraca go jako
   JEDEN wiersz - `mapa_ksiazki_xml()`, `mapa_autorzy_xml()`. Przy
   okazji przez siec leci mniej danych niz w 20 000 obiektach JSON.

2. **Porcje po 1000, dociagane w petli.** Tak dziala nocne
   odswiezanie. Uwaga na warunek konca: jesli lista jest liczona na
   biezaco, a odpytana pozycja z niej nie wypada, petla kreci sie
   w kolko po tych samych tytulach. Potrzebny jest zbior widzianych
   identyfikatorow.

## Co jest bezpieczne

Strony serwisu prosza o 18-300 pozycji, wiec zaden limit im nie
grozi. Przeglad calego kodu (29.11.2026) nie znalazl innych miejsc
powyzej tysiaca. Przy dodawaniu nowego ekranu z lista pamietaj, ze
granica jest tysiac, a nie "duzo".

## Jak to sprawdzic

`lowcaksiazek.pl/stan?mapa=1` pobiera mape tej samej strony, kazda
czesc po kolei, liczy adresy w odpowiedzi i stawia obok liczbe
z bazy. Roznica jest wypisana wprost. Taka kontrola jest konieczna,
bo obciecia nie widac ani w aplikacji, ani w logach - trzeba policzyc
to, co faktycznie wyszlo, i porownac z tym, co mialo wyjsc.
