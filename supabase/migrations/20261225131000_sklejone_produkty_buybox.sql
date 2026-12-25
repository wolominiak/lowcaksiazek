-- SKLEJONE PRODUKTY BUY.BOX
--
-- BUY.BOX potrafi polaczyc dwie rozne ksiazki w jeden produkt. Na pytanie
-- o ISBN "Ery supernowej" i "Wedrujacej Ziemi" oddaje te sama liste ofert,
-- bez tytulu przy ofercie, wiec nie da sie poznac, ktora jest czyja.
-- Klient klikal "Ere supernowej" i trafial na "Wedrujaca Ziemie".
--
-- Gdy oferta z tym samym numerem wisi przy innym dziele, lista BUY.BOX
-- jest ukrywana przy obu ksiazkach i nie poprawia cen z plikow ksiegarn.
-- Zostaja oferty z plikow - ich linki prowadza do konkretnego produktu.

create or replace function public.dzielo_z_tytulu(p_tytul text, out czesc1 text, out czesc2 text, out tom text, out jezyk text)
language plpgsql immutable parallel safe set search_path to '' as $f$
declare t text := coalesce(p_tytul, ''); c text[]; r text;
begin
  jezyk := coalesce(lower(substring(t from '(?i)(angiel|niemiec|francus|hiszpa|wlos|włos|rosyj|ukrai|czes|chin|japo)[[:alpha:]]*\)?\s*$')), '');
  t := regexp_replace(t, '^\s*(cd\s*mp3|audiobook|ebook)\s+', '', 'i');
  t := regexp_replace(t, '\([^)]*\)', ' ', 'g');
  t := regexp_replace(t, '[\s.,-]*\m(wydanie|wyd\.|wersja|wer\.)\s.*$', '', 'i');
  t := regexp_replace(t, '[\s.,-]*\m(audiobook|ebook|pocket)\s*$', '', 'i');
  t := btrim(t);
  r := (regexp_match(t, '\m(?:tom|t\.|cz\.|część|księga|album)\s*(\d{1,3}|[IVX]{1,5})\M(?!\s*[-–,/]\s*\d)', 'i'))[1];
  t := btrim(regexp_replace(t, '[\s.,-]*\m(tom|t\.|cz\.|część|księga|album)\s*(\d{1,3}|[IVX]{1,5})\M(?!\s*[-–,/]\s*\d)', '. ', 'i'));
  select array_agg(x order by n) into c
    from (select public.normalizuj(s) x, n from regexp_split_to_table(t, '\.\s+|\.$') with ordinality q(s, n)) y
   where btrim(coalesce(x, '')) <> '';
  czesc1 := coalesce(c[1], '');
  -- "Dai Dark #5" i "True Beauty 11": numer na koncu to tom.
  if r is null then
    r := (regexp_match(czesc1, '\s(\d{1,3})$'))[1];
    if r is not null then czesc1 := btrim(regexp_replace(czesc1, '\s\d{1,3}$', '')); end if;
  end if;
  czesc2 := coalesce(c[2], '');
  tom := case upper(coalesce(r, '')) when '' then '' when 'I' then '1' when 'II' then '2' when 'III' then '3' when 'IV' then '4' when 'V' then '5'
    when 'VI' then '6' when 'VII' then '7' when 'VIII' then '8' when 'IX' then '9' when 'X' then '10' when 'XI' then '11' when 'XII' then '12'
    else ltrim(upper(r), '0') end;
end $f$;

-- Czy dwa tytuly to to samo dzielo (moze w innym wydaniu). W razie
-- watpliwosci "nie": lepiej ukryc dobra oferte niz sprzedac inna ksiazke.
create or replace function public.to_samo_dzielo(a text, b text) returns boolean
language plpgsql immutable parallel safe set search_path to '' as $f$
declare x record; y record; sx text[]; sy text[]; wx text[]; wy text[];
begin
  if a is null or b is null then return true; end if;
  select * into x from public.dzielo_z_tytulu(a);
  select * into y from public.dzielo_z_tytulu(b);
  if x.czesc1 = '' or y.czesc1 = '' then return true; end if;
  if x.jezyk <> y.jezyk then return false; end if;
  if x.tom <> '' and y.tom <> '' and x.tom <> y.tom then return false; end if;
  if x.czesc1 = y.czesc1 then
    return x.czesc2 = '' or y.czesc2 = '' or x.czesc2 = y.czesc2 or x.tom <> '' or y.tom <> '';
  end if;
  if x.czesc1 in (y.czesc1 || ' ' || y.czesc2) or y.czesc1 in (x.czesc1 || ' ' || x.czesc2) then return true; end if;
  if x.tom <> y.tom then return false; end if;
  if x.czesc1 = y.czesc2 or y.czesc1 = x.czesc2 then return true; end if;
  if x.tom <> '' or a ~* '^\s*pakiet' or b ~* '^\s*pakiet' then return false; end if;
  sx := regexp_split_to_array(x.czesc1, ' '); sy := regexp_split_to_array(y.czesc1, ' ');
  wx := regexp_split_to_array(btrim(x.czesc1 || ' ' || x.czesc2), ' '); wy := regexp_split_to_array(btrim(y.czesc1 || ' ' || y.czesc2), ' ');
  return (cardinality(sx) >= 2 and sx <@ wy) or (cardinality(sy) >= 2 and sy <@ wx);
end $f$;


revoke all on function public.dzielo_z_tytulu(text) from public, anon, authenticated;
revoke all on function public.to_samo_dzielo(text, text) from public, anon, authenticated;

-- Inne ksiazki, ktore w swojej OSTATNIEJ odpowiedzi BUY.BOX dostaly te same numery.
create or replace function public.sklejone_z(p_ksiazka bigint, p_numery bigint[])
returns table(inna_id bigint, wspolnych bigint)
language sql stable security definer set search_path to '' as $f$
  with kandydaci as materialized (
    select o.ksiazka_id, o.zebrano
      from public.oferty o
     where o.zrodlo = 'buybox'
       and ("substring"(o.url, 'bbclick_\d+_(\d{1,15})$'::text))::bigint = any(p_numery)
       and o.ksiazka_id <> p_ksiazka
  )
  select k.ksiazka_id, count(*)
    from kandydaci k
    join (select i.ksiazka_id, (select max(x.zebrano) from public.oferty x
                                 where x.ksiazka_id = i.ksiazka_id and x.zrodlo = 'buybox') as ostatnio
            from (select distinct ksiazka_id from kandydaci) i) z on z.ksiazka_id = k.ksiazka_id
    join public.ksiazki inna on inna.id = k.ksiazka_id
    join public.ksiazki nasza on nasza.id = p_ksiazka
   where k.zebrano >= z.ostatnio - interval '10 minutes'
     and not public.to_samo_dzielo(nasza.tytul, inna.tytul)
   group by k.ksiazka_id
$f$;
revoke all on function public.sklejone_z(bigint, bigint[]) from public, anon, authenticated;

create or replace function public.dopisz_oferty_api(p_ksiazka bigint, p_oferty jsonb, p_tytul text default null::text, p_autor text default null::text, p_tytul_echo boolean default true)
returns integer
language plpgsql
security definer
set search_path to ''
as $function$
declare
  v_dopisanych integer := 0; v_odswiezonych integer := 0;
  v_numery bigint[]; v_inne bigint[]; v_mocne bigint[]; v_najwiecej bigint := 0; v_sklejona boolean := false;
  v_nasz text; v_autor text;
begin
  if p_ksiazka is null or p_oferty is null or jsonb_array_length(p_oferty) = 0 then
    return 0;
  end if;

  if not public.odpowiedz_pasuje(p_ksiazka, p_tytul, p_autor, p_tytul_echo) then
    raise warning 'Odrzucono oferty dla ksiazki %: koperta mowi "%" / "%"',
      p_ksiazka, coalesce(p_tytul, ''), coalesce(p_autor, '');
    update public.ksiazki set api_sprawdzone = now() where id = p_ksiazka;
    return 0;
  end if;

  -- Czy BUY.BOX nie skleil tej ksiazki z inna.
  select array_agg(distinct (o->>'id')::bigint) into v_numery
    from jsonb_array_elements(p_oferty) o where o->>'id' ~ '^\d{1,15}$';
  select array_agg(s.inna_id), array_agg(s.inna_id) filter (where s.wspolnych >= 3 or s.wspolnych * 2 >= cardinality(v_numery)),
         coalesce(max(s.wspolnych), 0) into v_inne, v_mocne, v_najwiecej
    from public.sklejone_z(p_ksiazka, coalesce(v_numery, '{}')) s;
  v_sklejona := v_najwiecej >= 3 or v_najwiecej * 2 >= greatest(cardinality(v_numery), 1);

  -- Pytalismy o numer, a koperta podaje tytul innej ksiazki z katalogu.
  if not v_sklejona and not p_tytul_echo and btrim(coalesce(p_tytul, '')) <> '' then
    select tytul, autor_tekst into v_nasz, v_autor from public.ksiazki where id = p_ksiazka;
    if not public.to_samo_dzielo(v_nasz, p_tytul) then
      v_sklejona := exists (
        select 1 from public.ksiazki x
         where public.normalizuj(x.tytul) = public.normalizuj(p_tytul) and x.id <> p_ksiazka
           and btrim(coalesce(x.autor_tekst, '')) <> '' and btrim(coalesce(v_autor, '')) <> ''
           and public.autor_pasuje(v_autor, x.autor_tekst));
    end if;
  end if;

  insert into public.sklepy (slug, nazwa)
  select distinct public.slug_ksiazki(o->>'sklep'), o->>'sklep'
    from jsonb_array_elements(p_oferty) o
   where coalesce(o->>'sklep', '') <> ''
  on conflict (slug) do nothing;

  -- Stare ceny z feedu. Nigdy ze sklejonej listy: to moze byc cena innej ksiazki.
  if not v_sklejona then
    with z_api as (
      select s.id as sklep_id, (o->>'format')::public.format_ksiazki as format,
             min((o->>'cena')::numeric) as cena
        from jsonb_array_elements(p_oferty) o
        join public.sklepy s on s.slug = public.slug_ksiazki(o->>'sklep')
       where coalesce(o->>'sklep','') <> '' and (o->>'cena')::numeric > 0
         and not coalesce((o->>'abonament')::boolean, false)
       group by 1, 2
    ),
    z_feedu as (
      select f.sklep_id, f.format, min(f.id) as id
        from public.oferty f
       where f.ksiazka_id = p_ksiazka and f.zrodlo <> 'buybox' and f.dostepna
         and not coalesce(f.plan, false)
       group by 1, 2
      having count(*) = 1 and max(f.zebrano) < now() - interval '1 day'
    )
    update public.oferty f
       set cena = a.cena, zebrano = now()
      from z_feedu z join z_api a on a.sklep_id = z.sklep_id and a.format = z.format
     where f.id = z.id;
    get diagnostics v_odswiezonych = row_count;
  end if;

  -- Sklejone oferty zapisujemy ukryte, zeby rozpoznac je przy drugiej ksiazce.
  insert into public.oferty
    (ksiazka_id, sklep_id, format, cena, url, zewn_id, zrodlo, plan, dostepna, zebrano)
  select distinct on (s.id, (o->>'format')::public.format_ksiazki, coalesce(o->>'id',''))
         p_ksiazka, s.id, (o->>'format')::public.format_ksiazki,
         (o->>'cena')::numeric, o->>'url', nullif(o->>'id', ''), 'buybox',
         coalesce((o->>'abonament')::boolean, false), not v_sklejona, now()
    from jsonb_array_elements(p_oferty) o
    join public.sklepy s on s.slug = public.slug_ksiazki(o->>'sklep')
   where coalesce(o->>'sklep','') <> '' and (o->>'cena')::numeric > 0
     -- Ten sklep i format mamy juz z feedu - zostawiamy feed.
     and not exists (
       select 1 from public.oferty f
        where f.ksiazka_id = p_ksiazka
          and f.sklep_id = s.id
          and f.format = (o->>'format')::public.format_ksiazki
          and f.zrodlo <> 'buybox'
          and f.dostepna
     )
   order by s.id, (o->>'format')::public.format_ksiazki, coalesce(o->>'id',''), (o->>'cena')::numeric
  on conflict (ksiazka_id, sklep_id, format, coalesce(zewn_id, ''))
  do update set cena = excluded.cena, url = excluded.url, plan = excluded.plan,
                dostepna = excluded.dostepna, zebrano = now()
  where public.oferty.zrodlo = 'buybox';

  get diagnostics v_dopisanych = row_count;

  update public.oferty set dostepna = false
   where ksiazka_id = p_ksiazka and zrodlo = 'buybox'
     and zebrano < now() - interval '1 minute' and dostepna;

  -- Pojedyncze wspolne numery przy obu ksiazkach, a u sklejonej drugiej strony cala lista.
  if v_inne is not null then
    update public.oferty o set dostepna = false
     where o.dostepna and o.zrodlo = 'buybox'
       and (o.ksiazka_id = p_ksiazka or o.ksiazka_id = any(v_inne))
       and exists (select 1 from public.oferty d
                    where d.ksiazka_id = any(v_inne || p_ksiazka) and d.ksiazka_id <> o.ksiazka_id
                      and d.zrodlo = 'buybox' and d.zewn_id = o.zewn_id);
    if v_mocne is not null then
      update public.oferty o set dostepna = false
       where o.dostepna and o.zrodlo = 'buybox' and o.ksiazka_id = any(v_mocne);
    end if;
  end if;

  perform public.przelicz_ksiazki(array[p_ksiazka] || coalesce(v_inne, '{}'));
  update public.ksiazki set api_sprawdzone = now() where id = p_ksiazka;
  return v_dopisanych + v_odswiezonych;
end $function$;
