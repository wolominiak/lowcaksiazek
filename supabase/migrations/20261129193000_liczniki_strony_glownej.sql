-- Liczby na stronie glownej licza sie raz, nie przy kazdej odslonie.
--
-- liczby_formatow() laczylo 706 tys. ofert z 200 tys. ksiazek i robilo
-- count(distinct) przy KAZDYM wywolaniu: zmierzone 3 831 ms na
-- spokojnej bazie, przy limicie 8 s PostgREST-a. W trakcie importu
-- limit pada, zapytanie zwraca blad, strona glowna rysuje "0 tytulow
-- z cenami" - i zapamietuje te zera na godzine, bo ma revalidate 3600.
--
-- Zero na stronie glownej porownywarki to najgorsze z mozliwych
-- klamstw: mowi odwiedzajacemu, ze katalog jest pusty. Dlatego
-- poprawka jest dwuczesciowa - tu liczba przestaje byc droga,
-- a w app/page.tsx strona przestaje drukowac zero, gdy jej nie zna.
--
-- To czwarty raz tego samego ksztaltu bledu w ciagu wieczoru
-- (scal_plany, przelicz_partie, napraw_liczniki, teraz to): zapytanie
-- na calosc, ktore dziala, dopoki katalog jest maly.
create table if not exists public.liczniki (
  klucz     text primary key,
  wartosc   jsonb not null,
  policzono timestamptz not null default now()
);

alter table public.liczniki enable row level security;

drop policy if exists "liczniki do odczytu" on public.liczniki;
create policy "liczniki do odczytu" on public.liczniki
  for select to anon, authenticated using (true);

create or replace function public.odswiez_liczby_formatow()
returns jsonb
language plpgsql security definer set search_path = ''
as $$
declare w jsonb;
begin
  select jsonb_object_agg(f.format, f.ile) into w
    from (
      select o.format, count(distinct o.ksiazka_id) as ile
        from public.oferty o
        join public.ksiazki k on k.id = o.ksiazka_id
       where o.dostepna and k.indeksowalna and not k.towar
       group by o.format
    ) f;

  if w is null then return null; end if;

  insert into public.liczniki (klucz, wartosc, policzono)
  values ('formaty', w, now())
  on conflict (klucz) do update set wartosc = excluded.wartosc, policzono = now();

  return w;
end $$;

-- Odczyt jest teraz jednym wierszem: 1,1 ms zamiast 3 831 ms.
--
-- Gdy licznika jeszcze nie ma, zwracamy NULL, a nie zera - strona ma
-- wtedy nie pokazac liczby w ogole. Brak liczby jest uczciwy, zero
-- jest nieprawda.
create or replace function public.liczby_formatow()
returns jsonb
language sql stable security definer set search_path = ''
as $$
  select wartosc from public.liczniki where klucz = 'formaty';
$$;

revoke execute on function public.odswiez_liczby_formatow() from anon, authenticated, public;
grant execute on function public.odswiez_liczby_formatow() to service_role;
grant execute on function public.liczby_formatow() to anon, authenticated, service_role;

select public.odswiez_liczby_formatow();
