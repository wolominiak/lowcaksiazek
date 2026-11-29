-- Statystyka cen nie ma prawa nadpisywac tego, co powiedzialo API.
--
-- dopisz_oferty_api ustawia oferty.plan z przedrostka ceny ("od"),
-- czyli z wlasnego znacznika BUY.BOX dla konkretnej oferty. Regula
-- "ta sama cena przy 40% katalogu sklepu" jest tylko domyslem dla
-- feedow, ktore o abonamencie nic nie mowia - a gasila znaczniki
-- z API w kazdym sklepie, ktory progu nie spelnia.
--
-- Objaw: Audioteka ma 607 ofert, a jej najczestsza cena 49,99 zl stoi
-- przy 15% katalogu. Wszystkie znaczniki z API padaly przy kazdym
-- przeliczeniu, sklep tracil sklepy.abonament, i miesieczna oplata za
-- dostep wracala do "Najtaniej" - dokladnie ten blad, ktory kiedys
-- pokazal 22,90 zl w naglowku.
--
-- Podzial odpowiedzialnosci: API decyduje o swoich ofertach,
-- statystyka o ofertach z feedow. Sprawdzone proba cofajaca sie:
-- znacznik na ofercie Audioteki przezywa przeliczenie.
create or replace function public.scal_plany_sklepu(
  p_sklep bigint,
  prog_udzialu numeric default 0.40,
  prog_ksiazek integer default 30
)
returns table(oznaczonych bigint, abonament boolean)
language plpgsql security definer set search_path = ''
as $$
declare
  v_ksiazek numeric;
  n bigint;
  v_ma_plan boolean;
begin
  select count(distinct o.ksiazka_id) into v_ksiazek
    from public.oferty o where o.sklep_id = p_sklep;

  create temporary table ceny_abonamentowe on commit drop as
  select o.cena
    from public.oferty o
   where o.sklep_id = p_sklep
   group by o.cena
  having count(distinct o.ksiazka_id) >= prog_ksiazek
     and count(distinct o.ksiazka_id) / nullif(v_ksiazek, 0) >= prog_udzialu;

  update public.oferty o
     set plan = false
   where o.sklep_id = p_sklep and o.plan and o.zrodlo <> 'buybox'
     and not exists (select 1 from ceny_abonamentowe a where a.cena = o.cena);

  update public.oferty o
     set plan = true
    from ceny_abonamentowe a
   where o.sklep_id = p_sklep and o.cena = a.cena
     and not o.plan and o.zrodlo <> 'buybox';
  get diagnostics n = row_count;

  drop table if exists ceny_abonamentowe;

  select exists (select 1 from public.oferty o where o.sklep_id = p_sklep and o.plan)
    into v_ma_plan;

  update public.sklepy s
     set abonament = v_ma_plan
   where s.id = p_sklep and s.abonament is distinct from v_ma_plan;

  oznaczonych := n;
  abonament := v_ma_plan;
  return next;
end $$;

revoke execute on function public.scal_plany_sklepu(bigint, numeric, integer) from anon, authenticated, public;
grant execute on function public.scal_plany_sklepu(bigint, numeric, integer) to service_role;
