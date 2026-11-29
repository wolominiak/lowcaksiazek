-- Kuratorska lista gatunkow: scalenia i dzialy nieksiazkowe.
--
-- Po dolozeniu kolejnych feedow gatunkow zrobilo sie 352. Dwa rozne
-- problemy siedzialy w tej liczbie.
--
-- 1. TE SAME POLKI POD ROZNYMI NAZWAMI. "Kryminal, sensacja, thriller"
--    (6 492), "Sensacja i kryminal" (4 220), "Kryminal" (150)
--    i "Sensacja i thriller" (71) to cztery wpisy na jeden gatunek -
--    czytelnik widzi cztery dzialy, kazdy z czescia tytulow.
--
-- 2. DZIALY, KTORE NIE SA KSIAZKAMI. "Lalki" 2 081, "Maskotki" 1 666,
--    "Piorniki" 1 215, "Dlugopisy" 1 007. To nie byl tylko balagan na
--    liscie gatunkow: 30 170 takich pozycji stalo w katalogu JAKO
--    KSIAZKI. Odswiezanie cen pytalo o nie API ("Lalka bobas spiewa
--    i mowi po polsku 45cm"), wchodzily do mapy strony i do wynikow
--    wyszukiwania.
--
-- Obu list nie da sie wyliczyc - ktos musi przeczytac nazwy i podjac
-- decyzje. Stad tabele, a nie heurystyka. Nowy feed z nieznana nazwa
-- zalozy gatunek jak dotad; dopisanie go tutaj jest jedna linijka.
--
-- Granice przy "kolorowankach" celowo zostawiam po stronie ksiazek:
-- "Kolorowanka. Przygoda z Jezusem" ma ISBN i jest ksiazka, mimo ze
-- "Kolorowanka Kraina Lodu CRAYOLA" juz nie.

create table if not exists public.gatunki_nieksiazkowe (
  slug  text primary key,
  powod text not null default ''
);

create table if not exists public.gatunki_scalenia (
  slug_zrodlowy text primary key,
  slug_docelowy text not null
);

insert into public.gatunki_nieksiazkowe (slug, powod) values
  ('artykuly-dla-niemowlat','galanteria'),
  ('bal-przebierancow','galanteria'),('gadzety-i-hobby','galanteria'),
  ('karnety-i-pocztowki','galanteria'),('plecaki-i-torby','galanteria'),
  ('pojemniki-na-sniadanie','galanteria'),
  ('projektory-i-lampki','galanteria'),('skarpetki-dlugie','galanteria'),
  ('swiece','galanteria'),('upominki','galanteria'),
  ('upominki-i-gadzety','galanteria'),('zakladki-do-ksiazek','galanteria'),
  ('karciane','gry'),('karty','gry'),('ksiazkowe','kalendarze'),
  ('scienne','kalendarze'),('akcesoria-pismiennicze','papiernicze'),
  ('akcesoria-szkolne','papiernicze'),
  ('art-szkolne-i-biurowe','papiernicze'),
  ('artykuly-biurowe','papiernicze'),('artykuly-szkolne','papiernicze'),
  ('bloczki-i-kartki-samoprzylepne','papiernicze'),('bloki','papiernicze'),
  ('cienkopisy','papiernicze'),('dlugopisy','papiernicze'),
  ('dziurkacze','papiernicze'),('farby','papiernicze'),
  ('flamastry','papiernicze'),('globusy','papiernicze'),
  ('kalkulatory','papiernicze'),('korektory','papiernicze'),
  ('kreda-i-wegiel','papiernicze'),('kredki','papiernicze'),
  ('markery','papiernicze'),('notatniki','papiernicze'),
  ('notatniki-i-zeszyty','papiernicze'),('nozyczki-i-nozyki','papiernicze'),
  ('olowki','papiernicze'),('piora','papiernicze'),
  ('piorniki','papiernicze'),('przybory-matematyczne','papiernicze'),
  ('przybory-rysunkowe','papiernicze'),('skoroszyty','papiernicze'),
  ('teczki','papiernicze'),('zakreslacze','papiernicze'),
  ('zeszyty-gladkie','papiernicze'),('zeszyty-kratka','papiernicze'),
  ('zeszyty-linia','papiernicze'),('zszywacze','papiernicze'),
  ('akcesoria-do-gier','zabawki'),('bujaki-i-skoczki','zabawki'),
  ('chodziki-i-jezdziki','zabawki'),('ciezarowki-i-autobusy','zabawki'),
  ('edukacyjne-i-kreatywne','zabawki'),('figurki','zabawki'),
  ('interaktywne','zabawki'),('karuzele-i-pozytywki','zabawki'),
  ('lalki','zabawki'),('lalki-barbie','zabawki'),('logiczne','zabawki'),
  ('maskotki','zabawki'),('memo','zabawki'),
  ('modele-do-sklejania','zabawki'),('ozdoby-i-modelarstwo','zabawki'),
  ('pamieciowe-i-logiczne','zabawki'),('pistolety-i-inne-bron','zabawki'),
  ('pluszaki-i-maskotki','zabawki'),('pojazdy','zabawki'),
  ('sortery-i-piramidki','zabawki'),('szmaciane','zabawki'),
  ('zabawa-w-dom','zabawki'),('zdalnie-sterowane','zabawki'),
  ('zrecznosciowe','zabawki')
on conflict (slug) do nothing;

insert into public.gatunki_scalenia (slug_zrodlowy, slug_docelowy) values
  ('biograficzna','biografie'),('pamietniki','biografie'),
  ('pamietniki-i-wspomnienia','biografie'),('wywiady','biografie'),
  ('ekonomia-i-biznes','biznes'),('ekonomia-i-gospodarka','biznes'),
  ('finanse','biznes'),('marketing','biznes'),('zarzadzanie','biznes'),
  ('astrologia','ezoteryka-i-parapsychologia'),
  ('ezoteryka','ezoteryka-i-parapsychologia'),
  ('parapsychologia','ezoteryka-i-parapsychologia'),
  ('religia-i-ezoteryka','ezoteryka-i-parapsychologia'),
  ('fantasy','fantastyka'),('science-fiction','fantastyka'),
  ('geografia-fizyczna','geografia'),
  ('geografia-spoleczno-gospodarcza','geografia'),
  ('historia-afryki','historia'),('historia-ameryki','historia'),
  ('historia-azji','historia'),('historia-europy','historia'),
  ('historia-polski','historia'),('historyczna-i-wojenna','historia'),
  ('militaria','historia'),('starozytnosc','historia'),
  ('modelowanie','hobby-i-rekreacja'),('zwierzeta','hobby-i-rekreacja'),
  ('grafika-komputerowa','informatyka'),('programowanie','informatyka'),
  ('sieci-komputerowe','informatyka'),('manga','komiksy'),
  ('kryminal','kryminal-sensacja-thriller'),
  ('sensacja-i-kryminal','kryminal-sensacja-thriller'),
  ('sensacja-i-thriller','kryminal-sensacja-thriller'),
  ('bajki-i-basnie','ksiazki-dla-dzieci'),
  ('dla-dzieci-i-familijne','ksiazki-dla-dzieci'),
  ('dla-dzieci-ponizej-6-lat','ksiazki-dla-dzieci'),
  ('dla-dzieci-powyzej-6-lat','ksiazki-dla-dzieci'),
  ('dla-najmlodszych','ksiazki-dla-dzieci'),
  ('dla-niemowlaka','ksiazki-dla-dzieci'),
  ('edukacyjne-dla-dzieci','ksiazki-dla-dzieci'),
  ('ksiazeczki-zabaweczki','ksiazki-dla-dzieci'),
  ('literatura-dla-dzieci','ksiazki-dla-dzieci'),
  ('dla-dzieci-i-mlodziezy','ksiazki-dla-mlodziezy'),
  ('literatura-dla-mlodziezy','ksiazki-dla-mlodziezy'),
  ('young-adult','ksiazki-dla-mlodziezy'),('diety','kuchnia-i-diety'),
  ('kulinaria','kuchnia-i-diety'),('potrawy-i-napoje','kuchnia-i-diety'),
  ('albumy','kultura-i-sztuka'),('architektura','kultura-i-sztuka'),
  ('kultura','kultura-i-sztuka'),('sztuka','kultura-i-sztuka'),
  ('encyklopedie','lektury-i-pomoce-szkolne'),
  ('jezyk-polski','lektury-i-pomoce-szkolne'),
  ('lektury-szkolne','lektury-i-pomoce-szkolne'),
  ('plansze-i-tablice-edukacyjne','lektury-i-pomoce-szkolne'),
  ('pomoce-naukowe','lektury-i-pomoce-szkolne'),
  ('literatura-faktu','literatura-faktu-reportaz'),
  ('publicystyka-i-esej','literatura-faktu-reportaz'),
  ('publicystyka-polska','literatura-faktu-reportaz'),
  ('publicystyka-zagraniczna','literatura-faktu-reportaz'),
  ('reportaz-polski','literatura-faktu-reportaz'),
  ('reportaze','literatura-faktu-reportaz'),
  ('spoleczno-obyczajowa','literatura-obyczajowa'),
  ('beletrystyka','literatura-piekna'),
  ('literatura-zagraniczna','literatura-piekna'),
  ('powiesc-polska','literatura-piekna'),
  ('powiesc-zagraniczna','literatura-piekna'),
  ('jezyk-angielski','nauka-jezykow'),('jezyk-francuski','nauka-jezykow'),
  ('jezyk-hiszpanski','nauka-jezykow'),('jezyk-wloski','nauka-jezykow'),
  ('jezyki-obce','nauka-jezykow'),('nauka-jezykow-obcych','nauka-jezykow'),
  ('slowniki','nauka-jezykow'),('antropologia','nauki-humanistyczne'),
  ('etnografia','nauki-humanistyczne'),('filozofia','nauki-humanistyczne'),
  ('jezykoznawstwo','nauki-humanistyczne'),
  ('literaturoznawstwo','nauki-humanistyczne'),
  ('socjologia','nauki-humanistyczne'),
  ('anatomia-czlowieka','nauki-scisle-medycyna'),
  ('biologia','nauki-scisle-medycyna'),('botanika','nauki-scisle-medycyna'),
  ('chemia','nauki-scisle-medycyna'),
  ('farmakologia','nauki-scisle-medycyna'),
  ('fizyka-i-astronomia','nauki-scisle-medycyna'),
  ('ginekologia-i-poloznictwo','nauki-scisle-medycyna'),
  ('jednostki-chorobowe','nauki-scisle-medycyna'),
  ('matematyka','nauki-scisle-medycyna'),
  ('medycyna','nauki-scisle-medycyna'),
  ('nauki-przyrodnicze','nauki-scisle-medycyna'),
  ('nauki-scisle','nauki-scisle-medycyna'),
  ('neurologia','nauki-scisle-medycyna'),
  ('onkologia','nauki-scisle-medycyna'),
  ('pediatria','nauki-scisle-medycyna'),
  ('weterynaria','nauki-scisle-medycyna'),
  ('pedagogika','podreczniki-akademickie'),
  ('pedagogika-specjalna','podreczniki-akademickie'),
  ('podreczniki','podreczniki-szkolne'),
  ('przedszkole','podreczniki-szkolne'),
  ('repetytoria','podreczniki-szkolne'),
  ('szkola-podstawowa','podreczniki-szkolne'),
  ('szkola-srednia','podreczniki-szkolne'),('atlasy','podroze-i-turystyka'),
  ('mapy','podroze-i-turystyka'),('podroze','podroze-i-turystyka'),
  ('przewodniki-i-podroze','podroze-i-turystyka'),
  ('przewodniki-turystyczne','podroze-i-turystyka'),
  ('turystyka','podroze-i-turystyka'),
  ('turystyka-i-hotelarstwo','podroze-i-turystyka'),
  ('dramat-polski','poezja-i-dramat'),
  ('dramat-zagraniczny','poezja-i-dramat'),
  ('poezja-polska','poezja-i-dramat'),
  ('poezja-zagraniczna','poezja-i-dramat'),('polityczna','polityka'),
  ('motywacja-samorealizacja','poradniki'),
  ('rodzina-malzenstwo','poradniki'),('prawo-i-administracja','prawo'),
  ('psychiatria','psychologia'),('psychologiczna','psychologia'),
  ('chrzescijanstwo','religia'),('religijna','religia'),
  ('religioznawstwo','religia'),('teologia','religia'),
  ('zywoty-swietych','religia'),('budownictwo','technika'),
  ('motoryzacja','technika'),('rolnictwo-i-hodowla','technika'),
  ('uroda','uroda-i-zdrowie')
on conflict (slug_zrodlowy) do nothing;
