-- Rozpoznanie sklepow abonamentowych sklep po sklepie.
--
-- Powod: scal_plany() grupowalo cala tabele ofert po (sklep, cena)
-- z count(distinct ksiazka_id). Przy 193 tys. ofert sie wyrabialo,
-- przy 643 tys. (po imporcie Empiku) przekroczylo limit 8 sekund
-- PostgREST-a i import konczyl sie bledem na samym domknieciu - mimo
-- ze oferty byly juz scalone. Tabela tylko rosnie, wiec jedno zapytanie
-- na calosc jest tu strukturalnie zle.
--
-- Teraz liczy to jeden sklep na raz, po indeksie oferty_sklep. Nawet
-- Empik z 187 tys. ofert jest jednym przebiegiem po indeksie.

-- Pierwszy krok domkniecia filtruje po (zrodlo, zebrano). Przy samym
-- indeksie na zrodlo szlo 187 tys. trafien w sterte, zeby odrzucic
-- wszystkie.
create index if not exists oferty_zrodlo_zebrano on public.oferty (zrodlo, zebrano);
drop index if exists public.oferty_zrodlo;

-- Reguly bez zmian: cena powtarzajaca sie przy co najmniej 30 ksiazkach
-- i przy co najmniej 40% katalogu sklepu to oplata abonamentowa, nie cena
-- ksiazki. Legimi i Audioteka podaja 14,99 zl na wszystkim.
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
   where o.sklep_id = p_sklep and o.plan
     and not exists (select 1 from ceny_abonamentowe a where a.cena = o.cena);

  update public.oferty o
     set plan = true
    from ceny_abonamentowe a
   where o.sklep_id = p_sklep and o.cena = a.cena and not o.plan;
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

-- Domkniecie zostaje przy tym, co jest tanie. Abonament leci osobno,
-- sklep po sklepie, ze skryptu importu.
create or replace function public.scal_zakoncz(p_zrodlo text, p_od timestamp with time zone)
returns table(etap text, ile bigint)
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
  update public.oferty
     set dostepna = false
   where zrodlo = p_zrodlo and zebrano < p_od and dostepna;
  get diagnostics n = row_count;
  etap := 'ofert zniklych z feedu'; ile := n; return next;
end $$;

drop function if exists public.scal_plany(numeric, int);
