-- Oceny czytelnikow Bukoteki (1-5 gwiazdek).
-- Przegladarka wola ocen_ksiazke() bezposrednio, dzieki czemu baza widzi
-- prawdziwy adres IP (naglowek cf-connecting-ip ustawia Cloudflare, nie klient).
-- Zapisujemy tylko skrot adresu z tajna sola: jeden glos na ksiazke.

create table public.oceny_glosy (
  isbn text not null,
  kto bytea not null,
  ocena smallint not null check (ocena between 1 and 5),
  kiedy timestamptz not null default now(),
  primary key (isbn, kto)
);
create index oceny_glosy_kto on public.oceny_glosy (kto, kiedy);

create table public.oceny_sol (jeden boolean primary key default true check (jeden), sol bytea not null);
insert into public.oceny_sol (sol) values (extensions.gen_random_bytes(32));

create table public.oceny (
  isbn text primary key,
  suma integer not null,
  ile integer not null
);

alter table public.oceny_glosy enable row level security;
alter table public.oceny_sol enable row level security;
alter table public.oceny enable row level security;
revoke all on public.oceny_glosy, public.oceny_sol, public.oceny from public, anon, authenticated;
grant select on public.oceny to anon, authenticated;
create policy "oceny czyta kazdy" on public.oceny for select using (true);

create or replace function public.ocen_ksiazke(p_isbn text, p_ocena integer)
returns json
language plpgsql security definer set search_path = ''
as $$
declare
  v_ip inet;
  v_kto bytea;
begin
  if p_ocena is null or p_ocena not between 1 and 5 or p_isbn !~ '^97[89][0-9]{10}$' then
    raise exception 'zla ocena' using errcode = '22023';
  end if;
  if not exists (select 1 from public.ksiazki k where k.isbn = p_isbn and k.isbn <> '' and k.isbn is not null) then
    raise exception 'nie ma takiej ksiazki' using errcode = '22023';
  end if;

  v_ip := nullif(nullif(current_setting('request.headers', true), '')::json ->> 'cf-connecting-ip', '')::inet;
  if v_ip is null then
    raise exception 'brak adresu' using errcode = '22023';
  end if;
  -- Jedno lacze IPv6 ma miliardy adresow, wiec liczy sie cala siec /64.
  if family(v_ip) = 6 then v_ip := network(set_masklen(v_ip, 64)); end if;
  select extensions.hmac(convert_to(host(v_ip), 'UTF8'), s.sol, 'sha256') into v_kto from public.oceny_sol s;

  -- Najwyzej 30 glosow na dobe z jednego adresu.
  if (select count(*) from public.oceny_glosy g where g.kto = v_kto and g.kiedy > now() - interval '1 day') >= 30
     and not exists (select 1 from public.oceny_glosy g where g.kto = v_kto and g.isbn = p_isbn) then
    raise exception 'za duzo ocen' using errcode = '54000';
  end if;

  insert into public.oceny_glosy as g (isbn, kto, ocena) values (p_isbn, v_kto, p_ocena)
  on conflict (isbn, kto) do update set ocena = excluded.ocena, kiedy = now();

  insert into public.oceny as o (isbn, suma, ile)
  select p_isbn, sum(g.ocena), count(*) from public.oceny_glosy g where g.isbn = p_isbn
  on conflict (isbn) do update set suma = excluded.suma, ile = excluded.ile;

  return (select json_build_object('suma', o.suma, 'ile', o.ile) from public.oceny o where o.isbn = p_isbn);
end $$;

revoke execute on function public.ocen_ksiazke(text, integer) from public;
grant execute on function public.ocen_ksiazke(text, integer) to anon, authenticated, service_role;
