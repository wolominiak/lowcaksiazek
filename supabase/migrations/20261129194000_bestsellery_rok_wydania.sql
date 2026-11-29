-- W grupie oznaczonej przez ksiegarnie decyduje ROK WYDANIA.
--
-- Prosba brzmiala "odsiac stare ksiazki i zostawic 2026". Dane mowia,
-- ze twardy filtr nie zrobilby tego, czego oczekujemy, z dwoch powodow:
--
-- 1. ksiazki.rok to rok TEGO wydania, nie pierwszego. Hamlet ma 2023,
--    "Opowiesc wigilijna" 2024, "Odprawa poslow greckich" 2024 - bo to
--    swieze wznowienia lektur. Filtr "tylko 2026" przepuscilby
--    wznowienie Hamleta z 2026 i klasyka nadal stalaby na czele.
-- 2. Odcielibysmy 2 121 z 3 388 oznaczonych tytulow, w tym ksiazki
--    z 2025 roku, ktore pod koniec listopada wciaz sie sprzedaja.
--
-- Prawdziwa przyczyna byla inna: w grupie oznaczonej sortowalem po
-- liczbie ofert, a najwiecej wydan maja wlasnie lektury z domeny
-- publicznej, bo wydac je moze kazdy. Czyli ten sam blad, od ktorego
-- zaczelismy, tylko zawezony do 3 388 pozycji.
--
-- Teraz pierwszy jest rok wydania, a liczba ofert rozstrzyga dopiero
-- w obrebie rocznika. Pierwsza strona listy to w praktyce rok biezacy
-- (1 267 tytulow), a starsze nie znikaja - schodza nizej.
--
-- Pozycje z rokiem PRZYSZLYM wypadaja: ksiazka, ktorej jeszcze nie ma,
-- nie moze byc bestsellerem. Bylo ich trzy, wszystkie z 2-4 ofertami,
-- i staly na samej gorze listy.
--
-- Rok NIE wyprzedza wlasnych przejsc czytelnikow - stoi za nimi
-- w kolejnosci sortowania. Jesli ludzie klikaja ksiazke z 2019 roku,
-- to ona jest popularna, niezaleznie od daty wydania.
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
           k.okladka_url, k.cena_min, k.ofert, k.formaty, k.rok,
           coalesce(w.klikniec, 0) as klikniec,
           coalesce(w.klikniec, 0) >= 20 as wlasny_sygnal
      from public.ksiazki k
      left join wlasne w on w.id = k.id
     where k.indeksowalna and not k.towar and k.ofert > 0
       and coalesce(k.rok, 0) <= extract(year from now())
       and (coalesce(w.klikniec, 0) >= 20 or k.bestseller_sklepu)
  )
  select id, slug, tytul, podtytul, autor_tekst,
         okladka_url, cena_min, ofert, formaty, klikniec
    from kandydaci
   order by wlasny_sygnal desc,
            case when wlasny_sygnal then klikniec else 0 end desc,
            rok desc nulls last,
            ofert desc,
            cena_min asc nulls last
   limit ile_pozycji;
$$;

revoke execute on function public.bestsellery(integer, integer) from public;
grant execute on function public.bestsellery(integer, integer) to anon, authenticated, service_role;
