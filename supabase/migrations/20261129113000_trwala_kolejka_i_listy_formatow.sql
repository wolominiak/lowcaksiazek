-- ──────────────────────────────────────────────────────────────────
-- 1. TRWALA KOLEJKA PRZELICZEN
--
-- import_dotkniete bylo UNLOGGED. Gdy baza zrestartowala sie w trakcie
-- przeliczania po imporcie TaniaKsiazka, kolejka zniknela i katalog
-- zostal w polowie: 40 315 ksiazek mialo prawdziwe oferty i licznik
-- zero, czyli bylo niewidocznych w calym serwisie. Skrypt zglosil
-- tylko "Database connection error" i nie mial czym tego naprawic.
--
-- Oszczednosc na WAL przy 40 tysiacach identyfikatorow jest zadna,
-- a kosztowala polowe katalogu.
-- ──────────────────────────────────────────────────────────────────
alter table public.import_dotkniete set logged;

-- Naprawa po przerwanym przebiegu. Nie zgaduje, co bylo w kolejce -
-- odtwarza ja z faktycznego stanu ofert.
create or replace function public.napraw_liczniki()
returns bigint
language plpgsql
security definer
set search_path = ''
as $$
declare n bigint;
begin
    insert into public.import_dotkniete (ksiazka_id)
    select k.id
      from public.ksiazki k
      left join (
        select o.ksiazka_id, count(*) filter (where o.dostepna) as ile
          from public.oferty o group by o.ksiazka_id
      ) p on p.ksiazka_id = k.id
     where k.ofert is distinct from coalesce(p.ile, 0)
    on conflict (ksiazka_id) do nothing;

    get diagnostics n = row_count;
    return n;
end $$;

comment on function public.napraw_liczniki() is
  'Odbudowuje kolejke przeliczen z faktycznego stanu ofert. Uruchamiane na poczatku kazdego przeliczania, wiec kazdy przerwany przebieg naprawia sie sam przy nastepnym.';

grant execute on function public.napraw_liczniki() to service_role;

-- ──────────────────────────────────────────────────────────────────
-- 2. LISTY WEDLUG FORMATU
--
-- Kolumna ceny_min trzyma najnizsza cene OSOBNO dla kazdego formatu,
-- wiec "najtansze ebooki" to nie to samo co sortowanie po cena_min,
-- ktora moze pochodzic z audiobooka.
-- ──────────────────────────────────────────────────────────────────
create index if not exists ksiazki_cena_ebook
  on public.ksiazki (((ceny_min->>'ebook')::numeric))
  where indeksowalna and formaty @> '{ebook}'::public.format_ksiazki[];

create index if not exists ksiazki_cena_audiobook
  on public.ksiazki (((ceny_min->>'audiobook')::numeric))
  where indeksowalna and formaty @> '{audiobook}'::public.format_ksiazki[];

create index if not exists ksiazki_cena_papier
  on public.ksiazki (((ceny_min->>'papier')::numeric))
  where indeksowalna and formaty @> '{papier}'::public.format_ksiazki[];

create index if not exists ksiazki_cena_uzywana
  on public.ksiazki (((ceny_min->>'uzywana')::numeric))
  where indeksowalna and formaty @> '{uzywana}'::public.format_ksiazki[];

create or replace function public.ksiazki_formatu(
  p_format   public.format_ksiazki,
  p_porzadek text    default 'cena',
  p_limit    integer default 24,
  p_od       integer default 0,
  p_od_ceny  numeric default null,
  p_do_ceny  numeric default null
)
returns table (
  id bigint, slug text, tytul text, podtytul text, autor_tekst text,
  okladka_url text, cena numeric, ofert integer,
  formaty public.format_ksiazki[]
)
language plpgsql
stable
security definer
set search_path = ''
as $$
declare
  v_limit integer := greatest(1, least(coalesce(p_limit, 24), 120));
  v_od    integer := greatest(0, coalesce(p_od, 0));
begin
  -- Dwie osobne galezie zamiast CASE w ORDER BY: CASE uniemozliwia
  -- uzycie indeksu i przy 212 tysiacach pozycji kazde wejscie konczy
  -- sie pelnym sortowaniem tabeli.
  if p_porzadek = 'nowe' then
    return query
      select k.id, k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
             (k.ceny_min->>p_format::text)::numeric, k.ofert, k.formaty
        from public.ksiazki k
       where k.indeksowalna
         and k.formaty @> array[p_format]
         and (p_od_ceny is null or (k.ceny_min->>p_format::text)::numeric >= p_od_ceny)
         and (p_do_ceny is null or (k.ceny_min->>p_format::text)::numeric <= p_do_ceny)
       order by k.utworzono desc, k.id desc
       limit v_limit offset v_od;
  else
    return query
      select k.id, k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
             (k.ceny_min->>p_format::text)::numeric, k.ofert, k.formaty
        from public.ksiazki k
       where k.indeksowalna
         and k.formaty @> array[p_format]
         and (k.ceny_min->>p_format::text) is not null
         and (p_od_ceny is null or (k.ceny_min->>p_format::text)::numeric >= p_od_ceny)
         and (p_do_ceny is null or (k.ceny_min->>p_format::text)::numeric <= p_do_ceny)
       order by (k.ceny_min->>p_format::text)::numeric asc, k.id
       limit v_limit offset v_od;
  end if;
end $$;

grant execute on function public.ksiazki_formatu(public.format_ksiazki, text, integer, integer, numeric, numeric)
  to anon, authenticated;

-- ──────────────────────────────────────────────────────────────────
-- 3. PRZYKLAD NA STRONIE GLOWNEJ WOLI POROWNANIE MIEDZY KSIEGARNIAMI
--
-- Po wgraniu TaniaKsiazka jest 4371 tytulow z konkurencyjnymi ofertami
-- w tym samym formacie. Takie porownanie jest mocniejszym dowodem niz
-- roznica miedzy ebookiem a audiobookiem, wiec idzie pierwsze.
-- ──────────────────────────────────────────────────────────────────
create or replace function public.przyklad_rozrzutu()
returns jsonb
language sql
stable
security invoker
set search_path = ''
as $$
  with kandydaci as (
    select k.id,
           count(distinct o.sklep_id) > 1 as wiele_sklepow
    from public.ksiazki k
    join public.oferty o on o.ksiazka_id = k.id and o.dostepna = true
    where k.indeksowalna = true
      and k.okladka_url is not null
      and coalesce(o.plan, false) = false
    group by k.id
    having count(*) >= 2
       and min(o.cena) >= 10
       and max(o.cena) / min(o.cena) between 1.25 and 3.0
    order by wiele_sklepow desc, md5(k.id::text || current_date::text)
    limit 1
  )
  select jsonb_build_object(
    'slug',          k.slug,
    'tytul',         k.tytul,
    'autor',         k.autor_tekst,
    'wiele_sklepow', count(distinct o.sklep_id) > 1,
    'oferty', jsonb_agg(
                jsonb_build_object('format', o.format, 'cena', o.cena, 'sklep', s.nazwa)
                order by o.cena
              )
  )
  from kandydaci w
  join public.ksiazki k on k.id = w.id
  join public.oferty  o on o.ksiazka_id = k.id and o.dostepna = true
  join public.sklepy  s on s.id = o.sklep_id
  where coalesce(o.plan, false) = false
  group by k.id, k.slug, k.tytul, k.autor_tekst;
$$;

grant execute on function public.przyklad_rozrzutu() to anon, authenticated;

-- ──────────────────────────────────────────────────────────────────
-- 4. USUNIECIE STAREGO PRZECIAZENIA
--
-- ksiazki_formatu powstala najpierw w wersji czteroargumentowej,
-- potem doszly granice cenowe. CREATE OR REPLACE z INNA lista
-- argumentow NIE zastepuje funkcji - tworzy druga. W bazie siedzialy
-- wiec obie, a PostgREST przy wywolaniu z czterema parametrami nie
-- umie wybrac miedzy nimi i zwraca blad. Skutek: /format/papier
-- pokazywalo pusta liste przy 168 390 pozycjach w katalogu.
-- ──────────────────────────────────────────────────────────────────
drop function if exists public.ksiazki_formatu(public.format_ksiazki, text, integer, integer);
