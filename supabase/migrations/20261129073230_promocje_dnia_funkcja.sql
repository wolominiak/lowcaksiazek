-- ======================================================================
-- DOSTEP DO PROMOCJI
--
-- Widok materializowany nie podlega RLS, wiec zostal odciety od rol
-- publicznych. Zamiast otwierac go w calosci, wystawiamy funkcje:
-- zwraca gotowe wiersze do wyswietlenia, z twardym limitem i bez
-- mozliwosci dowolnego filtrowania czy sortowania przez klienta.
-- ======================================================================

create or replace function public.promocje_dnia(
    ile    integer default 60,
    format public.format_ksiazki default null
)
returns table (
    slug         text,
    tytul        text,
    autor_tekst  text,
    okladka_url  text,
    format       public.format_ksiazki,
    cena_teraz   numeric,
    cena_tydzien numeric,
    spadek_proc  integer
)
language sql
stable
security definer
set search_path = ''
as $$
  select k.slug, k.tytul, k.autor_tekst, k.okladka_url,
         p.format, p.cena_teraz, p.cena_tydzien, p.spadek_proc
    from public.promocje p
    join public.ksiazki k on k.id = p.ksiazka_id
   where k.indeksowalna
     and (promocje_dnia.format is null or p.format = promocje_dnia.format)
   order by p.spadek_proc desc, k.ofert desc
   limit greatest(1, least(coalesce(ile, 60), 200));
$$;

comment on function public.promocje_dnia(integer, public.format_ksiazki) is
  'Promocje dnia do wyswietlenia. Widok materializowany zostaje prywatny, klient dostaje tylko ten odczyt.';

grant execute on function public.promocje_dnia(integer, public.format_ksiazki) to anon, authenticated;
