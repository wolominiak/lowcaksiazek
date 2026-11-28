-- ======================================================================
-- KATALOG: ksiazki, autorzy, wydawnictwa, kategorie
-- ======================================================================

create type public.format_ksiazki as enum ('papier', 'ebook', 'audiobook', 'uzywana');

create table public.wydawnictwa (
    id          bigint generated always as identity primary key,
    slug        text not null unique,
    nazwa       text not null,
    nazwa_norm  text generated always as (public.normalizuj(nazwa)) stored,
    ksiazek     integer not null default 0,
    utworzono   timestamptz not null default now()
);

-- tokeny nazwy autora licza sie po zbiorze slow, nie po tekscie:
-- "Kuciel-Frydryszak, Joanna" i "Joanna Kuciel Frydryszak" to ta sama
-- osoba. W starym kodzie robila to funkcja w PHP, tutaj robi baza
-- i mozna po tym zalozyc indeks.
create table public.autorzy (
    id          bigint generated always as identity primary key,
    slug        text not null unique,
    nazwa       text not null,
    nazwa_norm  text generated always as (public.normalizuj(nazwa)) stored,
    litera      text,
    ksiazek     integer not null default 0,
    utworzono   timestamptz not null default now()
);

-- Kategorie: drzewo dwupoziomowe, dzial i podkategoria.
create table public.kategorie (
    id          bigint generated always as identity primary key,
    slug        text not null,
    nazwa       text not null,
    rodzic_id   bigint references public.kategorie(id) on delete cascade,
    kolejnosc   integer not null default 0,
    ksiazek     integer not null default 0,
    unique (rodzic_id, slug)
);

-- Slug dzialu musi byc unikalny globalnie, bo wystepuje w adresie
-- /kategoria/{dzial}. UNIQUE wyzej tego nie zapewnia, bo NULL nie
-- jest rowny NULL.
create unique index kategorie_dzial_slug on public.kategorie (slug)
    where rodzic_id is null;

create table public.ksiazki (
    id              bigint generated always as identity primary key,
    slug            text not null unique,

    tytul           text not null,
    podtytul        text,
    -- Autorzy splaszczeni do tekstu: naglowki, wektor wyszukiwania
    -- i dopasowywanie odpowiedzi z API. Relacja wiele-do-wielu siedzi
    -- w ksiazka_autor i sluzy do stron autorow.
    autor_tekst     text,

    isbn            text,
    wydawnictwo_id  bigint references public.wydawnictwa(id) on delete set null,
    rok             smallint,

    okladka_url     text,
    -- Okladka ustawiona recznie z panelu. Import nie ma prawa jej
    -- nadpisac - w starej wersji partner regularnie podmienial
    -- poprawione okladki na swoje, zle.
    okladka_reczna  boolean not null default false,

    opis            text,
    opis_zrodlo     text,

    -- Przypiety identyfikator produktu w BUY.BOX. Gdy API myli produkty,
    -- to jedyny sposob wskazania wlasciwego.
    bb_oid          text,

    formaty         public.format_ksiazki[] not null default '{}',
    ceny_min        jsonb not null default '{}'::jsonb,
    cena_min        numeric(10,2),
    ofert           integer not null default 0,

    -- Pozycje bez ofert i bez danych tylko rozcienczaja katalog
    -- w oczach Google, wiec nie wchodza do mapy strony.
    indeksowalna    boolean not null default false,
    zapowiedz       boolean not null default false,

    utworzono       timestamptz not null default now(),
    zaktualizowano  timestamptz not null default now(),
    ceny_sprawdzone timestamptz,

    -- Wagi: tytul najwazniejszy, potem podtytul, potem autor.
    -- Konfiguracja 'simple', nie 'polish' - Supabase nie ma polskiego
    -- slownika ispell. Odmiane lapiemy trigramami, nie slownikiem.
    szukaj tsvector generated always as (
        setweight(to_tsvector('simple', public.bezznakow(coalesce(tytul, ''))),     'A') ||
        setweight(to_tsvector('simple', public.bezznakow(coalesce(podtytul, ''))),  'B') ||
        setweight(to_tsvector('simple', public.bezznakow(coalesce(autor_tekst, ''))), 'C')
    ) stored
);

create table public.ksiazka_autor (
    ksiazka_id  bigint not null references public.ksiazki(id) on delete cascade,
    autor_id    bigint not null references public.autorzy(id) on delete cascade,
    kolejnosc   smallint not null default 0,
    primary key (ksiazka_id, autor_id)
);

create table public.ksiazka_kategoria (
    ksiazka_id    bigint not null references public.ksiazki(id) on delete cascade,
    kategoria_id  bigint not null references public.kategorie(id) on delete cascade,
    primary key (ksiazka_id, kategoria_id)
);

-- Najwazniejsza tabela dla SEO. Kazda zmiana sluga zostawia tu wpis,
-- a stary adres odpowiada przekierowaniem 301 zamiast bledem 404.
-- Tu tez wejda slugi z poprzedniej wersji serwisu, zeby 13 tysiecy
-- zaindeksowanych stron nie przestalo istniec.
create table public.stare_adresy (
    stary_slug  text primary key,
    ksiazka_id  bigint references public.ksiazki(id) on delete cascade,
    nowy_slug   text,
    powod       text,
    utworzono   timestamptz not null default now()
);
