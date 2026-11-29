-- Granice czesci mapy strony, licznik i prawdziwa data zmiany.
--
-- Plik nadrzedny liczyl czesci z count(*) i podawal przy kazdej
-- dzisiejsza date. Dwa klamstwa w jednym: Google slyszy, ze KAZDA
-- czesc zmienila sie dzis, nawet jesli nic sie nie zmienilo, i traci
-- powod, zeby lastmod traktowac powaznie. A przy rosnacym katalogu
-- lastmod jest jedynym sygnalem, ze warto pobrac plik jeszcze raz.
--
-- Funkcja dzieli pozycje indeksowalne tak samo, jak robi to czesc
-- mapy (po id, po NA_PLIK), i podaje ich liczbe oraz najswiezsza
-- date zmiany w kazdej czesci. Numeracja i kolejnosc MUSZA byc te
-- same co w mapa_ksiazki_xml(), inaczej adresy sie rozjada.
create or replace function public.mapa_czesci(p_na_plik integer default 20000)
returns table(czesc integer, ile bigint, zmieniono timestamptz)
language sql stable security definer set search_path = ''
as $$
  select ((n.rn - 1) / p_na_plik)::integer + 1 as czesc,
         count(*)::bigint as ile,
         max(n.zaktualizowano) as zmieniono
    from (
      select k.zaktualizowano,
             row_number() over (order by k.id) as rn
        from public.ksiazki k
       where k.indeksowalna
    ) n
   group by 1
   order by 1;
$$;

revoke execute on function public.mapa_czesci(integer) from public;
grant execute on function public.mapa_czesci(integer) to anon, authenticated, service_role;
