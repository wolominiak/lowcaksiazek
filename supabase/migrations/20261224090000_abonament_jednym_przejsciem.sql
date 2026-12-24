-- Rozpoznanie abonamentu jednym przejsciem po ofertach ksiegarni.
--
-- Poprzednia wersja czytala wszystkie oferty ksiegarni piec razy
-- i przy Publio trwala 15 s przy limicie 8 s. Teraz oferty czytane sa
-- raz, a reszta idzie po malym indeksie samych ofert abonamentowych.
--
-- Oznaczenie w tabeli sklepy poprawiane jest od razu dla wszystkich
-- ksiegarni, bo import wola te funkcje juz tylko dla swojej.

create index if not exists oferty_plan_sklep on public.oferty (sklep_id) where plan;

create or replace function public.scal_plany_sklepu(
  p_sklep bigint, prog_udzialu numeric default 0.40, prog_ksiazek integer default 30)
returns table(oznaczonych bigint, abonament boolean)
language plpgsql
security definer
set search_path to ''
as $function$
declare
  v_ceny numeric[];
  n bigint := 0;
begin
  with c as materialized (
    select o.cena, o.ksiazka_id
      from public.oferty o
     where o.sklep_id = p_sklep
     group by o.cena, o.ksiazka_id
  ),
  ile as (select count(distinct c.ksiazka_id) as ksiazek from c),
  wspolne as (
    select c.cena
      from c
     group by c.cena
    having count(*) >= prog_ksiazek
       and count(*)::numeric / nullif((select ile.ksiazek from ile), 0) >= prog_udzialu
  )
  select coalesce(array_agg(w.cena), '{}') into v_ceny
    from wspolne w where w.cena is not null;

  update public.oferty o
     set plan = false
   where o.sklep_id = p_sklep and o.plan and o.zrodlo <> 'buybox'
     and (o.cena = any(v_ceny)) is not true;

  if cardinality(v_ceny) > 0 then
    update public.oferty o
       set plan = true
     where o.sklep_id = p_sklep and o.cena = any(v_ceny)
       and not o.plan and o.zrodlo <> 'buybox';
    get diagnostics n = row_count;
  end if;

  update public.sklepy s
     set abonament = x.ma
    from (select s2.id, exists (select 1 from public.oferty o where o.sklep_id = s2.id and o.plan) as ma
            from public.sklepy s2) x
   where x.id = s.id and s.abonament is distinct from x.ma;

  oznaczonych := n;
  select s.abonament into abonament from public.sklepy s where s.id = p_sklep;
  return next;
end $function$;
