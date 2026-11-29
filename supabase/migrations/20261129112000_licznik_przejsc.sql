-- ──────────────────────────────────────────────────────────────────
-- POPULARNOSC MIERZONA WLASNYM RUCHEM
--
-- Liczba ofert NIE jest miara popularnosci. Najwiecej wydan maja
-- lektury w domenie publicznej, bo moze je wydac kazdy - przez to
-- ranking po liczbie ofert zawsze wypycha Kordiana nad ksiazke,
-- ktora ludzie naprawde kupuja. To blad strukturalny: wgranie
-- kolejnych feedow go nie naprawi, tylko dolozy wydan Pana Tadeusza.
--
-- Jedyna uczciwa miara, ktora ten serwis moze miec na wlasnosc, to
-- przejscia do sklepu przez /go/. Czlowiek klika tam dopiero wtedy,
-- gdy chce kupic - a roboty sa odsiewane wczesniej, w trasie.
-- ──────────────────────────────────────────────────────────────────

create table if not exists public.klikniecia (
  ksiazka_id bigint  not null references public.ksiazki(id) on delete cascade,
  dzien      date    not null default current_date,
  ile        integer not null default 0,
  primary key (ksiazka_id, dzien)
);

comment on table public.klikniecia is
  'Dzienne liczniki przejsc do sklepu. SWIADOMIE bez adresu IP, bez identyfikatora sesji i bez naglowkow - sama liczba na ksiazke i dzien. Nie ma tu zadnych danych osobowych, wiec nie ma czego wyciec ani czego usuwac na zadanie.';

create index if not exists klikniecia_dzien on public.klikniecia (dzien desc);

-- RLS bez zadnej polityki: PostgREST nie wpusci tu nikogo z zewnatrz.
-- Zapis i odczyt ida wylacznie przez funkcje ponizej.
alter table public.klikniecia enable row level security;

create or replace function public.zapisz_klikniecie(p_oferta bigint)
returns void
language plpgsql
security definer
set search_path = ''
as $$
declare
  v_ksiazka bigint;
begin
  select o.ksiazka_id into v_ksiazka
  from public.oferty o
  where o.id = p_oferta;

  if v_ksiazka is null then
    return;
  end if;

  insert into public.klikniecia (ksiazka_id, dzien, ile)
  values (v_ksiazka, current_date, 1)
  on conflict (ksiazka_id, dzien)
    do update set ile = public.klikniecia.ile + 1;
end;
$$;

revoke all on function public.zapisz_klikniecie(bigint) from public;
grant execute on function public.zapisz_klikniecie(bigint) to anon, authenticated;

create or replace function public.bestsellery(ile_dni integer default 30,
                                              ile_pozycji integer default 60)
returns table (
  id bigint, slug text, tytul text, podtytul text, autor_tekst text,
  okladka_url text, cena_min numeric, ofert integer,
  formaty public.format_ksiazki[], klikniec bigint
)
language sql
stable
security definer
set search_path = ''
as $$
  select k.id, k.slug, k.tytul, k.podtytul, k.autor_tekst,
         k.okladka_url, k.cena_min, k.ofert, k.formaty,
         sum(kl.ile)::bigint as klikniec
  from public.klikniecia kl
  join public.ksiazki k on k.id = kl.ksiazka_id
  where kl.dzien >= current_date - ile_dni
    and k.indeksowalna = true
    and k.ofert > 0
  group by k.id
  order by sum(kl.ile) desc, k.cena_min asc nulls last
  limit ile_pozycji;
$$;

grant execute on function public.bestsellery(integer, integer) to anon, authenticated;

-- Sprawdzone JAKO anon, nie jako wlasciciel bazy: insert i ON CONFLICT
-- DO UPDATE przechodza, pg_safeupdate ich nie blokuje.
