-- Blokada na czas scalania, zeby dwa importy nie chodzily naraz.
--
-- Pobieranie i parsowanie feedow moga isc rownolegle bez ryzyka -
-- kazdy przebieg pisze do import_oferty pod wlasnym kluczem zrodla.
-- Grozne jest dopiero SCALANIE, z dwoch powodow:
--
-- 1. scal_nowe_partia zaklada nowe pozycje katalogu. Dwa przebiegi
--    niosace te sama ksiazke zaloza ja DWA RAZY: jeden dostanie slug
--    "tytul-autor", drugi "tytul-autor-2". Zaden nie zglosi bledu,
--    bo funkcja ma obsluge konfliktu slugow i po prostu doklada
--    koncowke. Efekt: jedna ksiazka na dwoch podstronach - dokladnie
--    to, czego ten serwis ma nie robic.
--
-- 2. przelicz_partie NIE filtruje po zrodle - bierze z kolejki
--    pierwsze N pozycji, czyje by nie byly. Przebieg A moze
--    przeliczyc ksiazke, zanim przebieg B dopisze do niej oferte,
--    a potem skasowac ja z kolejki, bo wpis B trafil na "on conflict
--    do nothing" (wiersz jeszcze tam byl). Ksiazka zostaje
--    z nieaktualnym licznikiem i poza kolejka.
--
-- Blokada siedzi w TABELI, nie w pg_advisory_lock. PostgREST chodzi
-- po puli polaczen, wiec blokada sesyjna nie przetrwalaby miedzy
-- kolejnymi wywolaniami RPC - trafialyby na rozne sesje.
create table if not exists public.blokady (
  nazwa       text primary key,
  wlasciciel  text not null,
  zajeto      timestamptz not null default now()
);

alter table public.blokady enable row level security;

-- Przeterminowanie jest konieczne. Przebieg przerwany w polowie
-- (limit czasu GitHuba, zerwane polaczenie) nie zwolni blokady sam
-- i bez tego zablokowalby wszystkie nastepne importy na zawsze.
create or replace function public.zajmij_blokade(
  p_nazwa text, p_wlasciciel text, p_minut integer default 90
)
returns table(zajeta boolean, przez text, od timestamptz)
language plpgsql security definer set search_path = ''
as $$
declare v record;
begin
  delete from public.blokady
   where nazwa = p_nazwa and zajeto < now() - make_interval(mins => p_minut);

  insert into public.blokady (nazwa, wlasciciel)
  values (p_nazwa, p_wlasciciel)
  on conflict (nazwa) do nothing;

  select * into v from public.blokady where nazwa = p_nazwa;

  zajeta := v.wlasciciel = p_wlasciciel;
  przez := v.wlasciciel;
  od := v.zajeto;
  return next;
end $$;

-- Zwalnia TYLKO wlasna blokade. Przebieg, ktory jej nie ma, nie moze
-- zdjac cudzej przez pomylke w obsludze bledu.
create or replace function public.zwolnij_blokade(p_nazwa text, p_wlasciciel text)
returns boolean
language plpgsql security definer set search_path = ''
as $$
declare n integer;
begin
  delete from public.blokady where nazwa = p_nazwa and wlasciciel = p_wlasciciel;
  get diagnostics n = row_count;
  return n > 0;
end $$;

revoke execute on function public.zajmij_blokade(text, text, integer) from anon, authenticated, public;
revoke execute on function public.zwolnij_blokade(text, text) from anon, authenticated, public;
grant execute on function public.zajmij_blokade(text, text, integer) to service_role;
grant execute on function public.zwolnij_blokade(text, text) to service_role;
