-- ======================================================================
-- SKLEPY, OFERTY, HISTORIA CEN
-- ======================================================================

create table public.sklepy (
    id         bigint generated always as identity primary key,
    slug       text not null unique,
    nazwa      text not null,
    domena     text,
    logo_url   text,
    aktywny    boolean not null default true,
    -- Sklepy abonamentowe: Legimi, Audioteka. Ich "cena" to oplata
    -- miesieczna za dostep, a nie cena tej ksiazki. Nie wolno jej
    -- wliczac do najnizszej ceny ani do wyliczania obnizek.
    abonament  boolean not null default false,
    utworzono  timestamptz not null default now()
);

-- Stan na teraz, nadpisywany przy kazdym odswiezeniu. Historia idzie
-- do osobnej tabeli ponizej - trzymanie jednego i drugiego razem bylo
-- przyczyna, dla ktorej stara baza spuchla do 796 MB.
create table public.oferty (
    id               bigint generated always as identity primary key,
    ksiazka_id       bigint not null references public.ksiazki(id) on delete cascade,
    sklep_id         bigint not null references public.sklepy(id) on delete cascade,
    format           public.format_ksiazki not null,

    cena             numeric(10,2) not null check (cena >= 0),
    cena_katalogowa  numeric(10,2),

    url              text not null,
    -- Identyfikator oferty w BUY.BOX. Pozwala przypiac konkretna oferte
    -- do BuyBoxa i wychwycic, gdy API podmieni produkt.
    zewn_id          text,

    dostepna         boolean not null default true,
    zebrano          timestamptz not null default now()
);

-- COALESCE, bo czesc zrodel nie podaje identyfikatora, a NULL nie jest
-- rowny NULL i bez tego duplikaty wchodzilyby bez ograniczen.
create unique index oferty_jedna
    on public.oferty (ksiazka_id, sklep_id, format, coalesce(zewn_id, ''));

create index oferty_ksiazka on public.oferty (ksiazka_id, format, cena);
create index oferty_sklep   on public.oferty (sklep_id);
create index oferty_zebrano on public.oferty (zebrano);

-- ----------------------------------------------------------------------
-- HISTORIA CEN - partycjonowana miesiecznie
--
-- Jeden wiersz na ksiazke, format i dzien. Przy 136 tys. ksiazek
-- i trzech formatach to do 400 tys. wierszy dziennie, czyli ponad
-- 100 mln rocznie. Bez partycjonowania usuwanie starych danych to
-- DELETE na dziesiatkach milionow wierszy; z partycjami to DROP TABLE
-- jednej partycji, czyli operacja natychmiastowa.
--
-- Swiadomie BEZ klucza obcego: narzut na sprawdzanie przy zapisie
-- masowym jest wiekszy niz zysk, a sieroty czysci cron.
-- ----------------------------------------------------------------------
create table public.ceny_dzien (
    ksiazka_id  bigint not null,
    format      public.format_ksiazki not null,
    dzien       date not null,
    cena_min    numeric(10,2) not null,
    sklep_id    bigint,
    primary key (ksiazka_id, format, dzien)
) partition by range (dzien);

create index ceny_dzien_dzien on public.ceny_dzien (dzien);

-- Partycje na lata 2026-2029. Kolejne dokladac bedzie cron przez
-- funkcje dodaj_partycje_cen z nastepnej migracji.
do $$
declare
    rok  int;
    mies int;
    od   date;
    do_  date;
begin
    for rok in 2026..2029 loop
        for mies in 1..12 loop
            od   := make_date(rok, mies, 1);
            do_  := od + interval '1 month';
            execute format(
                'create table if not exists public.ceny_dzien_%s_%s
                 partition of public.ceny_dzien
                 for values from (%L) to (%L)',
                rok, lpad(mies::text, 2, '0'), od, do_
            );
        end loop;
    end loop;
end $$;

-- ----------------------------------------------------------------------
-- PROMOCJE DNIA
--
-- W starej wersji to zapytanie trwalo 1450 ms i bylo wywolywane cztery
-- razy na jedno wejscie, czyli strona ladowala sie cztery sekundy.
-- Rozwiazaniem bylo wyliczanie listy w cronie. Tutaj robi to widok
-- materializowany - to samo, tylko ze baza pilnuje spojnosci.
--
-- Definicja: cena biezaca ponizej najnizszej z ostatnich siedmiu dni,
-- z pominieciem sklepow abonamentowych.
-- ----------------------------------------------------------------------
create materialized view public.promocje as
with biezace as (
    select o.ksiazka_id, o.format, min(o.cena) as cena_teraz
      from public.oferty o
      join public.sklepy s on s.id = o.sklep_id
     where o.dostepna and not s.abonament
     group by o.ksiazka_id, o.format
),
tydzien as (
    select c.ksiazka_id, c.format, min(c.cena_min) as cena_tydzien
      from public.ceny_dzien c
     where c.dzien >= current_date - 7
       and c.dzien <  current_date
     group by c.ksiazka_id, c.format
)
select b.ksiazka_id,
       b.format,
       b.cena_teraz,
       t.cena_tydzien,
       round((1 - b.cena_teraz / t.cena_tydzien) * 100)::int as spadek_proc
  from biezace b
  join tydzien t on t.ksiazka_id = b.ksiazka_id and t.format = b.format
 where t.cena_tydzien > 0
   and b.cena_teraz < t.cena_tydzien;

-- Unikalny indeks jest wymagany, zeby mozna bylo odswiezac widok przez
-- REFRESH ... CONCURRENTLY, czyli bez blokowania czytajacych.
create unique index promocje_klucz  on public.promocje (ksiazka_id, format);
create index        promocje_spadek on public.promocje (spadek_proc desc);
