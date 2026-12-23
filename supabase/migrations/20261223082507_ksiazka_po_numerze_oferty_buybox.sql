-- Stare adresy Bukoteki /sklep/{numer} to numery ofert BUY.BOX.
-- Indeks i funkcja pozwalaja po numerze znalezc ksiazke.
set local lock_timeout = '5s';
set local statement_timeout = '180s';

create index if not exists oferty_numer_bb
  on public.oferty (((substring(url from 'bbclick_\d+_(\d{1,15})$'))::bigint))
  where zrodlo = 'buybox';

-- Ten sam numer bywa przy kilku wydaniach. Wygrywa to, ktore ma najwiecej ofert.
create or replace function public.isbn_z_oferty(p_numer bigint)
returns text
language sql stable set search_path = ''
as $$
  select k.isbn
    from public.oferty o
    join public.ksiazki k on k.id = o.ksiazka_id
   where o.zrodlo = 'buybox'
     and (substring(o.url from 'bbclick_\d+_(\d{1,15})$'))::bigint = p_numer
     and k.isbn like '97%' and not coalesce(k.towar, false)
   order by k.ofert desc nulls last, o.dostepna desc, k.id
   limit 1
$$;

revoke execute on function public.isbn_z_oferty(bigint) from public;
grant execute on function public.isbn_z_oferty(bigint) to anon, authenticated, service_role;
