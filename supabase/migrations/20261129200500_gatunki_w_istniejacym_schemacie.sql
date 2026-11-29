-- Gatunki ida przez ISTNIEJACY schemat katalogu.
--
-- POPRAWKA DO 20261129195000. Zalozylem tam tabele kategorie przez
-- "create table if not exists", nie sprawdziwszy, czy jej nie ma.
-- Byla - w innym ksztalcie: drzewo z rodzic_id, unikalne po parze
-- (rodzic_id, slug) plus czesciowy unikat na slugu dla korzeni.
-- Polecenie przeszlo bez bledu, bo "if not exists" MILCZY przy
-- niezgodnosci, a ja zameldowalem "tabele gotowe" nie sprawdzajac.
-- Scalanie padalo potem na "there is no unique or exclusion
-- constraint matching the ON CONFLICT specification".
--
-- Katalog ma tez ksiazka_kategoria, czyli tabele laczaca - dokladnie
-- jak ksiazka_autor przy autorach. Moja kolumna ksiazki.kategoria_id
-- dublowala ten mechanizm, wiec znika. Jedna droga, nie dwie.
drop index if exists public.ksiazki_kategoria;
alter table public.ksiazki drop column if exists kategoria_id;

create or replace function public.scal_gatunki_partia()
returns void
language plpgsql security definer set search_path = ''
as $$
begin
  -- Gatunki z feedow sa plaskie, wiec sa korzeniami drzewa.
  -- Predykat przy ON CONFLICT jest konieczny, bo unikat na samym
  -- slugu jest czesciowy.
  --
  -- null::bigint, nie gole null: w "select distinct" Postgres bierze
  -- nieotypowany null za tekst i wywraca wstawienie.
  insert into public.kategorie (slug, nazwa, rodzic_id)
  select distinct public.slug_ksiazki(i.gatunek), i.gatunek, null::bigint
    from public.import_oferty i
    join partia p on p.id = i.id
   where i.gatunek <> '' and public.slug_ksiazki(i.gatunek) <> ''
  on conflict (slug) where rodzic_id is null do nothing;

  insert into public.ksiazka_kategoria (ksiazka_id, kategoria_id)
  select distinct i.ksiazka_id, c.id
    from public.import_oferty i
    join partia p on p.id = i.id
    join public.kategorie c
      on c.rodzic_id is null and c.slug = public.slug_ksiazki(i.gatunek)
   where i.ksiazka_id is not null and i.gatunek <> ''
  on conflict do nothing;
end $$;

create or replace function public.odswiez_liczniki_kategorii()
returns bigint
language plpgsql security definer set search_path = ''
as $$
declare n bigint;
begin
  update public.kategorie c
     set ksiazek = coalesce(p.ile, 0)
    from (
      select c2.id, count(distinct k.id) as ile
        from public.kategorie c2
        left join public.ksiazka_kategoria kk on kk.kategoria_id = c2.id
        left join public.ksiazki k
          on k.id = kk.ksiazka_id and k.indeksowalna and not k.towar
       group by c2.id
    ) p
   where p.id = c.id and c.ksiazek is distinct from coalesce(p.ile, 0);
  get diagnostics n = row_count;
  return n;
end $$;

create or replace function public.ksiazki_kategorii(
  p_slug text, p_limit integer default 60, p_od integer default 0
)
returns table(slug text, tytul text, podtytul text, autor_tekst text,
              okladka_url text, cena_min numeric, ofert integer,
              formaty format_ksiazki[])
language sql stable security definer set search_path = ''
as $$
  select k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
         k.cena_min, k.ofert, k.formaty
    from public.ksiazka_kategoria kk
    join public.kategorie c on c.id = kk.kategoria_id
    join public.ksiazki k on k.id = kk.ksiazka_id
   where c.slug = p_slug and c.rodzic_id is null
     and k.indeksowalna and not k.towar
   order by k.rok desc nulls last, k.ofert desc, k.cena_min asc nulls last, k.id
   limit greatest(1, least(coalesce(p_limit, 60), 200))
  offset greatest(0, coalesce(p_od, 0));
$$;

grant execute on function public.scal_gatunki_partia() to service_role;
grant execute on function public.odswiez_liczniki_kategorii() to service_role;
grant execute on function public.ksiazki_kategorii(text, integer, integer) to anon, authenticated, service_role;
