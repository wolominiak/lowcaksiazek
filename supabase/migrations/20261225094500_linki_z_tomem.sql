-- Linki ksiegarni, w ktorych jest numer tomu ("...-tom-3-..."). Czyta je
-- Bukoteka, zeby ustawic na polce serii ksiazki bez numeru w tytule.
-- Na produkcji indeks powstal przez "create index concurrently".
create index if not exists oferty_link_z_tomem on public.oferty (ksiazka_id)
  where zrodlo <> 'buybox' and url ~ '-tom-[0-9]';

create or replace view public.linki_z_tomem with (security_invoker = true) as
  select ksiazka_id, url
    from public.oferty
   where zrodlo <> 'buybox' and url ~ '-tom-[0-9]';

revoke all on public.linki_z_tomem from anon, authenticated;
grant select on public.linki_z_tomem to anon, authenticated;
