-- ──────────────────────────────────────────────────────────────────
-- 1. JEDNA POZYCJA KATALOGU, WIELE IDENTYFIKATOROW
--
-- Punkt 4 dokumentacji BUY.BOX: API czasem laczy w jeden produkt
-- wydania roznice sie formatem, a czasem rozdziela to, co jest jedna
-- ksiazka. Zapisane tam rozwiazanie, ktorego stara wersja nie
-- zbudowala: kilka numerow albo kilka oid na jedna pozycje katalogu.
--
-- To jest ZAPISANIE FAKTU, ze to ta sama ksiazka, zamiast zgadywania
-- z podobienstwa tytulow. Punkt 3 zabrania zgadywania wprost:
-- obcinanie podtytulu zlewa "Kasacja. Tom 1" z "Tom 2".
-- ──────────────────────────────────────────────────────────────────
create table if not exists public.ksiazka_numery (
  rodzaj     text   not null check (rodzaj in ('isbn', 'oid')),
  numer      text   not null,
  ksiazka_id bigint not null references public.ksiazki(id) on delete cascade,
  zrodlo     text,
  utworzono  timestamptz not null default now(),
  primary key (rodzaj, numer)
);

comment on table public.ksiazka_numery is
  'Numery wskazujace na pozycje katalogu. Klucz glowny na (rodzaj, numer) pilnuje, ze jeden numer prowadzi do DOKLADNIE jednej ksiazki - dzieki temu oferty roznych wydan spotykaja sie na jednej stronie zamiast zakladac kolejne.';

create index if not exists ksiazka_numery_ksiazka on public.ksiazka_numery (ksiazka_id);
alter table public.ksiazka_numery enable row level security;
drop policy if exists ksiazka_numery_odczyt on public.ksiazka_numery;
create policy ksiazka_numery_odczyt on public.ksiazka_numery for select using (true);

insert into public.ksiazka_numery (rodzaj, numer, ksiazka_id, zrodlo)
select 'isbn', k.isbn, k.id, 'katalog' from public.ksiazki k
where coalesce(k.isbn,'') <> ''
on conflict (rodzaj, numer) do nothing;

-- ──────────────────────────────────────────────────────────────────
-- 2. SCALANIE WYMAGA MOCNIEJSZEGO DOWODU NIZ OCENA ODPOWIEDZI API
--
-- autor_pasuje() przepuszcza przy JEDNYM wspolnym slowie, co jest
-- wlasciwe przy ocenie odpowiedzi API. Przy scalaniu katalogu koszt
-- jest odwrotny, bo scalenia nie da sie cofnac - i widac to na
-- danych: "Wiatr" Marcina Silwanowa i "Wiatr" Marcina Ciszewskiego
-- przeszly, bo wspolne bylo IMIE.
--
-- Regula tutaj: zbior slow jednego autora musi zawierac sie w drugim.
-- Autorzy zbiorowi wykluczeni - "praca zbiorowa" nie identyfikuje
-- nikogo, wiec "Biblia dla dzieci" jednego wydawcy zlalaby sie
-- z wydaniem innego.
-- ──────────────────────────────────────────────────────────────────
create or replace function public.mozna_scalic_pewnie(
  tytul_a text, autor_a text, tytul_b text, autor_b text
)
returns boolean
language plpgsql immutable parallel safe set search_path = ''
as $$
declare
  a text[]; b text[];
  zbiorowe text[] := array['praca','zbiorowa','opracowanie','zbiorowe',
                           'redakcja','zbior','zbiorowy','autor','autorzy','rozni'];
begin
  if public.normalizuj(coalesce(tytul_a,'')) <> public.normalizuj(coalesce(tytul_b,'')) then
    return false;
  end if;
  if btrim(coalesce(autor_a,'')) = '' or btrim(coalesce(autor_b,'')) = '' then
    return false;
  end if;
  a := public.slowa_autora(autor_a);
  b := public.slowa_autora(autor_b);
  if cardinality(a) = 0 or cardinality(b) = 0 then return false; end if;
  if a <@ zbiorowe or b <@ zbiorowe then return false; end if;
  return a <@ b or b <@ a;
end $$;

grant execute on function public.mozna_scalic_pewnie(text, text, text, text) to service_role;

-- Laczenie dwoch pozycji w jedna. Stary adres MUSI przekierowywac:
-- domena jest podpieta, wiec znikajaca podstrona siedzi w indeksie
-- Google, a 404 wyrzuca ja stamtad szybciej niz jakikolwiek inny blad.
create or replace function public.polacz_pozycje(
  p_glowna bigint, p_dolaczana bigint, p_powod text default 'scalenie duplikatu'
)
returns jsonb
language plpgsql security definer set search_path = ''
as $$
declare
  g record; d record;
  v_ofert integer := 0; v_numerow integer := 0;
begin
  if p_glowna = p_dolaczana then
    return jsonb_build_object('blad', 'ta sama pozycja');
  end if;
  select id, slug, tytul into g from public.ksiazki where id = p_glowna;
  select id, slug, tytul into d from public.ksiazki where id = p_dolaczana;
  if g.id is null or d.id is null then
    return jsonb_build_object('blad', 'nie ma takiej pozycji');
  end if;

  -- Oferty, ktore po przeniesieniu zderzylyby sie z istniejaca,
  -- usuwamy - inaczej UPDATE zlamalby klucz jednoznacznosci.
  delete from public.oferty o
   where o.ksiazka_id = p_dolaczana
     and exists (select 1 from public.oferty x
                  where x.ksiazka_id = p_glowna and x.sklep_id = o.sklep_id
                    and x.format = o.format
                    and coalesce(x.zewn_id,'') = coalesce(o.zewn_id,''));

  update public.oferty set ksiazka_id = p_glowna where ksiazka_id = p_dolaczana;
  get diagnostics v_ofert = row_count;

  update public.ksiazka_numery set ksiazka_id = p_glowna where ksiazka_id = p_dolaczana;
  get diagnostics v_numerow = row_count;

  insert into public.klikniecia (ksiazka_id, dzien, ile)
  select p_glowna, kl.dzien, kl.ile from public.klikniecia kl
   where kl.ksiazka_id = p_dolaczana
  on conflict (ksiazka_id, dzien) do update
     set ile = public.klikniecia.ile + excluded.ile;
  delete from public.klikniecia where ksiazka_id = p_dolaczana;

  insert into public.stare_adresy (stary_slug, ksiazka_id, nowy_slug, powod)
  values (d.slug, p_glowna, g.slug, p_powod)
  on conflict (stary_slug) do update
     set ksiazka_id = excluded.ksiazka_id, nowy_slug = excluded.nowy_slug,
         powod = excluded.powod;

  update public.stare_adresy set ksiazka_id = p_glowna, nowy_slug = g.slug
   where ksiazka_id = p_dolaczana;

  delete from public.ksiazki where id = p_dolaczana;
  perform public.przelicz_ksiazki(array[p_glowna]);

  return jsonb_build_object('glowna', g.slug, 'dolaczona', d.slug,
                            'ofert_przeniesionych', v_ofert,
                            'numerow_przeniesionych', v_numerow);
end $$;

revoke all on function public.polacz_pozycje(bigint, bigint, text) from public;
grant execute on function public.polacz_pozycje(bigint, bigint, text) to service_role;

-- ──────────────────────────────────────────────────────────────────
-- 3. KOGO ODSWIEZYC W NOCY
--
-- Rola jak "poziom zerowy" w starej wersji - tam chodzilo o cieply
-- cache, bo uzytkownik czekal na odpowiedz partnera do 2,8 s. U nas
-- nikt nie czeka, ale pierwszy odwiedzajacy widzi same oferty
-- z feedow. To odswiezanie zamyka luke z wyprzedzeniem.
-- ──────────────────────────────────────────────────────────────────
create or replace function public.kandydaci_do_odswiezenia(
  p_ile integer default 500,
  p_gorace_godzin integer default 2,
  p_zwykle_godzin integer default 24
)
returns table (
  id bigint, slug text, isbn text, tytul text, autor_tekst text,
  bb_oid text, api_sprawdzone timestamptz, klikniete timestamptz
)
language sql stable security definer set search_path = ''
as $$
  select k.id, k.slug, k.isbn, k.tytul, k.autor_tekst,
         k.bb_oid, k.api_sprawdzone, k.klikniete
    from public.ksiazki k
   where k.indeksowalna and not k.towar
     and (
       k.api_sprawdzone is null
       or (k.klikniete is not null and k.klikniete > now() - interval '7 days'
           and k.api_sprawdzone < now() - make_interval(hours => p_gorace_godzin))
       or k.api_sprawdzone < now() - make_interval(hours => p_zwykle_godzin)
     )
   order by
     (k.klikniete is not null and k.klikniete > now() - interval '7 days') desc,
     k.klikniete desc nulls last,
     k.api_sprawdzone asc nulls first,
     k.ofert desc
   limit greatest(1, least(p_ile, 5000));
$$;

grant execute on function public.kandydaci_do_odswiezenia(integer, integer, integer) to service_role;

-- Logo ksiegarni przychodzi w kazdej odpowiedzi API (pole logo/icon).
create or replace function public.zapisz_sklepy_bb(p_sklepy jsonb)
returns integer
language plpgsql security definer set search_path = ''
as $$
declare n integer := 0;
begin
  if p_sklepy is null or jsonb_array_length(p_sklepy) = 0 then return 0; end if;

  insert into public.sklepy (slug, nazwa, bb_shop_id, logo_url)
  select distinct on (public.slug_ksiazki(o->>'nazwa'))
         public.slug_ksiazki(o->>'nazwa'), o->>'nazwa',
         (o->>'shopId')::integer, nullif(o->>'logo', '')
    from jsonb_array_elements(p_sklepy) o
   where coalesce(o->>'nazwa','') <> '' and (o->>'shopId') ~ '^[0-9]+$'
  on conflict (slug) do update
     set bb_shop_id = coalesce(public.sklepy.bb_shop_id, excluded.bb_shop_id),
         logo_url   = coalesce(public.sklepy.logo_url,   excluded.logo_url);

  get diagnostics n = row_count;
  return n;
end $$;

revoke all on function public.zapisz_sklepy_bb(jsonb) from public;
grant execute on function public.zapisz_sklepy_bb(jsonb) to service_role;
