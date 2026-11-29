-- ──────────────────────────────────────────────────────────────────
-- CZY ODPOWIEDZ API DOTYCZY TEJ POZYCJI
--
-- Decyzja zapadala dotad w TypeScripcie, w funkcji napisanej OBOK
-- istniejacego autor_pasuje() i nieznajacej jej reguly z punktu 2
-- dokumentacji: jedna strona konkretna, druga zbiorowa to ROZNE
-- ksiazki, a nie brak danych. Tamta wersja laczyla po wspolnym slowie,
-- wiec "Praca zbiorowa" pasowala do wszystkiego.
--
-- Zasada: ZAWSZE wymagamy co najmniej jednego niezaleznego dowodu.
-- Co nim jest, zalezy od tego, o co pytalismy.
-- ──────────────────────────────────────────────────────────────────
create or replace function public.odpowiedz_pasuje(
  p_ksiazka    bigint,
  p_tytul      text,
  p_autor      text,
  p_tytul_echo boolean
)
returns boolean
language plpgsql
stable
security definer
set search_path = ''
as $$
declare
  k record;
  nasz_autor text;
  ich_autor  text;
begin
  select tytul, autor_tekst into k from public.ksiazki where id = p_ksiazka;
  if not found then
    return false;
  end if;

  nasz_autor := btrim(coalesce(k.autor_tekst, ''));
  ich_autor  := btrim(coalesce(p_autor, ''));

  if p_tytul_echo then
    -- Pytalismy TYTULEM, wiec tytul w kopercie jest echem naszego
    -- i nie dowodzi niczego (punkt 1). Zostaje autor i musi byc
    -- po OBU stronach: brak autora to brak dowodu, nie zgoda.
    --
    -- autor_pasuje() samo przepuszcza puste wartosci, co jest wlasciwe
    -- przy scalaniu katalogu, ale nie tutaj - stad kontrola przed nim.
    if nasz_autor = '' or ich_autor = '' then
      return false;
    end if;
    return public.autor_pasuje(nasz_autor, ich_autor);
  end if;

  -- Pytalismy NUMEREM albo oid: koperta niesie dane znalezionego
  -- produktu. Numer wskazuje juz wydanie, wiec koperta jest kontrola,
  -- a nie glownym dowodem - chodzi o osiem przypadkow z punktu 5,
  -- gdy API zwraca cudzy produkt mimo poprawnego numeru.
  --
  -- Gdy znamy obu autorow, rozstrzyga autor. Gdy nie, musi zgadzac sie
  -- tytul. Nie wymagamy obu naraz, bo rozne wydania tej samej ksiazki
  -- roznia sie podtytulem (punkt 4).
  if nasz_autor <> '' and ich_autor <> '' then
    return public.autor_pasuje(nasz_autor, ich_autor);
  end if;

  if btrim(coalesce(p_tytul, '')) = '' then
    return false;
  end if;

  return public.normalizuj(k.tytul) = public.normalizuj(p_tytul);
end $$;

grant execute on function public.odpowiedz_pasuje(bigint, text, text, boolean) to service_role;

-- dopisz_oferty_api sprawdza PRZED zapisem i przyjmuje koperte.
-- Stara dwuargumentowa wersja zostaje usunieta: zostawiona tworzylaby
-- przeciazenie, ktorego PostgREST nie umie rozstrzygnac - tak samo jak
-- przy ksiazki_formatu, gdzie dalo to puste listy formatow.
drop function if exists public.dopisz_oferty_api(bigint, jsonb);

create or replace function public.dopisz_oferty_api(
  p_ksiazka    bigint,
  p_oferty     jsonb,
  p_tytul      text default null,
  p_autor      text default null,
  p_tytul_echo boolean default true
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

  if not public.odpowiedz_pasuje(p_ksiazka, p_tytul, p_autor, p_tytul_echo) then
    raise warning 'Odrzucono oferty dla ksiazki %: koperta mowi "%" / "%"',
      p_ksiazka, coalesce(p_tytul, ''), coalesce(p_autor, '');
    return 0;
  end if;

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
  do update set cena     = excluded.cena,
                url      = excluded.url,
                plan     = excluded.plan,
                dostepna = true,
                zebrano  = now()
  where public.oferty.zrodlo = 'buybox';

  get diagnostics v_dopisanych = row_count;

  update public.oferty
     set dostepna = false
   where ksiazka_id = p_ksiazka
     and zrodlo = 'buybox'
     and zebrano < now() - interval '1 minute'
     and dostepna;

  -- Punkt 5: okladka_reczna i bb_oid to recznie naniesione poprawki
  -- po bledach API. przelicz_ksiazki ich nie dotyka, wiec ta droga
  -- ich nie nadpisze.
  perform public.przelicz_ksiazki(array[p_ksiazka]);

  return v_dopisanych;
end $$;

revoke all on function public.dopisz_oferty_api(bigint, jsonb, text, text, boolean) from public;
grant execute on function public.dopisz_oferty_api(bigint, jsonb, text, text, boolean) to service_role;
