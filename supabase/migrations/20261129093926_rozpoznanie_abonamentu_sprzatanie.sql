-- ======================================================================
-- ROZPOZNANIE CENY ABONAMENTU - REGULA POPRAWIONA NA PRAWDZIWYCH DANYCH
--
-- Pierwsza wersja liczyla BEZWZGLEDNA liczbe ksiazek w danej cenie
-- i progla na trzydziestu. Import 1000 pozycji z Publio pokazal, ze to
-- zle: regula oznaczyla 245 ofert jako abonamentowe, a Publio
-- abonamentu nie sprzedaje. Najczestsza cena 7,99 zl obejmowala
-- 70 ksiazek - ale to tylko 7,5% katalogu tego sklepu. W Audiotece
-- cena 22,90 obejmowala praktycznie caly katalog.
--
-- Wlasciwym sygnalem jest UDZIAL W KATALOGU SKLEPU, nie liczba
-- bezwzgledna. Popularny punkt cenowy w duzej ksiegarni zawsze
-- przekroczy trzydziesci tytulow; cena abonamentu jest cena
-- przytlaczajacej wiekszosci pozycji.
--
-- Prog 40% udzialu, przy minimum 30 ksiazkach - zeby maly lub swiezo
-- importowany sklep nie wpadl w regule przypadkiem.
--
-- Stawka jest wysoka w obie strony: bez tej reguly Audioteka
-- wychodzilaby jako "najtaniej" na tysiacach tytulow, a ze zla regula
-- normalne ceny Publio znikalyby z porownania.
-- ======================================================================

create or replace function public.scal_plany(
    prog_udzialu numeric default 0.40,
    prog_ksiazek int default 30
)
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
    -- Jedna lista cen spelniajacych regule, uzyta dwa razy: raz do
    -- zgaszenia tego, co juz jej nie spelnia, raz do zapalenia reszty.
    create temporary table ceny_abonamentowe on commit drop as
    with katalogi as (
        select o.sklep_id, count(distinct o.ksiazka_id)::numeric as ksiazek_sklepu
          from public.oferty o
         group by o.sklep_id
    )
    select o.sklep_id, o.cena
      from public.oferty o
      join katalogi k on k.sklep_id = o.sklep_id
     group by o.sklep_id, o.cena, k.ksiazek_sklepu
    having count(distinct o.ksiazka_id) >= prog_ksiazek
       and count(distinct o.ksiazka_id) / nullif(k.ksiazek_sklepu, 0) >= prog_udzialu;

    update public.oferty o
       set plan = false
     where o.plan
       and not exists (
           select 1 from ceny_abonamentowe a
            where a.sklep_id = o.sklep_id and a.cena = o.cena
       );

    update public.oferty o
       set plan = true
      from ceny_abonamentowe a
     where o.sklep_id = a.sklep_id and o.cena = a.cena and not o.plan;
    get diagnostics n = row_count;

    update public.sklepy s
       set abonament = exists (
           select 1 from public.oferty o where o.sklep_id = s.id and o.plan
       )
     where s.abonament is distinct from exists (
           select 1 from public.oferty o where o.sklep_id = s.id and o.plan
       );

    drop table if exists ceny_abonamentowe;
    return n;
end $$;

revoke execute on function public.scal_plany(numeric, int) from anon, authenticated, public;
drop function if exists public.scal_plany(int);
