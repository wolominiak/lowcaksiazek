-- scal_partia dochodzi o gatunek.
--
-- MUSI byc w srodku tej funkcji, nie po scalaniu: jej ostatnia
-- instrukcja kasuje przerobione wiersze z import_oferty, wiec
-- cokolwiek wolane pozniej nie zastanie juz zadnych danych. Pierwsze
-- podejscie bylo osobna funkcja i z tego powodu nie dzialalo.
--
-- Rok i wydawnictwo UZUPELNIAMY, nigdy nie nadpisujemy: pozycja
-- opisana przez jeden feed nie moze stracic danych dlatego, ze inny
-- feed ich nie podaje. Ta sama zasada co przy oznaczeniu bestsellera.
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

  update public.ksiazki k
     set rok = i.rok
    from public.import_oferty i
    join partia p on p.id = i.id
   where i.ksiazka_id = k.id and i.rok is not null and k.rok is null;

  insert into public.wydawnictwa (slug, nazwa)
  select distinct public.slug_ksiazki(i.wydawnictwo), i.wydawnictwo
    from public.import_oferty i
    join partia p on p.id = i.id
   where i.wydawnictwo <> '' and public.slug_ksiazki(i.wydawnictwo) <> ''
  on conflict (slug) do nothing;

  update public.ksiazki k
     set wydawnictwo_id = w.id
    from public.import_oferty i
    join partia p on p.id = i.id
    join public.wydawnictwa w on w.slug = public.slug_ksiazki(i.wydawnictwo)
   where i.ksiazka_id = k.id and i.wydawnictwo <> '' and k.wydawnictwo_id is null;

  -- Gatunek. Osobna funkcja tylko dlatego, ze korzysta z tabeli
  -- tymczasowej "partia" zalozonej wyzej w tym samym wywolaniu.
  perform public.scal_gatunki_partia();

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
