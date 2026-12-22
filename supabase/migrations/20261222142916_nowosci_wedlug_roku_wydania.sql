-- Nowosci wedlug ROKU WYDANIA, nie daty dodania do bazy.
--
-- Zakladka sortowala po "utworzono", a caly katalog wszedl jednego dnia
-- (29.11.2026), wiec "nowosci" byly przypadkowym wycinkiem 260 tys. pozycji.
--
-- Lista liczy sie raz na dobe (nocne odswiezanie) i po imporcie, a strona
-- czyta gotowy wiersz z tabeli liczniki - tak jak liczby formatow.
-- Swiezo zaimportowane pozycje ida na gore, potem decyduje rok i liczba ofert.
create or replace function public.odswiez_nowosci()
returns integer
language plpgsql security definer set search_path = ''
as $$
declare
  -- Do konca marca poprzedni rok to wciaz nowosc.
  v_od integer := extract(year from now() - interval '3 months')::integer;
  v_do integer := extract(year from now())::integer + 1;
  v_ids jsonb;
begin
  with kandydaci as materialized (
    select k.id, k.tytul, k.autor_tekst, k.ofert, k.utworzono::date as dzien,
           -- Czesc feedow nie podaje roku, ale ma go w tytule: "wyd. 2027", "(2026)".
           coalesce(k.rok::integer,
             substring(k.tytul from '(?i)(?:wyd\.?|wydanie|w\.)\s*(20[0-9]{2})')::integer,
             substring(k.tytul from '[(\[](20[0-9]{2})[)\]]\s*$')::integer) as r
      from public.ksiazki k
     where (k.rok between v_od and v_do or (k.rok is null and k.tytul ~ '20[0-9]{2}'))
       and k.indeksowalna and not coalesce(k.towar, false)
       and k.ofert >= 5 and k.okladka_url is not null
       and k.isbn like '97883%' and coalesce(k.autor_tekst, '') <> ''
       and k.tytul !~* '^(pakiet|etui|zestaw|kalendarz|cd mp3|audiobook)|barwion|ilustrowane brzegi|kolekcjonersk|specjaln|jubileusz|pocket|naklejk|kolorowank|serialow|filmow|wznowieni'
  ),
  najswiezsze as materialized (
    select c.*,
           btrim(public.normalizuj(regexp_replace(
             split_part(split_part(split_part(c.tytul, '. ', 1), ' (', 1), ' [', 1),
             '(?i)\s*(wyd\.?|wydanie|w\.)\s*[0-9]+.*$', ''))) as t,
           btrim(public.normalizuj(split_part(c.autor_tekst, ',', 1))) as a
      from kandydaci c
     where c.r between v_od and v_do
       and not exists (
         select 1 from public.ksiazka_kategoria kk
           join public.kategorie x on x.id = kk.kategoria_id
          where kk.ksiazka_id = c.id
            and x.slug in ('podreczniki-szkolne', 'podreczniki-akademickie', 'lektury-i-pomoce-szkolne',
                           'kalendarze', 'kolorowanki', 'literatura-obcojezyczna', 'prawo', 'nauka-jezykow'))
     order by c.dzien desc, c.r desc, c.ofert desc, c.id desc
     limit 250
  ),
  -- Wznowienie: ten sam tytul i autor ma w katalogu starsze wydanie.
  -- count(*) zamiast exists, bo przy exists planista wybiera pelne czytanie tabeli.
  sprawdzone as materialized (
    select n.*,
           (select count(*) from public.ksiazki s
             where s.szukaj @@ plainto_tsquery('simple', n.t || ' ' || n.a)
               and s.rok < v_od) as starszych,
           row_number() over (
             partition by n.t, (select string_agg(w, ' ' order by w) from unnest(string_to_array(n.a, ' ')) w)
             order by n.ofert desc, n.id desc) as ktore
      from najswiezsze n
  )
  select jsonb_agg(q.id order by q.dzien desc, q.r desc, q.ofert desc, q.id desc)
    into v_ids
    from (select * from sprawdzone where starszych = 0 and ktore = 1
           order by dzien desc, r desc, ofert desc, id desc limit 120) q;

  -- Pusty wynik nie kasuje poprzedniej, dobrej listy.
  if v_ids is null then return 0; end if;

  insert into public.liczniki (klucz, wartosc, policzono)
  values ('nowosci', v_ids, now())
  on conflict (klucz) do update set wartosc = excluded.wartosc, policzono = now();
  return jsonb_array_length(v_ids);
end $$;

create or replace function public.nowosci(p_limit integer default 60)
returns table (
  id bigint, slug text, tytul text, podtytul text, autor_tekst text, okladka_url text,
  cena_min numeric, cena numeric, ofert integer, formaty public.format_ksiazki[]
)
language sql stable security definer set search_path = ''
as $$
  select k.id, k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
         k.cena_min, k.cena_min, k.ofert, k.formaty
    from public.liczniki l
    cross join lateral jsonb_array_elements_text(l.wartosc) with ordinality as e(nr, poz)
    join public.ksiazki k on k.id = e.nr::bigint
   where l.klucz = 'nowosci' and k.ofert > 0 and k.indeksowalna
   order by e.poz
   limit greatest(1, least(coalesce(p_limit, 60), 120));
$$;

revoke execute on function public.odswiez_nowosci() from public, anon, authenticated;
grant execute on function public.odswiez_nowosci() to service_role;
grant execute on function public.nowosci(integer) to anon, authenticated, service_role;

select public.odswiez_nowosci();
