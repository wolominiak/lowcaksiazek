-- ======================================================================
-- DOMKNIECIE ZABEZPIECZEN
--
-- Wszystkie cztery poprawki wynikaja z uwag, ktore zglosil linter
-- bezpieczenstwa Supabase zaraz po zalozeniu schematu.
-- ======================================================================

-- ----------------------------------------------------------------------
-- 1. RLS NA PARTYCJACH HISTORII CEN
--
-- RLS wlaczony na tabeli partycjonowanej dziala przy dostepie PRZEZ
-- tabele nadrzedna, ale PostgREST wystawia kazda partycje jako osobny
-- zasob, a dostep wprost do partycji omija polityki rodzica. Kazda
-- partycja potrzebuje wiec wlasnego RLS i wlasnej polityki.
-- Bez tego 48 partycji bylo otwarte na odczyt i zapis dla kazdego
-- z kluczem publicznym.
-- ----------------------------------------------------------------------
do $$
declare
    p record;
begin
    for p in
        select c.relname
          from pg_class c
          join pg_inherits i on i.inhrelid = c.oid
          join pg_class pr   on pr.oid = i.inhparent
         where pr.relname = 'ceny_dzien'
           and c.relnamespace = 'public'::regnamespace
    loop
        execute format('alter table public.%I enable row level security', p.relname);

        if not exists (
            select 1 from pg_policies
             where schemaname = 'public'
               and tablename  = p.relname
               and policyname = 'historia czyta kazdy'
        ) then
            execute format(
                'create policy "historia czyta kazdy" on public.%I for select using (true)',
                p.relname
            );
        end if;
    end loop;
end $$;

-- ----------------------------------------------------------------------
-- 2. ZAKLADANIE NOWYCH PARTYCJI
--
-- Sama instrukcja CREATE TABLE ... PARTITION OF zostawia partycje bez
-- RLS, czyli dokladnie z bledem z punktu pierwszego. Funkcja robi
-- jedno i drugie, zeby cron nie mogl tego powtorzyc.
-- ----------------------------------------------------------------------
create or replace function public.dodaj_partycje_cen(rok integer, mies integer)
returns text
language plpgsql
security definer
set search_path = ''
as $$
declare
    nazwa text;
    od    date;
    do_   date;
begin
    nazwa := format('ceny_dzien_%s_%s', rok, lpad(mies::text, 2, '0'));
    od    := make_date(rok, mies, 1);
    do_   := od + interval '1 month';

    execute format(
        'create table if not exists public.%I partition of public.ceny_dzien
         for values from (%L) to (%L)', nazwa, od, do_);

    execute format('alter table public.%I enable row level security', nazwa);

    if not exists (
        select 1 from pg_policies
         where schemaname = 'public' and tablename = nazwa
           and policyname = 'historia czyta kazdy'
    ) then
        execute format(
            'create policy "historia czyta kazdy" on public.%I for select using (true)', nazwa);
    end if;

    return nazwa;
end $$;

revoke execute on function public.dodaj_partycje_cen(integer, integer) from anon, authenticated, public;

-- ----------------------------------------------------------------------
-- 3. STALY search_path W FUNKCJACH
--
-- Funkcja bez ustalonego search_path moze zostac podstawiona przez
-- obiekt z innego schematu, jesli wywolujacy ma wlasny search_path.
-- Przy funkcjach uzytych w indeksach to dodatkowo grozi rozjechaniem
-- sie indeksu z danymi.
--
-- Pusty search_path wymaga nazw ze schematem i tak jest:
-- extensions.unaccent oraz public.bezznakow. Funkcje z pg_catalog
-- sa widoczne zawsze.
-- ----------------------------------------------------------------------
alter function public.bezznakow(text)  set search_path = '';
alter function public.normalizuj(text) set search_path = '';

-- ----------------------------------------------------------------------
-- 4. WYZWALACZ REJESTRACJI NIE MOZE BYC WOLANY Z ZEWNATRZ
--
-- profil_po_rejestracji jest SECURITY DEFINER, bo musi pisac do
-- public.profile w imieniu systemu. Supabase wystawia jednak kazda
-- funkcje ze schematu public jako /rest/v1/rpc/..., czyli byla
-- wywolywalna przez kazdego z kluczem publicznym. Wyzwalacze nie
-- sprawdzaja uprawnienia EXECUTE, wiec odebranie go nic nie psuje.
-- ----------------------------------------------------------------------
revoke execute on function public.profil_po_rejestracji() from anon, authenticated, public;
