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
  /** Gdzie szukac: 'pole:NAZWA' | 'atrybut:NAZWA' | 'znacznik:NAZWA' | 'tag:NAZWA' | 'brak' */
  isbn: string;
  autor: string;
  cena?: string;
  tytul?: string;
  urlProduktu?: string;
  okladka?: string;
  formatZnacznik?: string;
};

export const REJESTR: Record<string, Feed> = {
  'woblink-ebook': {
    url: 'https://woblink.com/ads4books.xml',
    sklep: 'Woblink.com',
    format: 'ebook',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  'woblink-audiobook': {
    url: 'https://woblink.com/generic_audiobook.xml',
    sklep: 'Woblink.com',
    format: 'audiobook',
    isbn: 'pole:ISBN',
    autor: 'tag:authors',
  },
  'woblink-ksiazka': {
    url: 'https://woblink.com/generic_book.xml',
    sklep: 'Woblink.com',
    format: 'papier',
    isbn: 'pole:ISBN',
    autor: 'tag:authors',
  },
  taniaksiazka: {
    url: 'https://cf-tk.statiki.pl/images/integracje/ads4books.xml',
    sklep: 'TaniaKsiazka.pl',
    format: 'auto',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  'swiatksiazki-ksiazka': {
    url: 'https://www.swiatksiazki.pl/media/sample/a732b918/bb/bb-ksiazka.xml',
    sklep: 'swiatksiazki.pl',
    format: 'papier',
    isbn: 'pole:ISBN',
    // Ten feed NIE zawiera autora - pole "Producent" to wydawnictwo.
    // Autora dobieramy po ISBN-ie z innych zrodel.
    autor: 'brak',
  },
  'swiatksiazki-ebook': {
    url: 'https://www.swiatksiazki.pl/media/sample/a732b918/bb/bb-ebook.xml',
    sklep: 'swiatksiazki.pl',
    format: 'ebook',
    isbn: 'pole:ISBN',
    autor: 'brak',
  },
  dadada: {
    url: 'https://dadada.pl/BuyBox/products-vpbtzF9S.xml',
    sklep: 'dadada.pl',
    format: 'auto',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  'ebookpoint-ebook': {
    url: 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_ebook_ebookpoint.xml',
    sklep: 'Ebookpoint.pl',
    format: 'ebook',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  'ebookpoint-audiobook': {
    url: 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_mp3_ebookpoint.xml',
    sklep: 'Ebookpoint.pl',
    format: 'audiobook',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  'ebookpoint-ksiazka': {
    url: 'https://ebookpoint.pl/plugins/new/xml/external/imbiria_druk_ebookpoint.xml',
    sklep: 'Ebookpoint.pl',
    format: 'papier',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  // Mimo nazwy "ceneo" struktura jest taka sama jak w feedach BUY.BOX.
  'virtualo-ebook': {
    url: 'https://virtualo.pl/data/ceneo_ebooks.xml',
    sklep: 'Virtualo',
    format: 'ebook',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  'virtualo-audiobook': {
    url: 'https://virtualo.pl/data/ceneo_audio.xml',
    sklep: 'Virtualo',
    format: 'audiobook',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  // Ten sam dostawca co TaniaKsiazka (statiki.pl) i ten sam format.
  // Dwa firmowe adresy gandalf.com.pl nie odpowiadaly, ten dziala.
  gandalf: {
    url: 'https://cf-gd.statiki.pl/images/integracje/ads4books.xml',
    sklep: 'Gandalf.com.pl',
    format: 'auto',
    isbn: 'pole:ISBN',
    autor: 'pole:Autor',
  },
  // Publio - INNY STANDARD. Rekord to <product>, a wszystkie wartosci
  // sa osobnymi znacznikami zamiast atrybutow i pol <a name="...">.
  publio: {
    url: 'https://publio.pl/files/xml/comparator.xml',
    sklep: 'Publio.pl',
    format: 'auto',
    rekord: 'product',
    isbn: 'znacznik:isbns',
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
    isbn: 'atrybut:ISBN',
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
export function wezWedlug(o: Wezel, pola: Record<string, string>, gdzie?: string): string {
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
  const wszystko = `${url} ${kategoria} ${pola['Format'] ?? ''}`.toLowerCase();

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
export function oczyscTytul(tytul: string): string {
  let t = (tytul ?? '').trim();
  if (!t) return t;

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
  isbn: string;
  sklep: string;
  format: Format;
  cena: number;
  cenaKatalogowa: number | null;
  url: string;
  tytul: string;
  autor: string;
  okladka: string;
  zrodlo: string;
};

export type Odrzucenie = 'bez_isbn' | 'bez_ceny' | null;

/** Zamienia jeden rekord XML na oferte albo mowi, dlaczego jej nie ma. */
export function zRekordu(
  o: Wezel,
  f: Feed,
  klucz: string
): { oferta: Oferta | null; powod: Odrzucenie } {
  const pola = zbierzPola(o);

  const isbn = wyciagnijIsbn(wezWedlug(o, pola, f.isbn));
  if (!isbn) return { oferta: null, powod: 'bez_isbn' };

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

  // Autorzy bywaja rozdzieleni kreska - bierzemy pierwszego.
  const autorSurowy = wezWedlug(o, pola, f.autor);
  const autor = autorSurowy.split('|').map((x) => x.trim()).filter(Boolean)[0] ?? '';

  const tytul = oczyscTytul(
    f.tytul ? wezWedlug(o, pola, f.tytul) : (dziecko(o, 'name')?.tekst ?? '')
  );

  const okladka = f.okladka
    ? wezWedlug(o, pola, f.okladka)
    : (dziecko(dziecko(o, 'imgs') ?? { nazwa: '', atrybuty: {}, tekst: '', dzieci: [] }, 'main')
        ?.atrybuty.url ?? '');

  const bazowa = parseFloat((o.atrybuty.price_base ?? '').replace(',', '.'));

  return {
    oferta: {
      isbn,
      sklep: f.sklep,
      format,
      cena: Math.round(cena * 100) / 100,
      cenaKatalogowa: Number.isFinite(bazowa) && bazowa > 0 ? Math.round(bazowa * 100) / 100 : null,
      url,
      tytul,
      autor,
      okladka,
      zrodlo: klucz,
    },
    powod: null,
  };
}
