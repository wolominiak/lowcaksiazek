-- ──────────────────────────────────────────────────────────────────
-- DOCIAGANIE OFERT Z API BUY.BOX
--
-- Feed daje ceny tylko tych ksiegarn, ktore publikuja pliki
-- produktowe - Empika wsrod nich nie ma. API zwraca oferty WSZYSTKICH
-- ksiegarn partnera. Stara wersja serwisu chodzila wylacznie na API
-- i pokazywala 41 ofert tam, gdzie my z dwoch feedow mamy 4.
--
-- To nie jest kosmetyka: liczba ofert i cena minimalna ida wprost do
-- tytulu i opisu strony, czyli do wyniku w Google. "Porownanie 4 ofert,
-- najtaniej 15,90" klika sie gorzej niz "41 ofert, najtaniej 14,99" -
-- a co gorsza, to drugie bylo prawda, ktorej pierwsze nie dotrzymuje.
--
-- BEZPIECZENSTWO: kazda taka oferta ma zrodlo = 'buybox'. Dokumentacja
-- opisuje osiem przypadkow, gdy API zwraca oferty innego produktu mimo
-- poprawnego numeru. Gdyby dopasowanie okazalo sie zle, calosc cofa
-- jedno polecenie, nie ruszajac ofert z feedow:
--     delete from public.oferty where zrodlo = 'buybox';
-- ──────────────────────────────────────────────────────────────────

create or replace function public.dopisz_oferty_api(
  p_ksiazka bigint,
  p_oferty  jsonb
)
returns integer
language plpgsql
security definer
set search_path = ''
as $$
declare
  v_dopisanych integer := 0;
begin
  if p_ksiazka is null or p_oferty is null or jsonb_array_length(p_oferty) = 0 then
    return 0;
  end if;

  -- Ksiegarnie, ktorych jeszcze nie znamy, zakladamy w locie. Bez tego
  -- zlaczenie po cichu odrzucilo by oferty - dokladnie tak, jak przy
  -- pierwszym imporcie TaniaKsiazka, gdzie przepadl caly feed.
  insert into public.sklepy (slug, nazwa)
  select distinct public.slug_ksiazki(o->>'sklep'), o->>'sklep'
    from jsonb_array_elements(p_oferty) o
   where coalesce(o->>'sklep', '') <> ''
  on conflict (slug) do nothing;

  insert into public.oferty
    (ksiazka_id, sklep_id, format, cena, url, zewn_id, zrodlo, plan, dostepna, zebrano)
  select distinct on (s.id, (o->>'format')::public.format_ksiazki, coalesce(o->>'id',''))
         p_ksiazka, s.id,
         (o->>'format')::public.format_ksiazki,
         (o->>'cena')::numeric,
         o->>'url',
         nullif(o->>'id', ''),
         'buybox',
         coalesce((o->>'abonament')::boolean, false),
         true, now()
    from jsonb_array_elements(p_oferty) o
    join public.sklepy s on s.slug = public.slug_ksiazki(o->>'sklep')
   where coalesce(o->>'sklep','') <> ''
     and (o->>'cena')::numeric > 0
   order by s.id, (o->>'format')::public.format_ksiazki, coalesce(o->>'id',''), (o->>'cena')::numeric
  on conflict (ksiazka_id, sklep_id, format, coalesce(zewn_id, ''))
  -- Oferty z feedow maja wlasna, swiezsza cene i wlasny link.
  -- API ich nie nadpisuje.
  do update set cena     = excluded.cena,
                url      = excluded.url,
                plan     = excluded.plan,
                dostepna = true,
                zebrano  = now()
  where public.oferty.zrodlo = 'buybox';

  get diagnostics v_dopisanych = row_count;

  -- Oferty z API, ktorych w tej odpowiedzi juz nie ma, gasimy.
  update public.oferty
     set dostepna = false
   where ksiazka_id = p_ksiazka
     and zrodlo = 'buybox'
     and zebrano < now() - interval '1 minute'
     and dostepna;

  -- NATYCHMIASTOWE przeliczenie tej pozycji. Bez tego liczba ofert
  -- i cena minimalna - czyli to, co widac w wyniku Google - czekalyby
  -- do najblizszego importu.
  perform public.przelicz_ksiazki(array[p_ksiazka]);

  return v_dopisanych;
end $$;

revoke all on function public.dopisz_oferty_api(bigint, jsonb) from public;
grant execute on function public.dopisz_oferty_api(bigint, jsonb) to service_role;

-- przelicz_ksiazki musi szanowac znacznik towaru tak samo jak
-- przelicz_partie, inaczej dociagniecie ofert przywroci brelok
-- do indeksu. Pelna tresc - patrz migracja z brakujacymi funkcjami.
