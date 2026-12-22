import { odkodujEncje, wezWedlug, wyciagnijIsbn, zbierzPola, type Feed, type Wezel } from './feedy';

/**
 * OPISY KSIAZEK Z FEEDOW - dla bukoteka.pl.
 *
 * Opis dopasowujemy WYLACZNIE po numerze ISBN. Opis cudzej ksiazki
 * szkodzi bardziej niz jego brak, a tytul to za malo ("Ciern", "Skaza").
 */
export const NAJKROTSZY = 80;
export const NAJDLUZSZY = 6000;

/** Znaczniki, w ktorych feedy trzymaja opis. Publio ma wlasny uklad. */
const ZNACZNIKI = ['desc', 'description', 'longDescription', 'opis', 'annotation'];
const POLA = ['Opis', 'opis', 'Description'];

/**
 * Feedy w kolejnosci przebiegu.
 *
 * Bez TaniejKsiazki, Gandalfa i Publio: proba 22.12.2026 przejrzala
 * w nich 136 tys. rekordow i nie znalazla ani jednego opisu.
 */
export const ZRODLA_OPISOW = [
  'swiatksiazki-bb-ksiazka', 'dadada', 'swiatksiazki-bb-ebook',
  'woblink-ebook', 'woblink-ksiazka', 'woblink-audiobook',
  'ebookpoint-ebook', 'ebookpoint-ksiazka', 'ebookpoint-audiobook',
  'virtualo-ebook', 'virtualo-audiobook', 'audioteka', 'empik',
] as const;

/** Tekst wezla razem z dziecmi - opis bywa HTML-em poza CDATA. */
function calyTekst(w: Wezel): string {
  return [w.tekst, ...w.dzieci.map(calyTekst)].filter((t) => t.trim()).join('\n');
}

/**
 * Znaki Windows-1250 w pliku, ktory podaje sie za ISO-8859-2 (Ebookpoint):
 * bez tego "1882-1890" traci myslnik i zostaje "18821890".
 */
const WINDOWS: Record<string, string> = {
  '\u0082': ',', '\u0084': '\u201e', '\u0085': '...', '\u0091': "'", '\u0092': "'",
  '\u0093': '\u201c', '\u0094': '\u201d', '\u0095': '-', '\u0096': '-', '\u0097': '-',
};

/** Resztki stylow Worda i formulki, ktore nic nie mowia o ksiazce. */
const ZBEDNA_LINIA =
  /^\s*(?:\{?mso-|table\.MsoNormalTable|Normal \d* ?0? ?21? ?false false false)|^(?:Ta publikacja spełnia wymagania dostępności zgodnie z dyrektywą EAA|(?:Powyższy )?opis pochodzi od wydawcy)\.?$/i;

/**
 * Usuwa to, co ksiegarnia dokleila pod opisem wydawcy.
 *
 * Swiat Ksiazki przy 55 tys. z 75 tys. ksiazek dopisuje tekst napisany
 * przez AI ("Dla kogo jest ta ksiazka?", "Co zyskasz..."), a przy prawie
 * wszystkich adres i telefon producenta. Czesc AI zaczyna sie wlasnym
 * tytulem i akapitem, zawsze dokladnie dwie linie przed "Dla kogo".
 */
function bezDoklejek(tekst: string): string {
  let linie = tekst
    // Style wklejone z Worda (Ebookpoint): od komentarza do klamry
    .replace(/\/\*\s*Style Definitions\s*\*\/[\s\S]*?\{[\s\S]*?\}/g, '\n')
    .split('\n')
    .filter((l) => !ZBEDNA_LINIA.test(l));
  const gdzie = (wzor: RegExp) => linie.findIndex((l) => wzor.test(l));

  const nota = /^Opis wygenerowany automatycznie .*AI/i;
  const dlaKogo = gdzie(/^Dla kogo jest ta książka\?/i);
  if (dlaKogo !== -1 && (gdzie(/^Co zyskasz dzięki tej publikacji/i) > dlaKogo || gdzie(nota) > dlaKogo)) {
    linie = linie.slice(0, Math.max(0, dlaKogo - 2));
  } else if (gdzie(nota) !== -1) {
    // Tekst AI bez rozpoznawalnego poczatku: lepiej brak opisu niz zmyslony.
    return '';
  }

  const producent = gdzie(/^Producent\/osoba odpowiedzialna/i);
  if (producent !== -1) linie = linie.slice(0, producent);
  return linie.join('\n').replace(/\n{2,}/g, '\n').trim();
}

/** HTML ksiegarni na czysty tekst z akapitami. Zadnych znacznikow ani linkow. */
export function oczyscOpis(html: string): string {
  let t = html;
  // Feedy koduja HTML podwojnie (&lt;p&gt;), wiec odkodowanie idzie przed znacznikami.
  t = odkodujEncje(t)
    .replace(/[\u0082-\u0097]/g, (c) => WINDOWS[c] ?? '')
    // Postgres nie przyjmuje znaku zerowego ani polowek par zastepczych.
    .replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f-\u009f]/g, '')
    .toWellFormed();
  t = t
    .replace(/<!--[\s\S]*?-->/g, ' ')
    .replace(/<(script|style|iframe|object|form|table)\b[\s\S]*?<\/\1\s*>/gi, ' ')
    .replace(/<li\b[^>]*>/gi, '\n- ')
    .replace(/<\/?(p|div|br|ul|ol|h[1-6]|li|blockquote|section|article)\b[^>]*>/gi, '\n')
    .replace(/<\/?[a-z!][^>]*>/gi, '')
    // Znaczniki uciete w polowie: "</", "<str", '<p style="text-alig'
    .replace(/<\/[a-z]*|<(?:p|br|b|i|e|em|s|str|strong|span|div|li|ul)?(?:\s[^\n<>]*)?(?=\n|$)/gi, '')
    .replace(/https?:\/\/\S+|www\.\S+/gi, '')
    .replace(/[\u00a0\u2007\u202f]/g, ' ')
    .replace(/[\u200b-\u200d\ufeff\u00ad]/g, '')
    .replace(/[^\S\n]+/g, ' ')
    .replace(/ ?\n ?/g, '\n')
    .replace(/\n{2,}/g, '\n')
    .trim();

  t = bezDoklejek(t);
  if (t.length > NAJDLUZSZY) {
    const ucieta = t.slice(0, NAJDLUZSZY);
    const koniec = Math.max(ucieta.lastIndexOf('. '), ucieta.lastIndexOf('.\n'), ucieta.lastIndexOf('? '), ucieta.lastIndexOf('! '));
    t = koniec > NAJDLUZSZY / 2 ? ucieta.slice(0, koniec + 1) : ucieta.replace(/\s+\S*$/, '');
  }
  t = t.toWellFormed().replace(/\ufffd+$/, '');
  if (t.length < NAJKROTSZY || /^(brak opisu|opis w przygotowaniu)/i.test(t)) return '';
  return t;
}

/** ISBN-13 z poprawna cyfra kontrolna; dziesieciocyfrowy przeliczamy. */
export function isbn13(surowy: string): string | null {
  let n = surowy.replace(/[^0-9Xx]/g, '').toUpperCase();
  const kontrolna = (d: string) =>
    String((10 - ([...d].reduce((a, z, i) => a + Number(z) * (i % 2 ? 3 : 1), 0) % 10)) % 10);
  if (n.length === 10 && /^\d{9}[\dX]$/.test(n)) {
    const d = '978' + n.slice(0, 9);
    n = d + kontrolna(d);
  }
  return /^97[89]\d{10}$/.test(n) && kontrolna(n.slice(0, 12)) === n[12] ? n : null;
}

export function opisZRekordu(
  o: Wezel,
  f: Feed
): { isbn: string | null; opis: string; znacznik: string } {
  const pola = zbierzPola(o);
  const isbn = isbn13(wyciagnijIsbn(wezWedlug(o, pola, f.isbn)));

  let surowy = '';
  let znacznik = '';
  for (const n of ZNACZNIKI) {
    const w = o.dzieci.find((d) => d.nazwa === n);
    const t = w ? calyTekst(w) : '';
    if (t.length > surowy.length) [surowy, znacznik] = [t, n];
  }
  if (!surowy) {
    const p = POLA.find((n) => pola[n]);
    if (p) [surowy, znacznik] = [pola[p], `pole:${p}`];
  }
  return { isbn, opis: surowy ? oczyscOpis(surowy) : '', znacznik };
}
