-- Wygaszanie ofert, ktorych nie ma juz w feedzie, PARTIAMI.
--
-- scal_zakoncz robilo to jednym poleceniem. Gandalf 23.12.2026 przyniosl
-- plik o polowe krotszy, do wygaszenia bylo 77 tys. ofert i polecenie
-- przekroczylo limit 8 sekund.
--
-- Wygaszone ksiazki trafiaja do kolejki przeliczenia. Dotad nie trafialy,
-- wiec liczba ofert i cena "od" zostawaly stare do nastepnego importu.
create or replace function public.wygas_oferty_partia(
  p_zrodlo text, p_od timestamptz, p_limit integer default 2000
)
returns table (wygaszone bigint, pozostalo bigint)
language plpgsql security definer set search_path = ''
as $$
begin
  with porcja as materialized (
    select o.id from public.oferty o
     where o.zrodlo = p_zrodlo and o.zebrano < p_od and o.dostepna
     order by o.zebrano
     limit greatest(1, p_limit)
  ),
  zmienione as (
    update public.oferty o set dostepna = false
      from porcja p where o.id = p.id
    returning o.ksiazka_id
  ),
  kolejka as (
    insert into public.import_dotkniete (ksiazka_id)
    select distinct z.ksiazka_id from zmienione z
    on conflict do nothing
  )
  select count(*) into wygaszone from zmienione;

  select count(*) into pozostalo from public.oferty o
   where o.zrodlo = p_zrodlo and o.zebrano < p_od and o.dostepna;
  return next;
end $$;

revoke execute on function public.wygas_oferty_partia(text, timestamptz, integer) from public, anon, authenticated;
grant execute on function public.wygas_oferty_partia(text, timestamptz, integer) to service_role;
