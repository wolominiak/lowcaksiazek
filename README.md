# lowcaksiazek.pl

Porównywarka cen książek, ebooków i audiobooków. Wersja druga, budowana
od zera po tym, jak poprzednia - jednoplikowa aplikacja PHP na
współdzielonym hostingu - została skasowana przy włamaniu na konto
hostingowe 28 listopada 2026.

## Stos

| warstwa | wybór | dlaczego |
|---|---|---|
| aplikacja | Next.js na Vercelu | generowanie statyczne z odświeżaniem; 136 tys. stron książek nie może renderować się przy każdym wejściu |
| baza | Supabase Postgres 17, eu-central-1 | wyszukiwanie pełnotekstowe, `unaccent`, `pg_trgm`; miejsce 0,125 USD/GB zamiast 0,35 u konkurencji |
| konta | Supabase Auth | RLS pilnuje danych na poziomie bazy, nie aplikacji |
| okładki | Supabase Storage | 100 GB w planie |
| poczta | Resend | powiadomienia o spadku ceny i podsumowania tygodnia |
| ciężki import | GitHub Actions | 6 godzin na zadanie, bez limitu czasu funkcji serwerowej |
| częste odświeżanie | Vercel Cron | krótkie przebiegi na bestsellerach |

Projekt Supabase: `ijdsmjsnnydmzpqgpfen`

## Dlaczego cron jest podzielony na dwa miejsca

Stary cron potrzebował 250 sekund jednym ciągiem i zjadał cały budżet
czasu - 246 z 250 sekund szło na odświeżanie cen, przez co zadania
utrzymaniowe nie uruchamiały się nigdy. Funkcje serwerowe mają twardy
limit czasu, więc ciężki import idzie na GitHub Actions, a na Vercelu
zostają krótkie przebiegi.

## Zasady, od których nie odstępujemy

1. **RLS na każdej tabeli w `public`, od pierwszej migracji.** Włączanie
   go później to najczęstszy sposób wystawienia cudzych danych na
   Supabase. Dotyczy też partycji - RLS na tabeli nadrzędnej nie schodzi
   na partycje, a PostgREST wystawia każdą osobno.
2. **Historia cen oddzielona od ofert bieżących.** Trzymanie jednego
   i drugiego razem rozdęło starą bazę do 796 MB i wydłużyło ładowanie
   do 5,4 sekundy.
3. **Slug nigdy nie ginie.** Każda zmiana zostawia wpis w `stare_adresy`
   i przekierowanie 301. Stara wersja miała około 13 tys. stron
   w indeksie Google i te adresy muszą działać.
4. **Zasady dopasowania wyników mają testy.** `supabase/testy/dopasowanie.sql`
   - każdy przypadek to prawdziwy błąd z żywej strony. Uruchom po każdej
   zmianie w `autor_pasuje` albo `mozna_scalic`.

## Katalog `dokumentacja/stara-wersja`

Pełny, czysty kod poprzedniej wersji: `index.php` o sumie
`c3523248cf7ced293c9643442314269e`. Nie jest to pamiątka - siedzi tam
cała wiedza o tym, jak zachowuje się API BUY.BOX, zbierana miesiącami
i nieudokumentowana nigdzie indziej. Zanim zmienisz cokolwiek
w dopasowywaniu wyników, przeczytaj `dokumentacja/buybox.md`.

## Uruchomienie migracji od zera

```
supabase link --project-ref ijdsmjsnnydmzpqgpfen
supabase db push
```
