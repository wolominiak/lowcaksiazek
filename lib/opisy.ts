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

/** HTML ksiegarni na czysty tekst z akapitami. Zadnych znacznikow ani linkow. */
export function oczyscOpis(html: string): string {
  let t = html;
  // Feedy koduja HTML podwojnie (&lt;p&gt;), wiec odkodowanie idzie przed znacznikami.
  t = odkodujEncje(t);
  t = t
    .replace(/<!--[\s\S]*?-->/g, ' ')
    .replace(/<(script|style|iframe|object|form|table)\b[\s\S]*?<\/\1\s*>/gi, ' ')
    .replace(/<li\b[^>]*>/gi, '\n- ')
    .replace(/<\/?(p|div|br|ul|ol|h[1-6]|li|blockquote|section|article)\b[^>]*>/gi, '\n')
    .replace(/<\/?[a-z!][^>]*>/gi, '')
    .replace(/https?:\/\/\S+|www\.\S+/gi, '')
    .replace(/[\u00a0\u2007\u202f]/g, ' ')
    .replace(/[\u200b-\u200d\ufeff\u00ad]/g, '')
    .replace(/[^\S\n]+/g, ' ')
    .replace(/ ?\n ?/g, '\n')
    .replace(/\n{2,}/g, '\n')
    .trim();

  if (t.length > NAJDLUZSZY) {
    const ucieta = t.slice(0, NAJDLUZSZY);
    const koniec = Math.max(ucieta.lastIndexOf('. '), ucieta.lastIndexOf('.\n'), ucieta.lastIndexOf('? '), ucieta.lastIndexOf('! '));
    t = koniec > NAJDLUZSZY / 2 ? ucieta.slice(0, koniec + 1) : ucieta.replace(/\s+\S*$/, '');
  }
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
