-- Opisy ksiazek z feedow, w OSOBNEJ tabeli, a nie w ksiazki.opis.
--
-- Strona ksiazki w Lowcy pokazuje ksiazki.opis automatycznie. Opisy sa
-- dla bukoteka.pl, ktora czyta te sama baze, i gdyby trafily tutaj,
-- oba serwisy pokazywalyby identyczny tekst.
create table public.opisy (
  isbn      text primary key check (isbn ~ '^97[89][0-9]{10}$'),
  opis      text not null check (length(opis) between 80 and 6000),
  zrodlo    text not null,
  zapisano  timestamptz not null default now()
);

alter table public.opisy enable row level security;
revoke all on public.opisy from anon, authenticated;
grant select on public.opisy to anon, authenticated;
grant all on public.opisy to service_role;
create policy "opisy czyta kazdy" on public.opisy for select to anon, authenticated using (true);

-- Zapisuje tylko opisy ksiazek, ktore mamy. Dluzszy opis wygrywa z krotszym,
-- a ta sama ksiegarnia moze poprawic swoj. W trybie probnym tylko liczy.
create or replace function public.zapisz_opisy(p_zrodlo text, p_opisy jsonb, p_probny boolean default true)
returns table (w_katalogu integer, zapisane integer)
language plpgsql security definer set search_path = ''
as $$
begin
  zapisane := 0;
  create temp table if not exists tmp_opisy (isbn text primary key, opis text) on commit drop;
  truncate pg_temp.tmp_opisy;

  insert into pg_temp.tmp_opisy
  select distinct on (o->>'isbn') o->>'isbn', o->>'opis'
    from jsonb_array_elements(p_opisy) o
   where o->>'isbn' ~ '^97[89][0-9]{10}$'
     and length(o->>'opis') between 80 and 6000
     and exists (select 1 from public.ksiazki k where k.isbn = o->>'isbn')
   order by o->>'isbn', length(o->>'opis') desc;
  get diagnostics w_katalogu = row_count;

  if not p_probny then
    insert into public.opisy as t (isbn, opis, zrodlo)
    select isbn, opis, p_zrodlo from pg_temp.tmp_opisy
    on conflict (isbn) do update
       set opis = excluded.opis, zrodlo = excluded.zrodlo, zapisano = now()
     where excluded.opis <> t.opis
       and (t.zrodlo = excluded.zrodlo or length(excluded.opis) > length(t.opis));
    get diagnostics zapisane = row_count;
  end if;
  return next;
end $$;

revoke execute on function public.zapisz_opisy(text, jsonb, boolean) from public, anon, authenticated;
grant execute on function public.zapisz_opisy(text, jsonb, boolean) to service_role;
