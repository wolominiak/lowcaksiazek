-- ======================================================================
-- SLUG I TABELA PRZEJSCIOWA IMPORTU
-- ======================================================================

-- ----------------------------------------------------------------------
-- ADRES POZYCJI KATALOGU
--
-- Przeniesione ze starej wersji CO DO ZNAKU. Od tego zalezy, czy nowy
-- katalog trafi w adresy, ktore siedza w indeksie Google:
--   "Scigani" + "Marcel Moss" -> scigani-marcel-moss
--
-- Obciecie na 90 znakach do najblizszego myslnika - dluzsze adresy sa
-- niewygodne i nic nie wnosza.
-- ----------------------------------------------------------------------
create or replace function public.slug_ksiazki(tytul text, autor text default '')
returns text
language plpgsql
immutable
parallel safe
set search_path = ''
as $$
declare
    s text;
    ciecie int;
begin
    s := btrim(coalesce(tytul, '') || ' ' || coalesce(autor, ''));
    s := lower(public.bezznakow(s));
    s := regexp_replace(s, '[^a-z0-9]+', '-', 'g');
    s := btrim(s, '-');
    s := regexp_replace(s, '-{2,}', '-', 'g');

    if s = '' then
        return 'ksiazka';
    end if;

    if length(s) > 90 then
        s := substr(s, 1, 90);
        ciecie := length(s) - position('-' in reverse(s));
        if ciecie > 0 then
            s := substr(s, 1, ciecie);
        end if;
        s := btrim(s, '-');
    end if;

    return s;
end $$;

comment on function public.slug_ksiazki(text, text) is
  'Adres pozycji katalogu. Wzor przeniesiony ze starej wersji - od niego zalezy zgodnosc z indeksem Google.';

-- ----------------------------------------------------------------------
-- Z ktorego feedu pochodzi oferta.
--
-- Potrzebne, zeby po imporcie wiedziec, ktore oferty danego zrodla
-- zniknely z feedu i trzeba je oznaczyc jako niedostepne. Bez tego
-- katalog pokazywalby ceny ksiazek wycofanych ze sprzedazy.
-- ----------------------------------------------------------------------
alter table public.oferty add column if not exists zrodlo text;
create index if not exists oferty_zrodlo on public.oferty (zrodlo);

-- ----------------------------------------------------------------------
-- TABELA PRZEJSCIOWA
--
-- Feed trafia najpierw tutaj, a dopiero stamtad jedna operacja SQL
-- wlewa go do katalogu. Przy kilku milionach ofert zapis rekord
-- po rekordzie trwalby godzinami i zostawial katalog w polowicznym
-- stanie, gdyby cokolwiek przerwalo import.
--
-- UNLOGGED: tabela nie przechodzi przez dziennik transakcji, wiec
-- zapis jest znacznie szybszy. Traci sie ja przy awarii serwera,
-- ale to dane przejsciowe - w najgorszym razie powtarzamy pobranie.
-- ----------------------------------------------------------------------
create unlogged table if not exists public.import_oferty (
    id              bigint generated always as identity primary key,
    zrodlo          text not null,
    sklep           text not null,
    isbn            text not null default '',
    zewn_id         text not null default '',
    format          public.format_ksiazki not null,
    cena            numeric(10,2) not null,
    cena_katalogowa numeric(10,2),
    url             text not null,
    tytul           text not null default '',
    autor           text not null default '',
    okladka         text not null default '',
    -- 'isbn' albo 'tytul_autor' - jak ta oferta ma zostac polaczona.
    sposob          text not null default 'isbn',
    -- Wypelniane w trakcie scalania.
    ksiazka_id      bigint,
    wczytano        timestamptz not null default now()
);

create index if not exists import_zrodlo on public.import_oferty (zrodlo);
create index if not exists import_isbn   on public.import_oferty (isbn) where isbn <> '';
create index if not exists import_bez_id on public.import_oferty (ksiazka_id) where ksiazka_id is null;
create index if not exists import_tytul  on public.import_oferty (public.normalizuj(tytul))
    where isbn = '';

alter table public.import_oferty enable row level security;
-- Bez polityk: tabela robocza, dostep wylacznie z klucza serwerowego.

comment on table public.import_oferty is
  'Tabela przejsciowa importu feedow. Czyszczona po kazdym scaleniu.';
