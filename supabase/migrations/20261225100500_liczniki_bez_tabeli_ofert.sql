-- Liczniki strony glownej i wydawnictw w granicach limitu 8 s.
--
-- Formaty: liczone z kolumny ksiazki.formaty, ktora przelicz_partie i tak
-- uzupelnia z dostepnych ofert. Poprzednio szly przez cala tabele ofert.
-- Wydawnictwa: najpierw jedno przejscie po ksiazkach, potem zlaczenie.
-- Poprzednio baza skakala po indeksie 146 tys. razy (10,6 s).
-- Wyniki obu wersji porownane na produkcji: identyczne.

create or replace function public.odswiez_liczby_formatow()
returns jsonb
language plpgsql
security definer
set search_path to ''
as $function$
declare w jsonb;
begin
  select jsonb_object_agg(f.format, f.ile) into w
    from (
      select x.format, count(*) as ile
        from public.ksiazki k
       cross join lateral unnest(k.formaty) as x(format)
       where k.indeksowalna and not k.towar
       group by x.format
    ) f;

  if w is null then return null; end if;

  insert into public.liczniki (klucz, wartosc, policzono)
  values ('formaty', w, now())
  on conflict (klucz) do update set wartosc = excluded.wartosc, policzono = now();

  return w;
end $function$;

create or replace function public.odswiez_liczniki_wydawnictw()
returns bigint
language plpgsql
security definer
set search_path to ''
as $function$
declare n bigint;
begin
  with p as materialized (
    select k.wydawnictwo_id as id, count(*) as ile
      from public.ksiazki k
     where k.indeksowalna and not k.towar and k.wydawnictwo_id is not null
     group by k.wydawnictwo_id
  )
  update public.wydawnictwa w
     set ksiazek = x.ile
    from (select w2.id, coalesce(p.ile, 0) as ile
            from public.wydawnictwa w2 left join p on p.id = w2.id) x
   where x.id = w.id and w.ksiazek is distinct from x.ile;
  get diagnostics n = row_count;
  return n;
end $function$;
