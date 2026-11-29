-- Bestsellery oznaczone przez ksiegarnie w feedach.
--
-- Powod: ranking "Najpopularniejsze" liczony po liczbie ofert wyciagal
-- na gore klasyki z domeny publicznej - sa wszedzie, wiec maja najwiecej
-- ofert, ale nikt ich nie kupuje. Feed TaniaKsiazka ma wlasny atrybut
-- Bestseller; to oznaczenie ksiegarni, czyli sygnal sprzedazowy, ktorego
-- sami nie mamy.
--
-- Zasada: wlasne przejscia czytelnikow sa pierwsze, oznaczenie ksiegarni
-- jest uzupelnieniem na start, dopoki licznikow jest malo.

alter table public.import_oferty
  add column if not exists bestseller boolean not null default false;

alter table public.ksiazki
  add column if not exists bestseller_sklepu boolean not null default false;

create index if not exists ksiazki_bestseller_sklepu_idx
  on public.ksiazki (id) where bestseller_sklepu;

-- scal_sklepy: wersja distinct-first. Poprzednia liczyla slug_ksiazki()
-- dla kazdego z miliona wierszy importu i wpadala w statement timeout.
create or replace function public.scal_sklepy()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
  insert into public.sklepy (slug, nazwa)
  select public.slug_ksiazki(s.sklep), s.sklep
    from (select distinct i.sklep from public.import_oferty i where i.sklep <> '') s
  on conflict (slug) do nothing;

  get diagnostics n = row_count;
  return n;
end $$;

-- scal_partia: dochodzi przeniesienie oznaczenia bestsellera na pozycje
-- katalogu. Tylko ustawia, nigdy nie zdejmuje - ksiazka oznaczona przez
-- jedna ksiegarnie nie przestaje byc bestsellerem dlatego, ze inny feed
-- jej tak nie opisuje.
create or replace function public.scal_partia(
  p_zrodlo text, p_limit integer default 5000, p_tylko_oferty boolean default false
)
returns table(przerobione bigint, pozostalo bigint)
language plpgsql security definer set search_path = ''
as $$
declare n bigint; brakujace text;
begin
  drop table if exists partia;
  create temporary table partia on commit drop as
  select id from public.import_oferty where zrodlo = p_zrodlo order by id limit p_limit;
  create index on partia (id);

  select count(*) into n from partia;
  if n = 0 then
    przerobione := 0;
    select count(*) into pozostalo from public.import_oferty where zrodlo = p_zrodlo;
    return next; return;
  end if;

  -- Bez wiersza w sklepy oferta przepada po cichu. Raz zgubilo to
  -- 145 tys. ofert TaniejKsiazki przy raporcie "sukces".
  select string_agg(distinct i.sklep, ', ') into brakujace
    from public.import_oferty i join partia p on p.id = i.id
   where i.sklep <> ''
     and not exists (select 1 from public.sklepy s where s.slug = public.slug_ksiazki(i.sklep));
  if brakujace is not null then
    raise exception 'Brak wiersza w tabeli sklepy dla: %. Wywolaj scal_sklepy() PRZED scalaniem.', brakujace;
  end if;

  update public.import_oferty i set ksiazka_id = n2.ksiazka_id
    from public.ksiazka_numery n2, partia p
   where i.id = p.id and i.ksiazka_id is null
     and i.isbn <> '' and n2.rodzaj = 'isbn' and n2.numer = i.isbn;

  with dopasowania as (
    select distinct on (i.id) i.id as import_id, k.id as ksiazka_id
      from public.import_oferty i
      join partia p on p.id = i.id
      join public.ksiazki k on public.normalizuj(k.tytul) = public.normalizuj(i.tytul)
     where i.ksiazka_id is null and i.tytul <> '' and i.autor <> ''
       and coalesce(k.autor_tekst, '') <> ''
       and public.autor_pasuje(i.autor, k.autor_tekst)
     order by i.id, k.ofert desc, k.id
  )
  update public.import_oferty i set ksiazka_id = d.ksiazka_id
    from dopasowania d where i.id = d.import_id;

  if p_tylko_oferty then
    delete from public.import_oferty i using partia p
     where i.id = p.id and i.ksiazka_id is null;
  else
    perform public.scal_nowe_partia();
  end if;

  insert into public.oferty
    (ksiazka_id, sklep_id, format, cena, cena_katalogowa, url, zewn_id, zrodlo, dostepna, zebrano)
  select distinct on (i.ksiazka_id, s.id, i.format, i.zewn_id)
         i.ksiazka_id, s.id, i.format, i.cena, i.cena_katalogowa,
         i.url, nullif(i.zewn_id, ''), i.zrodlo, true, now()
    from public.import_oferty i
    join partia p on p.id = i.id
    join public.sklepy s on s.slug = public.slug_ksiazki(i.sklep)
   where i.ksiazka_id is not null
   order by i.ksiazka_id, s.id, i.format, i.zewn_id, i.cena
  on conflict (ksiazka_id, sklep_id, format, coalesce(zewn_id, ''))
  do update set cena = excluded.cena, cena_katalogowa = excluded.cena_katalogowa,
                url = excluded.url, zrodlo = excluded.zrodlo,
                dostepna = true, zebrano = now();

  update public.ksiazki k
     set bestseller_sklepu = true
    from public.import_oferty i
    join partia p on p.id = i.id
   where i.ksiazka_id = k.id and i.bestseller and not k.bestseller_sklepu;

  insert into public.import_dotkniete (ksiazka_id)
  select distinct i.ksiazka_id from public.import_oferty i
   join partia p on p.id = i.id where i.ksiazka_id is not null
  on conflict (ksiazka_id) do nothing;

  delete from public.import_oferty i using partia p where i.id = p.id;

  przerobione := n;
  select count(*) into pozostalo from public.import_oferty where zrodlo = p_zrodlo;
  return next;
end $$;

grant execute on function public.scal_partia(text, integer, boolean) to service_role;

-- Ranking: wlasne przejscia najpierw, oznaczenie ksiegarni jako
-- uzupelnienie. Pozycja bez jednego i drugiego nie wchodzi w ogole,
-- zeby lista nie wracala do klasykow z domeny publicznej.
create or replace function public.bestsellery(
  ile_dni integer default 30, ile_pozycji integer default 60
)
returns table(id bigint, slug text, tytul text, podtytul text, autor_tekst text,
              okladka_url text, cena_min numeric, ofert integer,
              formaty format_ksiazki[], klikniec bigint)
language sql stable security definer set search_path = ''
as $$
  with wlasne as (
    select k.id, sum(kl.ile)::bigint as klikniec
      from public.klikniecia kl
      join public.ksiazki k on k.id = kl.ksiazka_id
     where kl.dzien >= current_date - ile_dni
       and k.indeksowalna and not k.towar and k.ofert > 0
     group by k.id
  )
  select k.id, k.slug, k.tytul, k.podtytul, k.autor_tekst,
         k.okladka_url, k.cena_min, k.ofert, k.formaty,
         coalesce(w.klikniec, 0) as klikniec
    from public.ksiazki k
    left join wlasne w on w.id = k.id
   where k.indeksowalna and not k.towar and k.ofert > 0
     and (w.klikniec is not null or k.bestseller_sklepu)
   order by coalesce(w.klikniec, 0) desc,
            k.ofert desc,
            k.cena_min asc nulls last
   limit ile_pozycji;
$$;
