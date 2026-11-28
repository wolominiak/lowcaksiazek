-- ======================================================================
-- TESTY REGUL DOPASOWANIA
--
-- Kazdy przypadek to prawdziwy blad z zywej strony, nie wymyslony
-- przyklad. Uruchom po kazdej zmianie w funkcjach autor_pasuje
-- albo mozna_scalic.
--
-- Wszystkie wiersze musza miec ocene OK.
-- ======================================================================

with testy(nr, opis, wynik, oczekiwane) as (values
  (1, 'Riley kontra Bowles - 26 obcych ofert',
      public.autor_pasuje('Lucinda Riley', 'Jeff Bowles'), false),
  (2, 'literowka rilley, imie sie zgadza',
      public.autor_pasuje('Lucinda Rilley', 'Lucinda Riley'), true),
  (3, 'Hegmit kontra Praca Zbiorowa',
      public.autor_pasuje('Hegmit', 'Praca Zbiorowa'), false),
  (4, 'obie strony nieokreslone',
      public.autor_pasuje('Praca zbiorowa', 'Opracowanie zbiorowe'), true),
  (5, 'Zarski kontra Kingfisher',
      public.autor_pasuje('Przemyslaw Zarski', 'T. Kingfisher'), false),
  (6, 'ta sama osoba, inna kolejnosc i przecinek',
      public.autor_pasuje('Kuciel-Frydryszak, Joanna', 'Joanna Kuciel Frydryszak'), true),
  (7, 'polskie znaki po obu stronach',
      public.autor_pasuje('Przemysław Żarski', 'Żarski, Przemysław'), true),
  (8, 'brak autora u nas - nie blokujemy',
      public.autor_pasuje('', 'Ktokolwiek Inny'), true),
  (9, 'same inicjaly, nic do porownania',
      public.autor_pasuje('J. K.', 'A. B.'), true),
  (10, 'SCALANIE: Ciern Zarskiego z Ciern Kingfishera',
      public.mozna_scalic('Cierń', 'Przemysław Żarski', 'Cierń', 'T. Kingfisher'), false),
  (11, 'SCALANIE: ten sam Ciern, autor zapisany odwrotnie',
      public.mozna_scalic('Cierń', 'Przemysław Żarski', 'cierń', 'Żarski Przemysław'), true),
  (12, 'SCALANIE: zgodny tytul, brak autora z jednej strony',
      public.mozna_scalic('Chłopki', 'Joanna Kuciel-Frydryszak', 'Chłopki', ''), false)
)
select nr, opis, wynik, oczekiwane,
       case when wynik = oczekiwane then 'OK' else '>>> BLAD <<<' end as ocena
  from testy
 order by nr;
