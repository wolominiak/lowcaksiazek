-- ======================================================================
-- WYSZUKIWARKA
--
-- Dwa przebiegi, laczone i wazone:
--
--   1. PELNOTEKSTOWY po tsvector. Lapie cale slowa, respektuje wagi
--      (tytul > podtytul > autor) i jest szybki. Wynik mnozymy razy
--      dwa, bo trafienie w slowo jest mocniejszym sygnalem niz
--      podobienstwo ksztaltu.
--
--   2. TRIGRAMOWY po znormalizowanym tytule. Lapie literowki
--      ("chlopki", "rilley") i odmiane, ktorej konfiguracja 'simple'
--      nie zna, bo Supabase nie ma polskiego slownika ispell.
--
-- Stara wersja miala tutaj LIKE i nie radzila sobie ani z jednym,
-- ani z drugim.
--
-- search_path ustawiony na extensions, a nie pusty: operator %
-- z pg_trgm musi byc rozwiazywalny, bo tylko on korzysta z indeksu
-- GIN. Zapis similarity() > prog indeksu NIE uzywa.
-- ======================================================================

create or replace function public.szukaj_ksiazki(
    fraza text,
    ile   integer default 30
)
returns table (
    id          bigint,
    slug        text,
    tytul       text,
    podtytul    text,
    autor_tekst text,
    okladka_url text,
    cena_min    numeric,
    ofert       integer,
    formaty     public.format_ksiazki[],
    trafnosc    real
)
language sql
stable
parallel safe
set search_path = extensions
as $$
with zapytanie as (
    select public.normalizuj(coalesce(fraza, '')) as norm
),
pelnotekstowe as (
    select k.id,
           ts_rank_cd(k.szukaj,
                      websearch_to_tsquery('simple', z.norm)) * 2 as r
      from public.ksiazki k, zapytanie z
     where z.norm <> ''
       and k.szukaj @@ websearch_to_tsquery('simple', z.norm)
     limit 500
),
podobne as (
    select k.id,
           similarity(public.normalizuj(k.tytul), z.norm) as r
      from public.ksiazki k, zapytanie z
     where z.norm <> ''
       and public.normalizuj(k.tytul) % z.norm
     limit 200
),
razem as (
    select t.id, max(t.r) as r
      from (select * from pelnotekstowe
            union all
            select * from podobne) t
     group by t.id
)
select k.id, k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
       k.cena_min, k.ofert, k.formaty, r.r::real
  from razem r
  join public.ksiazki k on k.id = r.id
 -- Przy rownej trafnosci wyzej idzie pozycja z wieksza liczba ofert:
 -- to zwykle wydanie glowne, a nie wznowienie z jednym sklepem.
 order by r.r desc, k.ofert desc
 limit greatest(1, least(coalesce(ile, 30), 100));
$$;

comment on function public.szukaj_ksiazki(text, integer) is
  'Wyszukiwanie ksiazek: tsvector z wagami plus trigramy na literowki. Zwraca posortowane po trafnosci.';
