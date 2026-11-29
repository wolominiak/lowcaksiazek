# Kroje pisma

Pliki `.woff2` sa skopiowane z pakietow npm:

- `@fontsource-variable/fraunces`      -> fraunces-*.woff2
- `@fontsource-variable/ibm-plex-sans` -> ibm-plex-sans-*.woff2

Oba kroje sa na licencji SIL Open Font License 1.1 (pelny tekst obok).

## Dlaczego lezą w repozytorium, a nie `next/font/google`

1. Build nie zalezy od serwerow Google. Przy `next/font/google` Next
   pobiera kroje W CZASIE BUDOWANIA - gdy fonts.googleapis.com nie
   odpowie, build na Vercelu po prostu padnie.
2. Dzieki temu build dziala tez w srodowisku bez dostepu do sieci,
   wiec zmiany da sie sprawdzic PRZED wyslaniem, a nie dopiero
   na produkcji.

## Dlaczego po dwa pliki na krój

Podzbior `latin` to U+0000-00FF - nie ma w nim polskich znakow.
Litery ł, ś, ż, ć, ę, ą, ń, ź leza w `latin-ext` (U+0100-02BA).
Potrzebne sa oba, rozdzielone przez `unicode-range`, inaczej polskie
tytuly leciałyby na krój zapasowy. Reguly sa w `app/globals.css`.

`next/font/local` nie przyjmuje `unicode-range` dla poszczegolnych
plikow, dlatego `@font-face` jest napisane recznie.

## Aktualizacja

    npm update @fontsource-variable/fraunces @fontsource-variable/ibm-plex-sans
    cp node_modules/@fontsource-variable/fraunces/files/fraunces-latin-wght-normal.woff2 public/fonty/
    cp node_modules/@fontsource-variable/fraunces/files/fraunces-latin-ext-wght-normal.woff2 public/fonty/
    cp node_modules/@fontsource-variable/ibm-plex-sans/files/ibm-plex-sans-latin-wght-normal.woff2 public/fonty/
    cp node_modules/@fontsource-variable/ibm-plex-sans/files/ibm-plex-sans-latin-ext-wght-normal.woff2 public/fonty/
