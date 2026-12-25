/**
 * FEEDY PRODUKTOWE KSIEGARN
 *
 * Przeniesione ze starej wersji (lk_feedy_sklepow i okolice). Kazdy
 * sklep buduje swoj XML inaczej. Zamiast rozbudowywac parser o kolejne
 * galezie warunkowe - co przy kilkunastu sklepach zamienia go
 * w platanine wyjatkow - opisujemy tutaj, GDZIE w danym pliku lezy
 * kazda potrzebna informacja.
 *
 * Dodanie sklepu = jeden wpis w REJESTR. Bez dotykania parsera.
 *
 * Warianty potwierdzone na prawdziwych rekordach (stan na 30.07.2026):
 *   Woblink ads4books   <a name="Autor"> luzem w <o>, kontener <attr>
 *   Woblink generic_*   <authors>, kontener <attr>
 *   TaniaKsiazka        kontener <attrs>, EAN + ISBN, Oprawa, Bestseller
 *   Swiat Ksiazki       kontener <attrs>, BRAK autora, cena 33.500000
 *   Audioteka           ISBN jako ATRYBUT <o>, pola Lektor i Dlugosc
 *   Publio              rekord <product>, wszystko w osobnych znacznikach
 */

export type Format = 'papier' | 'ebook' | 'audiobook' | 'uzywana';

export type Feed = {
  /** Adres pliku XML. */
  url: string;
  /** Nazwa sklepu pokazywana uzytkownikowi. */
  sklep: string;
  /** Format albo 'auto' - rozpoznanie z danych rekordu. */
  format: Format | 'auto';
  /** Nazwa znacznika pojedynczej oferty. Domyslnie "o". */
  rekord?: string;
  /**
   * Gdzie szukac: 'pole:NAZWA' | 'atrybut:NAZWA' | 'znacznik:NAZWA'
   * | 'tag:NAZWA' | 'brak'.
   *
   * Moze byc LISTA - wtedy sprawdzamy po kolei i bierzemy pierwsza
   * niepusta wartosc. Feedy bywaja niejednorodne same w sobie:
   * Woblink w jednym pliku miesza <authors> z <a name="Autor">,
   * a feedy ze statiki.pl czesc rekordow opisuja EAN-em zamiast
   * ISBN-em. Bez listy tracilismy od 30 do 68 procent rekordow.
   */
  isbn: string | string[];
  autor: string | string[];
  cena?: string;
  tytul?: string;
  urlProduktu?: string;
  okladka?: string;
  formatZnacznik?: string;
  /**
   * Feed WZBOGACAJACY: dopina oferty do pozycji, ktore juz sa
   * w katalogu, i nie zaklada nowych.
   *
   * Dla feedow bez autora to jedyne bezpieczne ustawienie. Probny
   * import Empika dal 1 017 840 ofert dopasowanych po numerze EAN
   * i ani jednej po tytule, bo autora tam nie ma. Przy 211 tysiacach
   * numerow w katalogu reszta zalozylaby setki tysiecy pozycji bez
   * autora - bez odnosnika do niego, bez strony autora i bez
   * mozliwosci scalenia z innym wydaniem. To nie jest wieksza baza,
   * tylko rozcienczony katalog; punkt 11 dokumentacji opisuje, jak
   * to konczylo sie w starej wersji.
   *
   * Katalog buduja feedy Z AUTOREM: Publio, TaniaKsiazka, Gandalf.
   */
  tylkoOferty?: boolean;
  /**
   * Gdzie szukac oznaczenia bestsellera, np. 'pole:Bestseller'.
   *
   * To jest prawdziwy sygnal sprzedazy - sklep wie, co mu schodzi -
   * i jedyny, jaki mamy od reki. Wlasny licznik przejsc jest
   * mocniejszy, bo opisuje naszych czytelnikow, ale potrzebuje
   * tygodni ruchu.
   *
   * UWAGA NA NAZEWNICTWO. Wpis z kontenera <attrs><a name="X"> to
   * 'pole:X', a nie 'atrybut:X'. 'atrybut:' oznacza atrybut XML samego
   * rekordu, jak ISBN w Audiotece. Pomylilem to raz i caly import
   * TaniejKsiazki dal zero oznaczen, nie zglaszajac zadnego bledu -
   * bo brak oznaczenia jest poprawnym stanem. Stad test w feed-test.
   */
  bestseller?: string | string[];
  /**
   * Gdzie lezy rok wydania, np. 'pole:Rok_wydania'.
   *
   * Kolumna ksiazki.rok istniala od poczatku i przez caly czas byla
   * pusta w CALYM katalogu - zaden feed nie byl do niej podpiety.
   * TaniaKsiazka podaje Rok_wydania przy 100% rekordow.
   */
  rok?: string | string[];
  /** Gdzie lezy wydawca, np. 'pole:Wydawnictwo'. */
  wydawnictwo?: string | string[];
  /**
   * Przepuszczaj tylko rekordy z numerem ksiazkowym (ISBN).
   *
   * Dla sklepow, ktore trzymaja zabawki i ksiazki pod tymi samymi
   * kategoriami. dadada ma plaskie dzialy - "Beletrystyka",
   * "Zabawki", "Puzzle" - ale pcha tez pchacze i przytulanki do
   * "Dla dzieci", czego po kategorii nie da sie odroznic. Numer da
   * sie: 2 058 takich pozycji mialo EAN zamiast ISBN-u.
   *
   * Koszt: tracimy oferty dadada przy ksiazkach, ktore same maja
   * w tym feedzie zly numer. Bylo ich 339 i WSZYSTKIE sa w katalogu
   * z innych ksiegarn, wiec tracimy jedna oferte, nie pozycje.
   */
  wymagajNumeruKsiazki?: boolean;
};

export const REJESTR: Record<string, Feed> = {
  /*
   * Feedy z panelu BUY.BOX. Wszystkie maja ten sam uklad:
   * <offers><o id url price avail><cat><name><imgs><desc><attrs>.
   *
   * EAN PRZED ISBN - swiadomie. W feedzie Empika pole ISBN niesie
   * stary numer dziesieciocyfrowy ("83-7384-234-9"), a przy plytach
   * zupelny smiec ("73050-2"); prawdziwy numer wydania siedzi w EAN
   * i ma pokrycie 100 procent wobec 88 procent dla ISBN.
   *
   * Autora te feedy nie podaja wcale - dlatego 'brak'. Laczenie
   * idzie po numerze, co i tak jest pewniejsze niz po tytule.
   */
  empik: {
    tylkoOferty: true,
    url: 'https://get.feedink.com/e6ed5dacbfe60a3ea12e24759d7d5647',
    sklep: 'Empik',
    format: 'auto',
    isbn: ['atrybut:EAN', 'pole:EAN', 'atrybut:ISBN', 'pole:ISBN'],
    autor: 'brak',
  },
  'swiatksiazki-bb-ksiazka': {
    tylkoOferty: true,
    url: 'https://www.swiatksiazki.pl/media/sample/a732b918/bb/bb-ksiazka.xml',
    sklep: 'swiatksiazki.pl',
    format: 'papier',
    isbn: ['atrybut:EAN', 'pole:EAN', 'atrybut:ISBN', 'pole:ISBN'],
    autor: 'brak',
  },
  'swiatksiazki-bb-ebook': {
    tylkoOferty: true,
    url: 'https://www.swiatksiazki.pl/media/sample/a732b918/bb/bb-ebook.xml',
    sklep: 'swiatksiazki.pl',
    format: 'ebook',
    isbn: ['atrybut:EAN', 'pole:EAN', 'atrybut:ISBN', 'pole:ISBN'],
    autor: 'brak',
  },

  'woblink-ebook': {
    url: 'https://woblink.com/ads4books.xml',
    sklep: 'Woblink.com',
    format: 'ebook',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  'woblink-audiobook': {
    url: 'https://woblink.com/generic_audiobook.xml',
    sklep: 'Woblink.com',
    format: 'audiobook',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: ['tag:authors', 'pole:Autor', 'znacznik:authors'],
  },
  'woblink-ksiazka': {
    url: 'https://woblink.com/generic_book.xml',
    sklep: 'Woblink.com',
    format: 'papier',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: ['tag:authors', 'pole:Autor', 'znacznik:authors'],
  },
  taniaksiazka: {
    url: 'https://cf-tk.statiki.pl/images/integracje/ads4books.xml',
    sklep: 'TaniaKsiazka.pl',
    format: 'auto',
    bestseller: ['pole:Bestseller', 'atrybut:Bestseller'],
    rok: 'pole:Rok_wydania',
    wydawnictwo: 'pole:Wydawnictwo',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  /*
   * Swiat Ksiazki stal tu kiedys pod czterema kluczami: te same dwa
   * adresy jako 'swiatksiazki-ksiazka'/'-ebook' i jako
   * 'swiatksiazki-bb-ksiazka'/'-bb-ebook'. Zostaly wersje -bb-, bo
   * maja tylkoOferty: true.
   *
   * Te drugie byly nie tylko zbedne, ale grozne: bez tylkoOferty
   * zakladalyby NOWE pozycje katalogu z pustym autorem, bo ten feed
   * autora nie podaje ("Producent" to wydawnictwo). Scalanie zostaje
   * wtedy z samym tytulem - czyli dokladnie blad, przez ktory "Ciern"
   * Zarskiego dolaczyl sie do "Ciern" Kingfishera.
   */
  dadada: {
    url: 'https://dadada.pl/BuyBox/products-vpbtzF9S.xml',
    sklep: 'dadada.pl',
    format: 'auto',
    wymagajNumeruKsiazki: true,
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  'ebookpoint-ebook': {
    url: 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_ebook_ebookpoint.xml',
    sklep: 'Ebookpoint.pl',
    format: 'ebook',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  'ebookpoint-audiobook': {
    url: 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_mp3_ebookpoint.xml',
    sklep: 'Ebookpoint.pl',
    format: 'audiobook',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  'ebookpoint-ksiazka': {
    url: 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_druk_ebookpoint.xml',
    sklep: 'Ebookpoint.pl',
    format: 'papier',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  // Mimo nazwy "ceneo" struktura jest taka sama jak w feedach BUY.BOX.
  'virtualo-ebook': {
    url: 'https://virtualo.pl/data/ceneo_ebooks.xml',
    sklep: 'Virtualo',
    format: 'ebook',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  'virtualo-audiobook': {
    url: 'https://virtualo.pl/data/ceneo_audio.xml',
    sklep: 'Virtualo',
    format: 'audiobook',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  // Ten sam dostawca co TaniaKsiazka (statiki.pl) i ten sam format.
  // Dwa firmowe adresy gandalf.com.pl nie odpowiadaly, ten dziala.
  gandalf: {
    url: 'https://cf-gd.statiki.pl/images/integracje/ads4books.xml',
    sklep: 'Gandalf.com.pl',
    format: 'auto',
    isbn: ['pole:ISBN', 'pole:EAN', 'atrybut:ISBN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
  // Publio - INNY STANDARD. Rekord to <product>, a wszystkie wartosci
  // sa osobnymi znacznikami zamiast atrybutow i pol <a name="...">.
  publio: {
    url: 'https://publio.pl/files/xml/comparator.xml',
    sklep: 'Publio.pl',
    format: 'auto',
    rekord: 'product',
    isbn: ['znacznik:isbns', 'znacznik:ean'],
    autor: 'znacznik:authors',
    cena: 'znacznik:price',
    tytul: 'znacznik:title',
    urlProduktu: 'znacznik:productUrl',
    okladka: 'znacznik:imageUrl',
    formatZnacznik: 'znacznik:formats',
  },
  audioteka: {
    url: 'https://static.audioteka.com/pl/integration/Catalog_buybox.xml',
    sklep: 'audioteka.com',
    format: 'audiobook',
    // UWAGA: Audioteka trzyma ISBN jako atrybut <o>, nie jako pole.
    // Bez tego wpisu caly sklep bylby po cichu pomijany.
    isbn: ['atrybut:ISBN', 'pole:ISBN', 'pole:EAN', 'atrybut:EAN'],
    autor: 'pole:Autor',
  },
};

/* ==================================================================
 * DRZEWO REKORDU
 * ================================================================== */

export type Wezel = {
  nazwa: string;
  atrybuty: Record<string, string>;
  tekst: string;
  dzieci: Wezel[];
};

export function dziecko(w: Wezel, nazwa: string): Wezel | undefined {
  return w.dzieci.find((d) => d.nazwa === nazwa);
}

/**
 * Odczyt pol <a name="..."> niezaleznie od ukladu feedu.
 *
 * TaniaKsiazka:  <attrs><a name="ISBN">..</a></attrs>
 * Woblink:       <attr><a name="ISBN">..</a></attr> + <a name="Autor"> luzem
 *
 * Bez obu wariantow Woblink przechodzilby przez import bez autora
 * i bez ISBN-u, czyli w praktyce bylby cicho pomijany.
 */
export function zbierzPola(o: Wezel): Record<string, string> {
  const pola: Record<string, string> = {};

  for (const nazwaKontenera of ['attrs', 'attr']) {
    const kontener = dziecko(o, nazwaKontenera);
    if (!kontener) continue;
    for (const a of kontener.dzieci) {
      if (a.nazwa !== 'a') continue;
      const nazwa = (a.atrybuty.name ?? '').trim();
      if (nazwa) pola[nazwa] = a.tekst.trim();
    }
  }

  // Pola lezace bezposrednio w <o> - tak ads4books podaje autora.
  for (const a of o.dzieci) {
    if (a.nazwa !== 'a') continue;
    const nazwa = (a.atrybuty.name ?? '').trim();
    if (nazwa && pola[nazwa] === undefined) pola[nazwa] = a.tekst.trim();
  }

  /*
   * Osobny znacznik <authors> - tak robi Woblink w generic_book
   * i generic_audiobook, choc w ads4books ten sam sklep uzywa
   * <a name="Autor">. Bez tej galezi dwa z trzech feedow Woblinka
   * zapisywalyby ksiazki bez autora, po cichu i bez bledu.
   */
  if (!pola['Autor']) {
    const autorzy = dziecko(o, 'authors');
    if (autorzy) {
      const lista = autorzy.dzieci.map((d) => d.tekst.trim()).filter(Boolean);
      const plaski = autorzy.tekst.trim();
      if (lista.length) pola['Autor'] = lista.join('|');
      else if (plaski) pola['Autor'] = plaski;
    }
  }

  return pola;
}

/** Wyciaga wartosc wedlug opisu: 'pole:X' | 'atrybut:X' | 'znacznik:X' | 'tag:X' | 'brak' */
export function wezWedlug(
  o: Wezel,
  pola: Record<string, string>,
  gdzie?: string | string[]
): string {
  // Lista miejsc: pierwsza niepusta wygrywa.
  if (Array.isArray(gdzie)) {
    for (const jedno of gdzie) {
      const wartosc = wezWedlug(o, pola, jedno);
      if (wartosc) return wartosc;
    }
    return '';
  }

  if (!gdzie || gdzie === 'brak') return '';

  const rozdzial = gdzie.indexOf(':');
  const typ = rozdzial === -1 ? gdzie : gdzie.slice(0, rozdzial);
  const nazwa = rozdzial === -1 ? '' : gdzie.slice(rozdzial + 1);

  if (typ === 'pole') return (pola[nazwa] ?? '').trim();
  if (typ === 'atrybut') return (o.atrybuty[nazwa] ?? '').trim();

  /*
   * 'znacznik:X' - wartosc jako bezposredni element potomny.
   * Tak zbudowane jest Publio: <price>7.10</price>.
   * Rozni sie od 'tag' tym, ze bierze wartosc samego elementu,
   * a nie liste jego dzieci.
   */
  if (typ === 'znacznik') {
    const d = dziecko(o, nazwa);
    return d ? d.tekst.trim() : '';
  }

  if (typ === 'tag') {
    const d = dziecko(o, nazwa);
    if (!d) return '';
    const lista = d.dzieci.map((x) => x.tekst.trim()).filter(Boolean);
    if (lista.length) return lista.join('|');
    const plaski = d.tekst.trim();
    return plaski ? plaski : '';
  }

  return '';
}

/**
 * Rozpoznanie formatu z tego, co feed faktycznie podaje.
 * Kolejnosc ma znaczenie: audiobook sprawdzamy PRZED ebookiem, bo
 * "Format: MP3" bywa obok kategorii zawierajacej slowo ebook.
 */
export function rozpoznajFormat(url: string, kategoria: string, pola: Record<string, string>): Format {
  const podany = (pola['Format'] ?? '').toLowerCase();
  if (!/audiobook|mp3/.test(podany)) {
    /*
     * Osobny dzial mowi wprost, nazwa zbiorcza nie. Empik trzyma ebooki
     * w "Audiobooki i Ebooki > Ebooki > ...", a w adresie ma
     * "ebooki-i-mp3-p". Do 25.12.2026 slowa "audiobook" i "mp3" z tych
     * nazw robily audiobooki ze wszystkich ebookow Empiku (75 tys. ofert).
     */
    for (const dzial of kategoria.toLowerCase().split(/\s*[>\/|]\s*/).map((x) => x.trim())) {
      if (/^e-?booki?$/.test(dzial)) return 'ebook';
      if (/^audiobooki?$/.test(dzial)) return 'audiobook';
    }
    if (/-ebook-(?:epub|mobi|pdf)\b/i.test(url)) return 'ebook';
  }

  const wszystko = `${url} ${kategoria} ${podany}`.toLowerCase();

  if (wszystko.includes('audiobook') || wszystko.includes('mp3')) return 'audiobook';
  if (wszystko.includes('ebook') || wszystko.includes('epub') || wszystko.includes('mobi')) {
    return 'ebook';
  }
  return 'papier';
}

/**
 * Czyszczenie tytulu z dopiskow marketingowych.
 *
 * WASKO I CELOWO. Podglad na 530 tys. ofert pokazal, ze pionowa kreska
 * w 99% przypadkow jest czescia prawdziwego tytulu:
 *   "20 poemes | 20 wierszy"
 *   "Kazusy | Diagramy | Testy"
 * Wycinanie wszystkiego po kresce okaleczyloby setki poprawnych tytulow.
 * Zasmiecenie pochodzi wylacznie z feedu Swiata Ksiazki i ma jedna,
 * powtarzalna postac - i tylko ja usuwamy.
 *
 * Nawiasow NIE ruszamy: prawie zawsze niosa numer tomu albo nazwe serii.
 */
const ENCJE: Record<string, string> = {
  amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ',
  ndash: '-', mdash: '-', hellip: '…', laquo: '«', raquo: '»',
  bdquo: '„', rdquo: '”', ldquo: '“', sbquo: '‚', rsquo: '’', lsquo: '‘',
  oacute: 'ó', Oacute: 'Ó', eacute: 'é', deg: '°', middot: '·',
  szlig: 'ß', auml: 'ä', ouml: 'ö', uuml: 'ü', copy: '©', reg: '®',
};

/**
 * Odkodowanie encji HTML - DRUGI przebieg, po parserze XML.
 *
 * Czesc feedow koduje encje podwojnie: w zrodle siedzi "&amp;amp;",
 * wiec parser XML oddaje "&amp;", a uzytkownik widzi na stronie
 * "trek&amp;travel" zamiast "trek&travel". To samo z myslnikami:
 * "Zen &#8211; jak dobrze" zamiast "Zen - jak dobrze".
 *
 * Stara wersja robila to przez html_entity_decode. Powtarzamy
 * przebieg do trzech razy, bo zdarza sie potrojne kodowanie.
 */
export function odkodujEncje(tekst: string): string {
  let t = tekst ?? '';
  for (let i = 0; i < 3; i++) {
    if (!t.includes('&')) break;
    const przed = t;
    t = t
      .replace(/&#x([0-9a-f]+);/gi, (_, h) => String.fromCodePoint(parseInt(h, 16)))
      .replace(/&#(\d+);/g, (_, d) => String.fromCodePoint(parseInt(d, 10)))
      .replace(/&([a-z]+);/gi, (calosc, nazwa) => ENCJE[nazwa] ?? calosc);
    if (t === przed) break;
  }

  /*
   * Dlugie mysliniki na zwykly dywiz.
   *
   * Nie kosmetyka, tylko spojnosc: encja nazwana &ndash; dawala
   * dywiz, a jej numeryczny odpowiednik &#8211; polpauze - to samo
   * wejscie, dwa rozne wyjscia. Przy okazji caly serwis trzyma
   * krotkie mysliniki, wiec tytuly z feedow nie odstaja.
   */
  return t.replace(/[\u2012\u2013\u2014\u2015]/g, '-');
}

export function oczyscTytul(tytul: string): string {
  let t = odkodujEncje(tytul ?? '').trim();
  if (!t) return t;

  /*
   * Dopisek "(e-book)" na koncu tytulu - tak robi Swiat Ksiazki.
   * Format mamy osobno, wiec w tytule jest zbedny, a psulby adresy
   * stron i dopasowywanie do innych ksiegarn.
   *
   * WASKO: tylko ta konkretna postac na koncu. Nawiasow w srodku
   * NIE ruszamy, bo prawie zawsze niosa numer tomu albo nazwe serii.
   */
  t = t.replace(/\s*\((?:e-?book|audiobook|mp3)\)\s*$/iu, '');

  // Dopisek Swiata Ksiazki. Wymagamy kreski ORAZ slowa "odbior" tuz za
  // nia - sama kreska to za malo, bo bywa czescia tytulu.
  t = t.replace(/\s*\|\s*Odbi[oó]r\s+w\s+ksi[eę]garni.*$/iu, '');
  t = t.replace(/\s*[-–—]\s*Odbi[oó]r\s+w\s+ksi[eę]garni.*$/iu, '');

  t = t.replace(/\s+/gu, ' ');
  return t.replace(/^[\s|\-–—,;]+|[\s|\-–—,;]+$/gu, '').trim();
}

/**
 * Wyciaga poprawny ISBN z pola, ktore bywa lista.
 * Publio podaje <isbns> z kilkoma numerami po przecinku.
 */
export function wyciagnijIsbn(surowy: string): string {
  for (const kandydat of (surowy ?? '').split(/[,;\s|]+/)) {
    const czysty = kandydat.replace(/[^0-9Xx]/g, '');
    if (czysty.length >= 10) return czysty.toUpperCase();
  }
  return '';
}

export type Oferta = {
  /**
   * Moze byc PUSTY. Audioteka ma atrybut ISBN, ale w dwoch trzecich
   * rekordow nie wypelnia go wcale - a sa to pozycje w rodzaju
   * "Dzienniki gwiazdowe" Lema, czyli dokladnie to, czego ludzie
   * szukaja. Takie oferty dopasowujemy po tytule I autorze razem
   * (funkcja mozna_scalic w bazie), nigdy po samym tytule.
   */
  isbn: string;
  /** Staly identyfikator oferty po stronie sklepu, gdy go podaje. */
  zewnId: string;
  sklep: string;
  format: Format;
  cena: number;
  cenaKatalogowa: number | null;
  /** Oznaczona przez ksiegarnie jako bestseller. */
  bestseller: boolean;
  /** Rok wydania, gdy feed go podaje. */
  rok: number | null;
  /** Wydawnictwo, gdy feed je podaje. */
  wydawnictwo: string;
  /** Gatunek wyciagniety ze sciezki kategorii sklepu. */
  gatunek: string;
  url: string;
  tytul: string;
  autor: string;
  okladka: string;
  zrodlo: string;
  sposob: SposobDopasowania;
};

export type Odrzucenie = 'bez_ceny' | 'bez_identyfikacji' | 'nie_ksiazka' | null;

/** Jak dana oferta bedzie laczona z katalogiem. */
export type SposobDopasowania = 'isbn' | 'tytul_autor';

/** Zamienia jeden rekord XML na oferte albo mowi, dlaczego jej nie ma. */
/**
 * Czy ta kategoria opisuje ksiazke.
 *
 * Feedy duzych sklepow zawieraja CALY asortyment. W feedzie Empika
 * trzeci rekord to plyta Kitaro w kategorii "Muzyka > Nowe brzmienia",
 * a w TaniaKsiazka byly puzzle i breloki - 11 535 sztuk trafilo
 * do katalogu z wlasnymi stronami ksiazek.
 *
 * Kategoria podana przez sklep jest faktem, a nie zgadywaniem po
 * tytule. Odrzucamy po niej, zanim cokolwiek wejdzie do bazy.
 */
const DZIALY_NIEKSIAZKOWE = [
  'muzyka', 'film', 'gry', 'zabawki', 'elektronika', 'agd',
  'papiernicze', 'galanteria', 'uprawa', 'dom i ogrod', 'sport',
  'kosmetyki', 'zdrowie i uroda', 'moda', 'bilety', 'prezenty',
  'puzzle', 'klocki', 'artykuly',
];

/*
 * Slowa, ktore wykluczaja ksiazke TAKZE wewnatrz dzialu ksiazkowego.
 *
 * Lista jest celowo WASKA. DZIALY_NIEKSIAZKOWE zawiera miedzy innymi
 * "sport" i "gry", ktore na glebszym poziomie sa normalnymi tematami
 * ksiazek ("Ksiazki / Sport"). Tutaj moga byc tylko rzeczy, ktore
 * nazywaja PRZEDMIOT, a nie temat - zadna ksiazka nie nazywa sie
 * dzialem "pchacze".
 */
const PRZEDMIOTY_NIE_KSIAZKI = [
  'zabawk', 'maskotk', 'pluszak', 'przytulank', 'lalki', 'lalka',
  'figurk', 'klocki', 'pchacz', 'grzechotk', 'ukladank',
  'piornik', 'plecak', 'tornistr', 'artykuly szkolne',
  'artykuly papiernicze', 'przybory', 'akcesoria',
];

/**
 * Czy numer wyglada na numer KSIAZKI, a nie dowolnego towaru.
 *
 * ISBN-10 ma dziesiec znakow i moze zaczynac sie od czegokolwiek -
 * "0" to prefiks angielski, "83" polski, "2" francuski. ISBN-13 ma
 * trzynascie i ZAWSZE zaczyna sie od 978 albo 979; kazdy inny
 * trzynastocyfrowy numer to zwykly EAN, czyli towar.
 *
 * Sama lista prefiksow by nie wystarczyla: "0071662446109" zaczyna
 * sie od zera jak ISBN-10, ale ma trzynascie cyfr, wiec jest EAN-em
 * kolorowanki CRAYOLA.
 */
export function numerKsiazkowy(numer: string): boolean {
  const n = numer.replace(/[^0-9Xx]/g, '');
  /*
   * Prefiks 978/979 to "Bookland" - GS1 trzyma go wylacznie dla
   * ksiazek, wiec zaden towar go nie ma i dlugosc jest nieistotna.
   * To wazne, bo feedy gubia i dubluja cyfry: "Historia
   * i terazniejszosc LO cz.2" ma w dadada czternascie cyfr,
   * "Turlututu, gdzie jestes?" dwanascie, "PUS Licze w pamieci 3"
   * dwanascie. Reguła liczaca tylko dlugosc wywalila te trzy
   * i jeszcze szesc innych prawdziwych ksiazek - zlapalem to na
   * probce przed zapisem.
   */
  if (n.startsWith('978') || n.startsWith('979')) return true;
  // ISBN-10 moze zaczynac sie od czegokolwiek, wiec zostaje dlugosc.
  return n.length === 10;
}

export function toKsiazka(kategoria: string): boolean {
  const k = kategoria.toLowerCase().trim();
  if (!k) return true; // brak kategorii nie jest dowodem winy

  const czlony = k.split(/[>\/|]/).map((c) => c.trim()).filter(Boolean);
  const dzial = czlony[0] ?? '';

  /*
   * Dzial ksiazkowy NIE konczy sprawdzania.
   *
   * Tu siedzial blad: przy pierwszym czlonie "Ksiazki" funkcja
   * zwracala true i nie patrzyla glebiej. Sklep dadada trzyma
   * zabawki pod dzialem ksiazkowym, wiec "Pchacz kucyk", "Metalowa
   * petla motoryczna" i "Tablet LCD do rysowania" weszly do katalogu
   * jako ksiazki i staly w zakladce Nowosci.
   */
  const przedmiot = czlony.slice(1).some((c) =>
    PRZEDMIOTY_NIE_KSIAZKI.some((z) => c.includes(z))
  );
  if (przedmiot) return false;

  if (dzial.startsWith('ksia') || dzial.startsWith('ebook') ||
      dzial.startsWith('audiobook') || dzial.startsWith('podreczniki') ||
      dzial.startsWith('literatura') || dzial.startsWith('komiks')) {
    return true;
  }
  return !DZIALY_NIEKSIAZKOWE.some((z) => dzial.includes(z));
}

/**
 * GATUNEK ZE SCIEZKI KATEGORII SKLEPU.
 *
 * Kazdy sklep ma wlasne drzewo i wlasny separator:
 *
 *   TaniaKsiazka   Ksiazki / Literatura obyczajowa / Erotyczna
 *   Empik          Ksiazki > Sztuka > Malarstwo
 *   Swiat Ksiazki  Ksiazki / poradniki
 *   Swiat Ksiazki  Ksiazki obcojezyczne / ukrainskie
 *
 * Nie probujemy tych drzew ujednolicac - to by bylo zgadywanie przy
 * tysiacach galezi. Bierzemy JEDEN czlon: pierwszy po ogolnym
 * "Ksiazki". Jest gruby, ale pochodzi wprost z danych sklepu
 * i nie wymaga zadnej recznej tabeli tlumaczen.
 *
 * Czlon ogolny odrzucamy tylko wtedy, gdy jest DOKLADNIE ogolny.
 * "Ksiazki obcojezyczne" zostaje, bo to juz jest gatunek, a nie
 * nazwa calego dzialu.
 */
const CZLONY_OGOLNE = new Set([
  'ksiazki', 'ksiazka', 'książki', 'książka',
  'ebooki', 'ebook', 'e-booki', 'e-book',
  'audiobooki', 'audiobook', 'audiobooki mp3',
  'ebooki i audiobooki', 'ebooki i audiobooki mp3',
  'ksiazki i ebooki', 'książki i ebooki',
  'wszystkie', 'katalog', 'produkty', 'home', 'start',
]);

export function gatunekZKategorii(sciezka: string): string {
  if (!sciezka) return '';

  const czlony = sciezka
    .split(/[>\/|»]|→/)
    .map((c) => c.replace(/\s+/g, ' ').trim())
    .filter(Boolean);

  if (czlony.length === 0) return '';

  const pierwszyKonkretny =
    czlony.find((c) => !CZLONY_OGOLNE.has(c.toLowerCase())) ?? czlony[0];

  /*
   * Gorna granica dlugosci. Niektore feedy wsadzaja w sciezke cale
   * zdanie opisowe, a to nie jest nazwa gatunku i nie nadaje sie ani
   * na naglowek, ani na adres strony.
   */
  if (pierwszyKonkretny.length > 60) return '';

  return pierwszyKonkretny.charAt(0).toUpperCase() + pierwszyKonkretny.slice(1);
}

/**
 * Tytul oczyszczony z dopisku marketingowego.
 *
 * Swiat Ksiazki dokleja do KAZDEGO tytulu "| Odbior w ksiegarni za
 * 0 zl lub bezplatna wysylka od 149 zl". Bez usuniecia tego tekst
 * trafia do naglowka strony, do wyniku Google i do adresu pozycji.
 *
 * Ucinamy tylko wtedy, gdy ogon wyglada na reklame - tytul moze
 * zawierac kreske pionowa z wlasnych powodow.
 */
const OGON_REKLAMOWY = /\s*\|\s*(odbi[oó]r|bezp[lł]atna|darmowa|gratis|promocj|wysy[lł]k|rabat|najta|sprawd[zź]|kup\s)/i;

export function bezOgonaReklamowego(tytul: string): string {
  const m = tytul.match(OGON_REKLAMOWY);
  return m ? tytul.slice(0, m.index).trim() : tytul;
}

export function zRekordu(
  o: Wezel,
  f: Feed,
  klucz: string
): { oferta: Oferta | null; powod: Odrzucenie } {
  const pola = zbierzPola(o);

  const isbn = wyciagnijIsbn(wezWedlug(o, pola, f.isbn));

  const surowaCena = f.cena
    ? wezWedlug(o, pola, f.cena)
    : (o.atrybuty.price ?? '');
  const cena = parseFloat(surowaCena.replace(',', '.'));
  if (!Number.isFinite(cena) || cena <= 0) return { oferta: null, powod: 'bez_ceny' };

  const url = f.urlProduktu ? wezWedlug(o, pola, f.urlProduktu) : (o.atrybuty.url ?? '');


  const kategoria = dziecko(o, 'cat')?.tekst ?? '';
  const wskazowka = f.formatZnacznik ? wezWedlug(o, pola, f.formatZnacznik) : '';
  const format =
    f.format === 'auto' ? rozpoznajFormat(url, `${kategoria} ${wskazowka}`, pola) : f.format;

  if (!toKsiazka(kategoria)) {
    return { oferta: null, powod: 'nie_ksiazka' };
  }

  /*
   * Druga brama: numer. Dziala tylko tam, gdzie kategoria nie
   * wystarcza, bo sklep trzyma zabawki i ksiazki pod tymi samymi
   * dzialami. Patrz komentarz przy wymagajNumeruKsiazki.
   *
   * AUDIOBOOKI SA WYLACZONE. Audiobook na plycie to wydawnictwo
   * fonograficzne i ma EAN, nie ISBN - zupelnie legalnie. Brama
   * zlapalaby 55 pozycji dadada, a wsrod nich "Latarnika"
   * Sienkiewicza, "Silaczke" Zeromskiego, "ABC" Orzeszkowej
   * i basnie Andersena. Przechodzi za to z dziesiec plyt
   * muzycznych ("Dzem - Single", "Polskie Ballady Rockowe") -
   * te poznac po autorze w postaci kodu katalogowego "CDC 126"
   * i czysci sie je osobno, bo to inna reguła niz numer.
   */
  if (f.wymagajNumeruKsiazki && format !== 'audiobook' && !numerKsiazkowy(isbn)) {
    return { oferta: null, powod: 'nie_ksiazka' };
  }

  const tytul = bezOgonaReklamowego(
    oczyscTytul(f.tytul ? wezWedlug(o, pola, f.tytul) : (dziecko(o, 'name')?.tekst ?? ''))
  );

  const autorSurowy = odkodujEncje(wezWedlug(o, pola, f.autor));
  const autor = autorSurowy.split('|').map((x) => x.trim()).filter(Boolean)[0] ?? '';


  const okladka = f.okladka
    ? wezWedlug(o, pola, f.okladka)
    : (dziecko(dziecko(o, 'imgs') ?? { nazwa: '', atrybuty: {}, tekst: '', dzieci: [] }, 'main')
        ?.atrybuty.url ?? '');

  /*
   * Cena katalogowa. Dotad bralismy wylacznie price_base i w CALEJ
   * bazie nie bylo ani jednej wartosci - zaden z dotychczasowych
   * feedow tego pola nie podaje. Empik podaje old_price, i to jest
   * pierwsze realne zrodlo procentu przeceny na stronie.
   */
  /*
   * Oznaczenie bestsellera. Przyjmujemy kilka zapisow, bo nie wiemy,
   * ktorego uzywa feed - "1", "tak", "true", "Y". Pusta wartosc
   * i "0" znacza brak.
   */
  const bestsellerSurowy = f.bestseller
    ? wezWedlug(o, pola, f.bestseller).trim().toLowerCase()
    : '';
  const bestseller =
    bestsellerSurowy !== '' &&
    ['1', 'tak', 'true', 'y', 'yes', 't'].includes(bestsellerSurowy);

  /*
   * Rok wydania. Zakres jest celowo waski: feedy wstawiaja w to pole
   * rozne rzeczy, a rok 0 albo 9999 na stronie ksiazki wyglada
   * gorzej niz brak roku. Gorna granica z zapasem, bo zapowiedzi
   * maja date przyszla.
   */
  const rokSurowy = f.rok ? parseInt(wezWedlug(o, pola, f.rok).trim(), 10) : NaN;
  const teraz = new Date().getFullYear();
  const rok =
    Number.isFinite(rokSurowy) && rokSurowy >= 1450 && rokSurowy <= teraz + 3
      ? rokSurowy
      : null;

  const wydawnictwo = f.wydawnictwo
    ? odkodujEncje(wezWedlug(o, pola, f.wydawnictwo)).trim().slice(0, 120)
    : '';

  // Sciezke kategorii mamy juz odczytana wyzej, przy sprawdzaniu,
  // czy to w ogole ksiazka.
  const gatunek = gatunekZKategorii(odkodujEncje(kategoria));

  const bazowa = parseFloat(
    ((o.atrybuty.price_base || o.atrybuty.old_price) ?? '').replace(',', '.')
  );

  /*
   * Bez numeru da sie zyc, bez tytulu i autora nie.
   *
   * Dopasowanie po samym tytule jest zakazane - to bylo zrodlo bledu
   * Ciern/Zarski, gdzie dwie rozne ksiazki o tym samym tytule
   * zlaly sie w jedna. Potrzebujemy wiec albo numeru, albo tytulu
   * I autora razem.
   */
  if (!isbn && (!tytul || !autor)) {
    return { oferta: null, powod: 'bez_identyfikacji' };
  }

  return {
    oferta: {
      isbn,
      zewnId: (o.atrybuty.id ?? '').trim(),
      sposob: isbn ? 'isbn' : 'tytul_autor',
      sklep: f.sklep,
      format,
      cena: Math.round(cena * 100) / 100,
      cenaKatalogowa: Number.isFinite(bazowa) && bazowa > 0 ? Math.round(bazowa * 100) / 100 : null,
      bestseller,
      rok,
      wydawnictwo,
      gatunek,
      url,
      tytul,
      autor,
      okladka,
      zrodlo: klucz,
    },
    powod: null,
  };
}
