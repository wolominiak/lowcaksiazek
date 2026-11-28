-- ======================================================================
-- KONTA UZYTKOWNIKOW
--
-- Zasada: RLS wlaczony na KAZDEJ tabeli w schemacie public od pierwszej
-- migracji. Dokladanie go do dzialajacej bazy jest najczestszym sposobem,
-- w jaki projekty na Supabase wystawiaja cudze dane - wystarczy jedna
-- tabela pominieta przy dorabianiu.
--
-- Katalog: czytac moze kazdy, pisac tylko service_role (cron i panel).
-- Dane uzytkownika: widzi i zmienia wylacznie wlasciciel.
-- ======================================================================

create table public.profile (
    id                    uuid primary key references auth.users(id) on delete cascade,
    nazwa                 text,
    -- "5 ksiazek z twojej polki stanialo" raz w tygodniu.
    podsumowanie_tygodnia boolean not null default true,
    utworzono             timestamptz not null default now()
);

create or replace function public.profil_po_rejestracji()
returns trigger
language plpgsql
security definer
set search_path = public
as $$
begin
    insert into public.profile (id, nazwa)
    values (new.id, split_part(new.email, '@', 1))
    on conflict (id) do nothing;
    return new;
end $$;

create trigger profil_po_rejestracji
    after insert on auth.users
    for each row execute function public.profil_po_rejestracji();

create type public.stan_polki as enum ('chce', 'czytam', 'przeczytane', 'mam');

create table public.polka (
    uzytkownik_id uuid not null references auth.users(id) on delete cascade,
    ksiazka_id    bigint not null references public.ksiazki(id) on delete cascade,
    stan          public.stan_polki not null default 'chce',
    notatka       text,
    ocena         smallint check (ocena between 1 and 10),
    dodano        timestamptz not null default now(),
    primary key (uzytkownik_id, ksiazka_id)
);

create index polka_ksiazka on public.polka (ksiazka_id);
create index polka_stan    on public.polka (uzytkownik_id, stan);

create type public.rodzaj_obserwacji as enum ('autor', 'wydawnictwo', 'kategoria');

create table public.obserwacje (
    uzytkownik_id uuid not null references auth.users(id) on delete cascade,
    rodzaj        public.rodzaj_obserwacji not null,
    cel_id        bigint not null,
    dodano        timestamptz not null default now(),
    primary key (uzytkownik_id, rodzaj, cel_id)
);

create index obserwacje_cel on public.obserwacje (rodzaj, cel_id);

-- ----------------------------------------------------------------------
-- POWIADOMIENIA O CENIE
--
-- Dwa tryby i to jest celowe:
--   - zalogowany: uzytkownik_id ustawiony, zarzadza z panelu konta
--   - anonimowy:  tylko e-mail i odnosnik potwierdzajacy
--
-- Drugi tryb zostaje, bo w starej wersji dawal najwiecej zapisow -
-- nikt nie zaklada konta, zeby dowiedziec sie o jednej obnizce.
-- ----------------------------------------------------------------------
create table public.alerty (
    id            bigint generated always as identity primary key,
    uzytkownik_id uuid references auth.users(id) on delete cascade,
    email         text not null,
    ksiazka_id    bigint not null references public.ksiazki(id) on delete cascade,
    format        public.format_ksiazki not null,
    prog          numeric(10,2) not null,
    potwierdzony  boolean not null default false,
    klucz         text not null unique,
    wyslano       timestamptz,
    utworzono     timestamptz not null default now()
);

-- W starej bazie ten indeks mial tylko dwie kolumny i po dodaniu
-- formatu zostal stary, przez co ON CONFLICT przestalo dzialac.
-- Tutaj od razu trzy.
create unique index alerty_jeden       on public.alerty (email, ksiazka_id, format);
create index        alerty_do_wyslania on public.alerty (ksiazka_id, format) where potwierdzony and wyslano is null;
create index        alerty_uzytkownik  on public.alerty (uzytkownik_id) where uzytkownik_id is not null;

-- Dziennik wysylek: zabezpieczenie przed wyslaniem tego samego dwa razy.
create table public.powiadomienia (
    id            bigint generated always as identity primary key,
    uzytkownik_id uuid references auth.users(id) on delete cascade,
    email         text,
    rodzaj        text not null,
    ksiazka_id    bigint references public.ksiazki(id) on delete set null,
    wyslano       timestamptz not null default now()
);

create index powiadomienia_kto on public.powiadomienia (coalesce(uzytkownik_id::text, email), wyslano desc);

-- Narzedzia wlasne - tylko dla panelu, bez dostepu publicznego.
create table public.szukane (
    fraza     text primary key,
    autor     text,
    ile       integer not null default 1,
    ostatnio  timestamptz not null default now()
);

create table public.skroty (
    slug      text primary key,
    url       text not null,
    klikniec  integer not null default 0,
    utworzono timestamptz not null default now()
);

-- ======================================================================
-- RLS
-- ======================================================================

alter table public.ksiazki           enable row level security;
alter table public.autorzy           enable row level security;
alter table public.wydawnictwa       enable row level security;
alter table public.kategorie         enable row level security;
alter table public.ksiazka_autor     enable row level security;
alter table public.ksiazka_kategoria enable row level security;
alter table public.sklepy            enable row level security;
alter table public.oferty            enable row level security;
alter table public.ceny_dzien        enable row level security;
alter table public.stare_adresy      enable row level security;

create policy "katalog czyta kazdy" on public.ksiazki           for select using (true);
create policy "katalog czyta kazdy" on public.autorzy           for select using (true);
create policy "katalog czyta kazdy" on public.wydawnictwa       for select using (true);
create policy "katalog czyta kazdy" on public.kategorie         for select using (true);
create policy "katalog czyta kazdy" on public.ksiazka_autor     for select using (true);
create policy "katalog czyta kazdy" on public.ksiazka_kategoria for select using (true);
create policy "katalog czyta kazdy" on public.sklepy            for select using (true);
create policy "katalog czyta kazdy" on public.oferty            for select using (true);
create policy "katalog czyta kazdy" on public.ceny_dzien        for select using (true);
create policy "katalog czyta kazdy" on public.stare_adresy      for select using (true);

alter table public.profile       enable row level security;
alter table public.polka         enable row level security;
alter table public.obserwacje    enable row level security;
alter table public.alerty        enable row level security;
alter table public.powiadomienia enable row level security;

create policy "wlasny profil czyta"   on public.profile for select using ((select auth.uid()) = id);
create policy "wlasny profil zmienia" on public.profile for update using ((select auth.uid()) = id);

create policy "wlasna polka"      on public.polka      for all using ((select auth.uid()) = uzytkownik_id) with check ((select auth.uid()) = uzytkownik_id);
create policy "wlasne obserwacje" on public.obserwacje for all using ((select auth.uid()) = uzytkownik_id) with check ((select auth.uid()) = uzytkownik_id);

-- Zapisy anonimowe przechodza przez funkcje serwerowa, nie przez API
-- klienta - dlatego nie ma tu polityki INSERT dla anon.
create policy "wlasne alerty czyta"   on public.alerty for select using ((select auth.uid()) = uzytkownik_id);
create policy "wlasne alerty usuwa"   on public.alerty for delete using ((select auth.uid()) = uzytkownik_id);
create policy "wlasne alerty zmienia" on public.alerty for update using ((select auth.uid()) = uzytkownik_id) with check ((select auth.uid()) = uzytkownik_id);
create policy "wlasne alerty dodaje"  on public.alerty for insert with check ((select auth.uid()) = uzytkownik_id);

create policy "wlasne powiadomienia" on public.powiadomienia for select using ((select auth.uid()) = uzytkownik_id);

-- RLS bez zadnej polityki = dostep tylko z service_role.
alter table public.szukane enable row level security;
alter table public.skroty  enable row level security;

-- Widok materializowany nie podlega RLS, wiec zamiast polityki
-- odbieramy uprawnienia rolom publicznym.
revoke all on public.promocje from anon, authenticated;
