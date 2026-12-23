/**
 * Rozbior tytulow ksiegarnianych: dzielo, seria, tom.
 * Ta sama regula co w Bukotece (lib/serie.ts).
 */
export type Wydanie = {
  id: number;
  slug: string;
  tytul: string;
  autor_tekst: string | null;
  cena_min: number | null;
  ofert: number;
};

export type Rozbior = { dzielo: string; seria: string | null; tom: number | null; jawna: boolean };

const RZYMSKIE: Record<string, number> = {
  i: 1, ii: 2, iii: 3, iv: 4, v: 5, vi: 6, vii: 7, viii: 8, ix: 9, x: 10, xi: 11, xii: 12,
};

const TOM =
  /(?<![\p{L}\d])(?:tom|t\.|cz\.|część)\s*(\d{1,3}|[IVX]{1,4})(?![\p{L}\d])(?!\s*(?:[-–,/]|i)\s*\d)/giu;

/** Usuwa dopiski o wydaniu, zostawia tytul dziela. */
export function bezDopiskow(tytul: string): string {
  return tytul
    .replace(/^\s*(?:cd\s*mp3|audiobook|ebook)\s+/i, '')
    .replace(/\([^)]*\)/g, ' ')
    .replace(/[\s.,-]*(?<!\p{L})(?:wydanie|wyd\.|wersja|wer\.)\s.*$/iu, '')
    .replace(/[\s.,-]*(?<!\p{L})(?:audiobook|ebook|pocket)\s*$/iu, '')
    .replace(/\s+/g, ' ')
    .replace(/^[\s.,:-]+|[\s.,:-]+$/g, '');
}

export function rozbierz(surowy: string): Rozbior {
  const tytul = bezDopiskow(surowy);
  const sam: Rozbior = { dzielo: tytul, seria: null, tom: null, jawna: false };
  if (/^pakiet/i.test(tytul)) return sam;

  const trafienie = [...tytul.matchAll(TOM)].at(-1);
  if (!trafienie) return sam;
  const zapis = trafienie[1].toLowerCase();
  const tom = /^\d/.test(zapis) ? Number(zapis) : RZYMSKIE[zapis];
  if (!tom) return sam;

  const przytnij = (t: string) => t.replace(/^[\s.,:-]+|[\s.,:-]+$/g, '');
  const przed = przytnij(tytul.slice(0, trafienie.index));
  const po = przytnij(tytul.slice(trafienie.index + trafienie[0].length));
  if (!przed) return sam;

  const czesci = przed.split(/\.\s+/).map(przytnij).filter(Boolean);
  const nazwa = (t: string) => t.replace(/^(?:cykl|seria|saga)\s+(?!z[e]?\s|o\s)/i, '');
  if (czesci.length === 1) {
    return { dzielo: po || przed, seria: nazwa(przed), tom, jawna: false };
  }
  return { dzielo: czesci[0], seria: nazwa(czesci.at(-1)!), tom, jawna: true };
}
