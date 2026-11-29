-- scal_gatunki_partia stosuje kuratorskie reguly z 20261130020000.
--
-- Bez tego kazdy nastepny import odtwarzalby balagan: 352 gatunki
-- zamiast 148, w tym "Lalki", "Piorniki" i cztery osobne wpisy na
-- kryminal. Jednorazowe sprzatanie bazy nic nie daje, jesli droga,
-- ktora te dane przychodza, zostaje bez zmian.
create or replace function public.scal_gatunki_partia()
returns void
language plpgsql security definer set search_path = ''
as $$
begin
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

  -- Pozycja, ktorej gatunek jest dzialem nieksiazkowym, dostaje
  -- znacznik towaru i znika z serwisu.
  update public.ksiazki k
     set towar = true, indeksowalna = false
    from gatunki_partii g
    join public.gatunki_nieksiazkowe n on n.slug = g.slug
   where k.id = g.ksiazka_id and not k.towar;

  insert into public.kategorie (slug, nazwa, rodzic_id)
  select distinct g.slug, coalesce(d.nazwa, g.nazwa), null::bigint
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
end $$;

grant execute on function public.scal_gatunki_partia() to service_role;

-- JEDNORAZOWE SPRZATANIE tego, co juz weszlo. Kolejnosc ma znaczenie:
-- najpierw przepinamy powiazania na gatunek docelowy, dopiero potem
-- kasujemy zrodlowy.
update public.ksiazki k
   set towar = true, indeksowalna = false
 where not k.towar
   and exists (
     select 1 from public.ksiazka_kategoria kk
      join public.kategorie c on c.id = kk.kategoria_id
      join public.gatunki_nieksiazkowe g on g.slug = c.slug
     where kk.ksiazka_id = k.id)
   and not exists (
     select 1 from public.ksiazka_kategoria kk
      join public.kategorie c on c.id = kk.kategoria_id
     where kk.ksiazka_id = k.id
       and c.slug not in (select slug from public.gatunki_nieksiazkowe));

insert into public.ksiazka_kategoria (ksiazka_id, kategoria_id)
select distinct kk.ksiazka_id, doc.id
  from public.ksiazka_kategoria kk
  join public.kategorie zr on zr.id = kk.kategoria_id and zr.rodzic_id is null
  join public.gatunki_scalenia s on s.slug_zrodlowy = zr.slug
  join public.kategorie doc on doc.slug = s.slug_docelowy and doc.rodzic_id is null
on conflict do nothing;

delete from public.ksiazka_kategoria kk
 using public.kategorie zr, public.gatunki_scalenia s
 where zr.id = kk.kategoria_id and zr.rodzic_id is null and s.slug_zrodlowy = zr.slug;

delete from public.kategorie c
 using public.gatunki_scalenia s
 where c.slug = s.slug_zrodlowy and c.rodzic_id is null;

delete from public.ksiazka_kategoria kk
 using public.kategorie c, public.gatunki_nieksiazkowe g
 where c.id = kk.kategoria_id and c.slug = g.slug and c.rodzic_id is null;

delete from public.kategorie c
 using public.gatunki_nieksiazkowe g
 where c.slug = g.slug and c.rodzic_id is null;

select public.odswiez_liczniki_kategorii();
