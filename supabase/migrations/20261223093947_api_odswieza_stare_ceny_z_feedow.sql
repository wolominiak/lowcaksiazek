-- Cena z cennika (feedu) starsza niz doba ustepuje nowszej cenie z API BUY.BOX.
--
-- Dotad API pomijalo ksiegarnie, ktore mamy z feedu. Gdy feed nie przyszedl
-- przez miesiac, stara cena blokowala nowa. Zmieniamy tylko cene i date:
-- link, zrodlo i numer zostaja z feedu, wiec nastepny import trafia w ten
-- sam wiersz. Gdy ksiegarnia ma w danym formacie kilka ofert z feedu,
-- nie wiadomo, ktorej dotyczy cena, wiec zostaja bez zmian.
create or replace function public.dopisz_oferty_api(
  p_ksiazka bigint, p_oferty jsonb, p_tytul text default null::text,
  p_autor text default null::text, p_tytul_echo boolean default true
)
returns integer
language plpgsql security definer set search_path to ''
as $function$
declare v_dopisanych integer := 0; v_odswiezonych integer := 0;
begin
  if p_ksiazka is null or p_oferty is null or jsonb_array_length(p_oferty) = 0 then
    return 0;
  end if;

  if not public.odpowiedz_pasuje(p_ksiazka, p_tytul, p_autor, p_tytul_echo) then
    raise warning 'Odrzucono oferty dla ksiazki %: koperta mowi "%" / "%"',
      p_ksiazka, coalesce(p_tytul, ''), coalesce(p_autor, '');
    update public.ksiazki set api_sprawdzone = now() where id = p_ksiazka;
    return 0;
  end if;

  insert into public.sklepy (slug, nazwa)
  select distinct public.slug_ksiazki(o->>'sklep'), o->>'sklep'
    from jsonb_array_elements(p_oferty) o
   where coalesce(o->>'sklep', '') <> ''
  on conflict (slug) do nothing;

  -- Stare ceny z feedu.
  with z_api as (
    select s.id as sklep_id, (o->>'format')::public.format_ksiazki as format,
           min((o->>'cena')::numeric) as cena
      from jsonb_array_elements(p_oferty) o
      join public.sklepy s on s.slug = public.slug_ksiazki(o->>'sklep')
     where coalesce(o->>'sklep','') <> '' and (o->>'cena')::numeric > 0
       and not coalesce((o->>'abonament')::boolean, false)
     group by 1, 2
  ),
  z_feedu as (
    select f.sklep_id, f.format, min(f.id) as id
      from public.oferty f
     where f.ksiazka_id = p_ksiazka and f.zrodlo <> 'buybox' and f.dostepna
       and not coalesce(f.plan, false)
     group by 1, 2
    having count(*) = 1 and max(f.zebrano) < now() - interval '1 day'
  )
  update public.oferty f
     set cena = a.cena, zebrano = now()
    from z_feedu z join z_api a on a.sklep_id = z.sklep_id and a.format = z.format
   where f.id = z.id;
  get diagnostics v_odswiezonych = row_count;

  insert into public.oferty
    (ksiazka_id, sklep_id, format, cena, url, zewn_id, zrodlo, plan, dostepna, zebrano)
  select distinct on (s.id, (o->>'format')::public.format_ksiazki, coalesce(o->>'id',''))
         p_ksiazka, s.id, (o->>'format')::public.format_ksiazki,
         (o->>'cena')::numeric, o->>'url', nullif(o->>'id', ''), 'buybox',
         coalesce((o->>'abonament')::boolean, false), true, now()
    from jsonb_array_elements(p_oferty) o
    join public.sklepy s on s.slug = public.slug_ksiazki(o->>'sklep')
   where coalesce(o->>'sklep','') <> '' and (o->>'cena')::numeric > 0
     -- Ten sklep i format mamy juz z feedu - zostawiamy feed.
     and not exists (
       select 1 from public.oferty f
        where f.ksiazka_id = p_ksiazka
          and f.sklep_id = s.id
          and f.format = (o->>'format')::public.format_ksiazki
          and f.zrodlo <> 'buybox'
          and f.dostepna
     )
   order by s.id, (o->>'format')::public.format_ksiazki, coalesce(o->>'id',''), (o->>'cena')::numeric
  on conflict (ksiazka_id, sklep_id, format, coalesce(zewn_id, ''))
  do update set cena = excluded.cena, url = excluded.url, plan = excluded.plan,
                dostepna = true, zebrano = now()
  where public.oferty.zrodlo = 'buybox';

  get diagnostics v_dopisanych = row_count;

  update public.oferty set dostepna = false
   where ksiazka_id = p_ksiazka and zrodlo = 'buybox'
     and zebrano < now() - interval '1 minute' and dostepna;

  perform public.przelicz_ksiazki(array[p_ksiazka]);
  update public.ksiazki set api_sprawdzone = now() where id = p_ksiazka;
  return v_dopisanych + v_odswiezonych;
end $function$;
