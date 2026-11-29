-- Odtwarzanie kolejki przeliczen partiami.
--
-- napraw_liczniki() porownywalo CALY katalog z CALA tabela ofert
-- jednym zapytaniem. Przy 212 tys. pozycji i 719 tys. ofert przestalo
-- sie miescic w 8 sekundach PostgREST-a i wywrocilo import Swiata
-- Ksiazki - juz po scaleniu, na kroku przygotowawczym.
--
-- Trzeci raz ten sam ksztalt bledu: zapytanie na calosc, ktore dziala,
-- dopoki katalog jest maly (wczesniej scal_plany i przelicz_partie).
-- Tutaj nie dalo sie tego przyspieszyc, bo kazda pozycje trzeba
-- porownac - wiec porownujemy je oknami po id.
--
-- PRZEJRZANE to liczba obejrzanych pozycji, nie dopisanych. Partia,
-- w ktorej wszystkie liczniki sie zgadzaly, dopisuje zero wierszy -
-- i gdyby to zero bylo wynikiem, petla w skrypcie uznalaby, ze praca
-- sie skonczyla, zostawiajac reszte katalogu niesprawdzona.
create or replace function public.napraw_liczniki_partia(
  p_od bigint default 0, p_ile integer default 20000
)
returns table(przejrzane bigint, dopisane bigint, pozostalo bigint, ostatni bigint)
language plpgsql security definer set search_path = ''
as $$
declare v_ostatni bigint; v_przejrzane bigint; v_dopisane bigint;
begin
  drop table if exists okno;
  create temporary table okno on commit drop as
  select k.id, k.ofert
    from public.ksiazki k
   where k.id > p_od
   order by k.id
   limit p_ile;
  create index on okno (id);

  select count(*), max(id) into v_przejrzane, v_ostatni from okno;

  if v_przejrzane = 0 then
    przejrzane := 0; dopisane := 0; pozostalo := 0; ostatni := null;
    return next; return;
  end if;

  insert into public.import_dotkniete (ksiazka_id)
  select w.id
    from okno w
    left join (
      select o.ksiazka_id, count(*) filter (where o.dostepna) as ile
        from public.oferty o
        join okno w2 on w2.id = o.ksiazka_id
       group by o.ksiazka_id
    ) p on p.ksiazka_id = w.id
   where w.ofert is distinct from coalesce(p.ile, 0)
  on conflict (ksiazka_id) do nothing;

  get diagnostics v_dopisane = row_count;

  przejrzane := v_przejrzane;
  dopisane := v_dopisane;
  select count(*) into pozostalo from public.ksiazki where id > v_ostatni;
  ostatni := v_ostatni;
  return next;
end $$;

revoke execute on function public.napraw_liczniki_partia(bigint, integer) from anon, authenticated, public;
grant execute on function public.napraw_liczniki_partia(bigint, integer) to service_role;

-- Wersja jednostrzalowa zostaje usunieta, zeby nikt jej nie wywolal
-- w dobrej wierze i nie dostal tego samego przekroczenia limitu.
drop function if exists public.napraw_liczniki();
