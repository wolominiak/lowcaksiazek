/*
 * REGUŁA TRZECH BRAKOW + tabela cofania.
 *
 * Zabawki i gry planszowe u gandalfa i taniejksiazki nie daja sie
 * odsiac ani po kategorii, ani po gatunku: feed nie podaje zadnej.
 * Patrz komentarz w samej funkcji.
 */
create table if not exists public.cofnij_towar (
  ksiazka_id bigint not null,
  powod      text   not null,
  kiedy      timestamptz not null default now(),
  primary key (ksiazka_id, powod)
);
comment on table public.cofnij_towar is
  'Slad po masowym oznaczaniu towar=true. Pozwala cofnac cale ciecie: update ksiazki set towar=false, indeksowalna=true from cofnij_towar where ... and powod=''...''';

create or replace function public.scal_gatunki_partia()
 returns void
 language plpgsql
 security definer
 set search_path to ''
as $function$
begin
  /*
   * Gatunek przechodzi przez dwie tabele reguł, zanim trafi do
   * katalogu. Bez nich kazdy import odtwarzal balagan: 352 gatunki
   * zamiast 148, w tym "Lalki", "Piorniki" i cztery osobne wpisy na
   * kryminal.
   *
   * gatunki_scalenia  - rozne nazwy tej samej polki w roznych
   *                     sklepach ("Sensacja i kryminal" ->
   *                     "Kryminal, sensacja, thriller").
   * gatunki_nieksiazkowe - dzialy, ktore w ogole nie sa ksiazkami.
   *                     Pozycja, ktora ma TYLKO takie, dostaje
   *                     znacznik towar i znika z serwisu.
   */
  drop table if exists gatunki_partii;
  create temporary table gatunki_partii on commit drop as
  select i.ksiazka_id,
         coalesce(s.slug_docelowy, public.slug_ksiazki(i.gatunek)) as slug,
         i.gatunek as nazwa
    from public.import_oferty i
    join partia p on p.id = i.id
    left join public.gatunki_scalenia s
      on s.slug_zrodlowy = public.slug_ksiazki(i.gatunek)
   where i.ksiazka_id is not null
     and i.gatunek <> '' and public.slug_ksiazki(i.gatunek) <> '';

  -- Pozycje, ktorych gatunek jest dzialem nieksiazkowym.
  update public.ksiazki k
     set towar = true, indeksowalna = false
    from gatunki_partii g
    join public.gatunki_nieksiazkowe n on n.slug = g.slug
   where k.id = g.ksiazka_id and not k.towar;

  -- Reszta zaklada gatunek i powiazanie.
  insert into public.kategorie (slug, nazwa, rodzic_id)
  select distinct g.slug,
         -- Nazwa docelowa, gdy gatunek powstaje ze scalenia.
         coalesce(d.nazwa, g.nazwa), null::bigint
    from gatunki_partii g
    left join public.kategorie d on d.slug = g.slug and d.rodzic_id is null
   where not exists (select 1 from public.gatunki_nieksiazkowe n where n.slug = g.slug)
  on conflict (slug) where rodzic_id is null do nothing;

  insert into public.ksiazka_kategoria (ksiazka_id, kategoria_id)
  select distinct g.ksiazka_id, c.id
    from gatunki_partii g
    join public.kategorie c on c.rodzic_id is null and c.slug = g.slug
   where not exists (select 1 from public.gatunki_nieksiazkowe n where n.slug = g.slug)
  on conflict do nothing;

  /*
   * REGUŁA TRZECH BRAKOW.
   *
   * Zabawki i gry planszowe u gandalfa i taniejksiazki nie daja sie
   * odsiac ani po kategorii, ani po gatunku: feed nie podaje zadnej.
   * Zbieg czterech brakow naraz jest za to jednoznaczny i na probce
   * 30 pozycji nie bylo ani jednej pewnej ksiazki - byly figurki
   * Schleich, Monopoly, Catan, puzzle i malowanie po numerach.
   *
   * 1. numer nie jest numerem ksiazki (patrz nizej),
   * 2. brak autora,
   * 3. brak jakiegokolwiek gatunku - ta funkcja wlasnie je zalozyla,
   *    wiec po tym miejscu brak znaczy, ze feed nic nie podal,
   * 4. brak wydawnictwa.
   *
   * Czwarty warunek dolozylem po tym, jak przy jednorazowym
   * sprzataniu 2 838 pozycji okazalo sie, ze dokladnie JEDNA miala
   * wydawce - "Znaki drogowe" ze Zdajtesty.pl - i byla publikacja.
   * Bez tego warunku reguła by ja wyciela.
   *
   * Numer ksiazkowy: prefiks 978/979 to Bookland, ktory GS1 trzyma
   * wylacznie dla ksiazek, wiec przechodzi niezaleznie od dlugosci
   * (feedy gubia i dubluja cyfry). Poza tym przechodzi dokladnie
   * dziesiec znakow, czyli ISBN-10 - ten moze zaczynac sie od
   * czegokolwiek, bo "1", "2" i "88" to angielski, francuski
   * i wloski. Ta sama reguła jest w lib/feedy.ts.
   *
   * Audiobooki sa wylaczone: plyta CD ma EAN zupelnie legalnie.
   */
  insert into public.cofnij_towar (ksiazka_id, powod)
  select distinct k.id, 'trzy_braki_import'
    from public.import_oferty i
    join partia p on p.id = i.id
    join public.ksiazki k on k.id = i.ksiazka_id
   where i.ksiazka_id is not null
     and not k.towar
     and k.wydawnictwo_id is null
     and (coalesce(btrim(k.autor_tekst), '') = ''
          or lower(btrim(k.autor_tekst)) in ('brak', '-', 'nieznany'))
     and not (regexp_replace(coalesce(k.isbn, ''), '[^0-9Xx]', '', 'g') ~ '^(978|979)'
              or length(regexp_replace(coalesce(k.isbn, ''), '[^0-9Xx]', '', 'g')) = 10)
     and not exists (select 1 from public.ksiazka_kategoria kk where kk.ksiazka_id = k.id)
     and not exists (select 1 from public.oferty o
                      where o.ksiazka_id = k.id and o.format = 'audiobook')
  on conflict do nothing;

  update public.ksiazki k
     set towar = true, indeksowalna = false
    from public.cofnij_towar c
   where c.powod = 'trzy_braki_import'
     and k.id = c.ksiazka_id and not k.towar;
end $function$;
