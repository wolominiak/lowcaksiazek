-- Zakladka bestsellerow stoi na dwoch sygnalach sprzedazy.
--
-- 1. Oznaczenie bestsellera z feedu ksiegarni (ksiazki.bestseller_sklepu,
--    wypelniane przez scal_partia z import_oferty.bestseller).
--    Po imporcie TaniejKsiazki: 3 581 pozycji, z czego 3 386 nadaje
--    sie na liste.
-- 2. Wlasne przejscia czytelnikow do sklepu (tabela klikniecia).
--
-- PROG 20 PRZEJSC. Pierwsza wersja brzmiala "przejscia zawsze przed
-- oznaczeniem ksiegarni" i przy malym ruchu dawala bzdure: na zakladce
-- stanelo 15 pozycji z 2-9 przejsciami, czyli wylacznie klikniecia
-- z naszego wlasnego debugowania linkow. Na drugim miejscu "Dziennik
-- z wiezienia" z JEDNA oferta za 58,96 zl. Za nimi czekalo 3 386
-- tytulow wskazanych przez ksiegarnie.
--
-- Dziewiec przejsc nie jest sygnalem sprzedazy, to szum. Oznaczenie
-- ksiegarni pochodzi ze sklepu z prawdziwym obrotem, wiec przy malym
-- ruchu jest po prostu lepsza informacja.
--
-- Ponizej progu przejscia nie licza sie W OGOLE - prog ma znaczyc
-- "ponizej tej liczby nie wiem nic", a nie "wiem mniej". Druga wersja
-- dzielila liste na grupy, ale w obrebie grupy nadal sortowala po
-- przejsciach, i te same siedem klikniec wracalo na gore.
--
-- Porzadek w grupie oznaczonej przez ksiegarnie: liczba ofert malejaco.
-- To NIE jest ten sam blad co kiedys - wtedy liczba ofert decydowala
-- w calym katalogu i wyciagala klasyki z domeny publicznej, bo wydac
-- je moze kazdy. Teraz porzadkuje tylko pozycje, ktore sklep juz
-- wskazal, i znaczy "najszerzej dostepny z tych, ktore schodza".
--
-- SYGNATURA ZOSTAJE DWUARGUMENTOWA CELOWO. CREATE OR REPLACE z inna
-- liczba argumentow zaklada DRUGA funkcje, a wtedy PostgREST nie umie
-- wybrac i zwraca blad. W tym projekcie wywrocilo to juz ksiazki_formatu
-- (puste listy na /format/*) i dopisz_oferty_api. Prog jest wiec stala
-- w ciele funkcji, nie parametrem.
create or replace function public.bestsellery(
  ile_dni integer default 30, ile_pozycji integer default 60
)
returns table(id bigint, slug text, tytul text, podtytul text, autor_tekst text,
              okladka_url text, cena_min numeric, ofert integer,
              formaty format_ksiazki[], klikniec bigint)
language sql stable security definer set search_path = ''
as $$
  with wlasne as (
    select k.id, sum(kl.ile)::bigint as klikniec
      from public.klikniecia kl
      join public.ksiazki k on k.id = kl.ksiazka_id
     where kl.dzien >= current_date - ile_dni
       and k.indeksowalna and not k.towar and k.ofert > 0
     group by k.id
  ),
  kandydaci as (
    select k.id, k.slug, k.tytul, k.podtytul, k.autor_tekst,
           k.okladka_url, k.cena_min, k.ofert, k.formaty,
           coalesce(w.klikniec, 0) as klikniec,
           coalesce(w.klikniec, 0) >= 20 as wlasny_sygnal
      from public.ksiazki k
      left join wlasne w on w.id = k.id
     where k.indeksowalna and not k.towar and k.ofert > 0
       and (coalesce(w.klikniec, 0) >= 20 or k.bestseller_sklepu)
  )
  select id, slug, tytul, podtytul, autor_tekst,
         okladka_url, cena_min, ofert, formaty, klikniec
    from kandydaci
   order by wlasny_sygnal desc,
            case when wlasny_sygnal then klikniec else 0 end desc,
            ofert desc,
            cena_min asc nulls last
   limit ile_pozycji;
$$;

revoke execute on function public.bestsellery(integer, integer) from public;
grant execute on function public.bestsellery(integer, integer) to anon, authenticated, service_role;
