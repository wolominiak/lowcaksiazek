-- Przyklad rozrzutu cen na strone glowna.
--
-- Zwraca jeden prawdziwy tytul z co najmniej dwiema oferta i jego ceny.
-- Flaga wiele_sklepow mowi, czy rozrzut bierze sie z konkurencji
-- ksiegarn, czy tylko z roznicy formatow - dzieki temu tresc strony
-- glownej nie obiecuje porownania ksiegarn, ktorego w danych nie ma.
create or replace function public.przyklad_rozrzutu()
returns jsonb
language sql
stable
security invoker
set search_path = ''
as $$
  with kandydaci as (
    select k.id
    from public.ksiazki k
    join public.oferty o on o.ksiazka_id = k.id and o.dostepna = true
    where k.indeksowalna = true
      and k.okladka_url is not null
      and coalesce(o.plan, false) = false
    group by k.id
    having count(*) >= 2
       -- Grosze i rozrzuty powyzej trzykrotnosci to prawie zawsze blad
       -- w feedzie, nie okazja.
       and min(o.cena) >= 10
       and max(o.cena) / min(o.cena) between 1.25 and 3.0
    -- Losowanie zakotwiczone na dacie: przyklad zmienia sie raz na dobe,
    -- wiec godzinny cache strony glownej ma sens.
    order by md5(k.id::text || current_date::text)
    limit 1
  )
  select jsonb_build_object(
    'slug',          k.slug,
    'tytul',         k.tytul,
    'autor',         k.autor_tekst,
    'wiele_sklepow', count(distinct o.sklep_id) > 1,
    'oferty', jsonb_agg(
                jsonb_build_object('format', o.format, 'cena', o.cena, 'sklep', s.nazwa)
                order by o.cena
              )
  )
  from kandydaci w
  join public.ksiazki k on k.id = w.id
  join public.oferty  o on o.ksiazka_id = k.id and o.dostepna = true
  join public.sklepy  s on s.id = o.sklep_id
  where coalesce(o.plan, false) = false
  group by k.id, k.slug, k.tytul, k.autor_tekst;
$$;

comment on function public.przyklad_rozrzutu() is
  'Jeden prawdziwy przyklad rozrzutu cen na strone glowna. Zwraca tez flage wiele_sklepow, zeby tresc nie obiecywala konkurencji ksiegarn, ktorej w danych nie ma.';

grant execute on function public.przyklad_rozrzutu() to anon, authenticated;
