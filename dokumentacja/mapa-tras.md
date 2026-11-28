# Mapa tras - stare adresy do nowych

Wszystkie adresy zostają bez zmian. Stara wersja miała około 13 tysięcy
stron w indeksie Google i żaden z tych adresów nie ma prawa przestać
działać.

W poprzedniej wersji routing robił `.htaccess`, który przepisywał adres
na parametr zapytania do `index.php`. Tutaj te same ścieżki to katalogi
w App Routerze.

| adres | stary parametr | nowa trasa |
|---|---|---|
| `/` | - | `app/page.tsx` |
| `/ksiazka/{slug}` | `?ksiazka=` | `app/ksiazka/[slug]/page.tsx` |
| `/autor/{slug}` | `?autor=` | `app/autor/[slug]/page.tsx` |
| `/autorzy` | `?autorzy=1` | `app/autorzy/page.tsx` |
| `/autorzy/{litera}` | `?autorzy={litera}` | `app/autorzy/[litera]/page.tsx` |
| `/wydawnictwo/{slug}` | `?wydawnictwo=` | `app/wydawnictwo/[slug]/page.tsx` |
| `/wydawnictwa` | `?wydawnictwa=1` | `app/wydawnictwa/page.tsx` |
| `/wydawnictwa/{litera}` | `?wydawnictwa={litera}` | `app/wydawnictwa/[litera]/page.tsx` |
| `/kategoria/{dzial}` | `?kat=` | `app/kategoria/[dzial]/page.tsx` |
| `/kategoria/{dzial}/{podkat}` | `?kat=&podkat=` | `app/kategoria/[dzial]/[podkat]/page.tsx` |
| `/kategorie` | `?kategorie=1` | `app/kategorie/page.tsx` |
| `/format/papier` \| `/format/ebooki` \| `/format/audiobooki` | `?format=` | `app/format/[fmt]/page.tsx` |
| `/bestsellery` | `?bestsellery=1` | `app/bestsellery/page.tsx` |
| `/nowosci` | `?nowosci=1` | `app/nowosci/page.tsx` |
| `/promocje` | `?promocje=1` | `app/promocje/page.tsx` |
| `/zapowiedzi` | `?zapowiedzi=1` | `app/zapowiedzi/page.tsx` |
| `/jak-to-dziala` | `?jak-to-dziala=1` | `app/jak-to-dziala/page.tsx` |
| `/alert/potwierdz/{klucz}` | REQUEST_URI | `app/alert/[akcja]/[klucz]/page.tsx` |
| `/alert/wypisz/{klucz}` | REQUEST_URI | ta sama trasa |
| `/{skrot}` | `?skrot=` | `app/[skrot]/page.tsx` - **łapie na końcu** |
| `/regulamin.html` | plik | przekierowanie 301 na `/regulamin` |
| `/polityka-prywatnosci.html` | plik | przekierowanie 301 na `/polityka-prywatnosci` |

## Pliki generowane, nie strony

| adres | uwagi |
|---|---|
| `/sitemap.xml` | plik nadrzędny, wskazuje części |
| `/sitemap-strony.xml` | strony przeglądowe, autorzy, wydawnictwa, kategorie |
| `/sitemap-ksiazki-{n}.xml` | po 20 tys. adresów na część; limit Google to 50 tys., ale mniejsze pliki generują się szybciej i rzadziej urywa je serwer |
| `/okladka/{xx}/{hash}.webp` | okładka z pamięci; w starej wersji plik na dysku, teraz Storage |
| `?go={token}` | przekierowanie do sklepu, podpisane; **zablokowane w robots.txt** |
| `?widget-js={slug}` | skrypt widgetu dla blogerów, CORS otwarty |
| `?widget-dane={slug}` | te same dane w JSON |

## Dwie pułapki w kolejności tras

1. **`/{skrot}` musi być ostatni.** Łapie jeden segment bez ukośnika,
   więc bez odpowiedniej kolejności zjadłby `/promocje` i `/nowosci`.
   W `.htaccess` pilnowały tego warunki `!-f` i `!-d` oraz pozycja na
   końcu pliku.
2. **`/kategoria/{dzial}/{podkat}` przed `/kategoria/{dzial}`.** Wariant
   dłuższy musi być pierwszy, inaczej krótszy złapie wszystko.

## Parametry wspólne

`?strona={n}` - stronicowanie na wszystkich listach. W starej wersji
limity: autorzy po 300 na stronę, kategorie i formaty po 60.
