-- ──────────────────────────────────────────────────────────────────
-- MIGRACJA DOGANIAJACA, czesc 2: autorzy i listy
--
-- Jak czesc 1: zrzut obiektow, ktore powstaly wprost w bazie i nigdy
-- nie trafily do repozytorium. Wszystko idempotentne.
-- ──────────────────────────────────────────────────────────────────

CREATE OR REPLACE FUNCTION public.slug_autora(nazwa text)
 RETURNS text
 LANGUAGE sql
 IMMUTABLE PARALLEL SAFE
 SET search_path TO ''
AS $function$
  select nullif(
           btrim(regexp_replace(lower(public.bezznakow(coalesce(nazwa, ''))),
                                '[^a-z0-9]+', '-', 'g'), '-'),
           ''
         )
$function$;

-- Rozbicie pola autora na osoby.
--
-- Uwaga na przecinek: "Sullivan, Michael" to JEDNA osoba zapisana
-- jako "Nazwisko, Imie", a nie dwie. Stara regula ze starego PHP
-- (przecinek + wielka litera) rozcinala takie zapisy na pol i tworzyla
-- dwie nieistniejace osoby. Stad warunek ponizej: jesli oba czlony sa
-- jednowyrazowe, sklejamy je z powrotem.
CREATE OR REPLACE FUNCTION public.rozbij_autorow(pole text)
 RETURNS text[]
 LANGUAGE plpgsql
 IMMUTABLE PARALLEL SAFE
 SET search_path TO ''
AS $function$
declare
    czesci   text[];
    wynik    text[] := '{}';
    kawalek  text;
    poprzedni text := null;
begin
    if pole is null or btrim(pole) = '' then
        return '{}';
    end if;

    -- Kreska i srednik zawsze rozdzielaja osoby. Przecinek rozwazamy nizej.
    czesci := regexp_split_to_array(btrim(pole), '[|;]');

    foreach kawalek in array czesci loop
        kawalek := btrim(kawalek);
        if kawalek = '' then
            continue;
        end if;

        declare
            podczesci text[];
            p text;
        begin
            podczesci := regexp_split_to_array(kawalek, ',');

            foreach p in array podczesci loop
                p := btrim(p);
                if p = '' then
                    continue;
                end if;

                if poprzedni is null then
                    poprzedni := p;
                -- Oba czlony jednowyrazowe -> to jedna osoba zapisana
                -- "Nazwisko, Imie". Sklejamy.
                elsif position(' ' in poprzedni) = 0 and position(' ' in p) = 0 then
                    poprzedni := poprzedni || ' ' || p;
                else
                    wynik := wynik || poprzedni;
                    poprzedni := p;
                end if;
            end loop;

            if poprzedni is not null then
                wynik := wynik || poprzedni;
                poprzedni := null;
            end if;
        end;
    end loop;

    return wynik;
end $function$;

CREATE OR REPLACE FUNCTION public.zbuduj_autorow(p_od bigint DEFAULT 0, p_limit integer DEFAULT 5000)
 RETURNS TABLE(ksiazek bigint, powiazan bigint, ostatni_id bigint)
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
    zbiorowe text[] := array[
        'praca', 'zbiorowa', 'opracowanie', 'zbiorowe', 'redakcja',
        'zbior', 'zbiorowy', 'autor', 'autorzy', 'rozni'
    ];
begin
    drop table if exists partia_ksiazek;
    create temporary table partia_ksiazek on commit drop as
    select k.id, k.autor_tekst
      from public.ksiazki k
     where k.id > p_od
       and coalesce(k.autor_tekst, '') <> ''
     order by k.id
     limit p_limit;

    create index on partia_ksiazek (id);

    select count(*), coalesce(max(id), p_od) into ksiazek, ostatni_id from partia_ksiazek;

    if ksiazek = 0 then
        powiazan := 0;
        ostatni_id := p_od;
        return next;
        return;
    end if;

    drop table if exists osoby;
    create temporary table osoby on commit drop as
    select p.id as ksiazka_id,
           btrim(nazwa) as nazwa,
           public.slug_autora(btrim(nazwa)) as slug,
           row_number() over (partition by p.id) as kolejnosc
      from partia_ksiazek p,
           unnest(public.rozbij_autorow(p.autor_tekst)) as nazwa
     where btrim(nazwa) <> ''
       and length(btrim(nazwa)) >= 3
       and public.slug_autora(btrim(nazwa)) is not null
       -- "Praca zbiorowa" to nie osoba. Strona z tysiacem niepowiazanych
       -- ze soba ksiazek jest dla Google smieciem, nie trescia.
       and not (public.slowa_autora(btrim(nazwa)) <@ zbiorowe);

    create index on osoby (slug);

    insert into public.autorzy (slug, nazwa, litera)
    select distinct on (o.slug)
           o.slug,
           o.nazwa,
           -- Pierwsza litera OSTATNIEGO czlonu, czyli zwykle nazwiska.
           -- Przy zapisie "Nazwisko Imie" wyjdzie imie; danych zrodlowych
           -- nie da sie tu ujednolicic, a lepsze to niz brak podzialu.
           upper(left(public.bezznakow(
               split_part(o.nazwa, ' ',
                          array_length(string_to_array(o.nazwa, ' '), 1))
           ), 1))
      from osoby o
     order by o.slug, length(o.nazwa) desc
    on conflict (slug) do nothing;

    insert into public.ksiazka_autor (ksiazka_id, autor_id, kolejnosc)
    select o.ksiazka_id, a.id, o.kolejnosc
      from osoby o
      join public.autorzy a on a.slug = o.slug
    on conflict (ksiazka_id, autor_id) do nothing;
    get diagnostics powiazan = row_count;

    return next;
end $function$;

CREATE OR REPLACE FUNCTION public.przelicz_autorow()
 RETURNS bigint
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare n bigint;
begin
    update public.autorzy a
       set ksiazek = z.ile
      from (
        select ka.autor_id, count(*) as ile
          from public.ksiazka_autor ka
          join public.ksiazki k on k.id = ka.ksiazka_id
         where k.indeksowalna
         group by ka.autor_id
      ) z
     where a.id = z.autor_id
       and a.ksiazek is distinct from z.ile;
    get diagnostics n = row_count;
    return n;
end $function$;

CREATE OR REPLACE FUNCTION public.autorzy_litery()
 RETURNS TABLE(litera text, ile bigint)
 LANGUAGE sql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
  select a.litera, count(*)
    from public.autorzy a
   where a.ksiazek > 0 and a.litera is not null and a.litera <> ''
   group by a.litera
   order by a.litera;
$function$;

CREATE OR REPLACE FUNCTION public.ksiazki_autora(p_slug text, p_limit integer DEFAULT 60, p_od integer DEFAULT 0)
 RETURNS TABLE(slug text, tytul text, podtytul text, autor_tekst text, okladka_url text, cena_min numeric, ofert integer, formaty format_ksiazki[])
 LANGUAGE sql
 STABLE SECURITY DEFINER
 SET search_path TO ''
AS $function$
  select k.slug, k.tytul, k.podtytul, k.autor_tekst, k.okladka_url,
         k.cena_min, k.ofert, k.formaty
    from public.ksiazka_autor ka
    join public.autorzy a on a.id = ka.autor_id
    join public.ksiazki k on k.id = ka.ksiazka_id
   where a.slug = p_slug
     and k.indeksowalna
   order by k.ofert desc, k.cena_min asc nulls last, k.id
   limit greatest(1, least(coalesce(p_limit, 60), 200))
  offset greatest(0, coalesce(p_od, 0));
$function$;

grant execute on function public.autorzy_litery() to anon, authenticated;
grant execute on function public.ksiazki_autora(text, integer, integer) to anon, authenticated;
