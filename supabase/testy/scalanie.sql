-- ======================================================================
-- TEST SCALANIA IMPORTU
--
-- Odwzorowuje realne przypadki z feedow. Uruchom po kazdej zmianie
-- w funkcjach scal_*. UWAGA: czysci katalog, wiec tylko na bazie
-- testowej albo przed pierwszym prawdziwym importem.
--
-- Wszystkie wiersze wyniku musza miec ocene OK.
-- ======================================================================

delete from public.ceny_dzien;
delete from public.oferty;
delete from public.ksiazki;
delete from public.sklepy;
delete from public.import_oferty;

insert into public.import_oferty (zrodlo, sklep, isbn, zewn_id, format, cena, cena_katalogowa, url, tytul, autor, okladka, sposob)
values
  -- Ta sama ksiazka z trzech ksiegarni po ISBN -> jedna pozycja, trzy oferty
  ('taniaksiazka','TaniaKsiazka.pl','9788324150465','', 'papier',  39.14, 49.90,'https://tk/1','Chiny','Edward Rutherfurd','https://ok/1','isbn'),
  ('gandalf',     'Gandalf.com.pl', '9788324150465','', 'papier',  41.90, null, 'https://gd/1','Chiny','Edward Rutherfurd','', 'isbn'),
  ('woblink-ebook','Woblink.com',   '9788324150465','', 'ebook',   29.99, null, 'https://wo/1','Chiny','Edward Rutherfurd','', 'isbn'),

  -- Oferta gieldowa TANSZA niz nowa - nie moze zostac "najtaniej"
  ('dadada','dadada.pl','9788324150465','','uzywana', 12.00, null,'https://dd/1','Chiny','Edward Rutherfurd','','isbn'),

  -- Audioteka bez numeru, ale tytul i autor sie zgadzaja -> DOLACZA do tej samej pozycji
  ('audioteka','audioteka.com','','chiny-audioteka','audiobook', 22.90, null,'https://at/1','Chiny','Edward Rutherfurd','','tytul_autor'),

  -- DWIE ROZNE ksiazki o tym samym tytule -> MUSZA powstac dwie pozycje
  ('woblink-ksiazka','Woblink.com','9788311111111','','papier', 34.50, null,'https://wo/2','Cierń','Przemysław Żarski','','isbn'),
  ('woblink-ksiazka','Woblink.com','9788322222222','','papier', 39.00, null,'https://wo/3','Cierń','T. Kingfisher','','isbn');

-- 40 roznych tytulow po tej samej cenie -> rozpoznanie ceny abonamentu
insert into public.import_oferty (zrodlo, sklep, isbn, zewn_id, format, cena, url, tytul, autor, sposob)
select 'audioteka','audioteka.com','','ab-'||g,'audiobook', 22.90,
       'https://at/'||g, 'Audiobook numer '||g, 'Autor Testowy '||g, 'tytul_autor'
  from generate_series(1,40) g;

select * from public.scal_import();

with w as (
  select 'Chiny: jedna pozycja z pieciu ksiegarni' as test,
    (select count(*) from public.ksiazki where tytul = 'Chiny')::text as wynik, '1' as oczekiwane
  union all select 'Chiny: liczba ofert',
    (select ofert::text from public.ksiazki where tytul = 'Chiny'), '5'
  union all select 'Chiny: NAJTANIEJ pomija gielde 12 zl i abonament 22,90',
    (select cena_min::text from public.ksiazki where tytul = 'Chiny'), '29.99'
  union all select 'Chiny: slug zgodny z indeksem Google',
    (select slug from public.ksiazki where tytul = 'Chiny'), 'chiny-edward-rutherfurd'
  union all select 'Chiny: formaty',
    (select array_to_string(array(select unnest(formaty)::text order by 1), ',')
       from public.ksiazki where tytul='Chiny'), 'audiobook,ebook,papier,uzywana'
  union all select 'Ciern: DWIE osobne pozycje, nie jedna',
    (select count(*)::text from public.ksiazki where tytul = 'Cierń'), '2'
  union all select 'Ciern Zarskiego: wlasny adres',
    (select slug from public.ksiazki where tytul='Cierń' and autor_tekst like '%Żarski%'),
    'ciern-przemyslaw-zarski'
  union all select 'Ciern Kingfishera: wlasny adres',
    (select slug from public.ksiazki where tytul='Cierń' and autor_tekst like '%Kingfisher%'),
    'ciern-t-kingfisher'
  union all select 'Audioteka oznaczona jako sklep abonamentowy',
    (select abonament::text from public.sklepy where nazwa='audioteka.com'), 'true'
  union all select 'Historia cen Chin: bez oferty abonamentowej',
    (select count(*)::text from public.ceny_dzien where ksiazka_id =
       (select id from public.ksiazki where tytul='Chiny')), '3'
  union all select 'Pozycje z ofertami sa indeksowalne',
    (select count(*)::text from public.ksiazki where indeksowalna), '43'
)
select test, wynik, oczekiwane,
       case when wynik is not distinct from oczekiwane then 'OK' else '>>> BLAD' end as ocena
  from w;
