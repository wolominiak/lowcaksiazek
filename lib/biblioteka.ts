import { norm } from './isbn';
import { bezDopiskow, rozbierz, type Wydanie } from './tytuly';

/**
 * Katalog Biblioteki Narodowej (data.bn.org.pl, licencja CC0).
 *
 * Google ma wiele starych adresow z numerami wydan, ktorych ksiegarnie juz
 * nie sprzedaja. Biblioteka zna te numery, wiec wiemy, co to za ksiazka,
 * i mozemy zaprowadzic do wydania, ktore da sie kupic.
 */
const BN = process.env.BN_REST || 'https://data.bn.org.pl/api/institutions/bibs.json';
const MIESIAC = 30 * 86400;

export type RekordBN = {
  /** Tytul bez podtytulu i numeru czesci. */
  tytul: string;
  podtytul: string | null;
  tom: number | null;
  autor: string | null;
  rok: number | null;
  wydawca: string | null;
};

type Podpole = Record<string, string>;
type Pole = Record<string, string | { subfields?: Podpole[] }>;
export type Bib = { title?: string; author?: string; publicationYear?: string; marc?: { fields?: Pole[] } };

const utnij = (t: string) => t.replace(/^[\s.,:;/=-]+|[\s.,:;/=-]+$/g, '').replace(/\s+/g, ' ');

function podpola(b: Bib, numer: string): Podpole[] {
  for (const p of b.marc?.fields ?? []) {
    const x = p[numer];
    if (x && typeof x === 'object') return x.subfields ?? [];
  }
  return [];
}
const wez = (pp: Podpole[], kod: string) => {
  const x = pp.find((p) => typeof p[kod] === 'string');
  return x ? utnij(x[kod]) : '';
};

const RZYMSKIE: Record<string, number> = { i: 1, ii: 2, iii: 3, iv: 4, v: 5, vi: 6, vii: 7, viii: 8, ix: 9, x: 10 };
function numer(t: string): number | null {
  const s = norm(t).split(' ').at(-1) ?? '';
  return /^\d{1,3}$/.test(s) ? Number(s) : RZYMSKIE[s] ?? null;
}

/** "McKeown, Greg (1977- )" -> "Greg McKeown" */
function osoba(t: string): string | null {
  const [nazwisko, imie] = t.replace(/\([^)]*\).*$/, '').split(',').map((x) => x.replace(/[,;:/]/g, '').trim().replace(/(\p{L}{2,})\.$/u, '$1'));
  return nazwisko && imie ? `${imie} ${nazwisko}` : null;
}

export function czytajBib(b: Bib): RekordBN | null {
  const p245 = podpola(b, '245');
  let tytul = wez(p245, 'a');
  let podtytul = wez(p245, 'b') || wez(p245, 'p');
  let tom = numer(wez(p245, 'n'));
  if (!tytul) {
    const [glowny, ...reszta] = (b.title ?? '').split(' / ')[0].split(' : ');
    const cz = glowny.match(/^(.*?)\.\s*(?:t|cz|tom|część)\.?\s*(\d{1,3}|[IVX]+)\s*$/i);
    tytul = utnij(cz ? cz[1] : glowny);
    tom = cz ? numer(cz[2]) : null;
    podtytul = utnij(reszta.join(' : '));
  }
  if (!tytul) return null;
  const rok = Number((b.publicationYear ?? '').match(/\d{4}/)?.[0]) || null;
  return {
    tytul,
    podtytul: podtytul || null,
    tom,
    autor: osoba(wez(podpola(b, '100'), 'a') || (b.author ?? '')),
    rok,
    wydawca: wez(podpola(b, '260'), 'b') || wez(podpola(b, '264'), 'b') || null,
  };
}

/** 9788308035191 -> 8308035191. Starsze ksiazki biblioteka zna pod numerem 10-cyfrowym. */
export function isbn10(isbn: string): string | null {
  if (!isbn.startsWith('978')) return null;
  const c = isbn.slice(3, 12);
  const r = (11 - ([...c].reduce((a, z, i) => a + Number(z) * (10 - i), 0) % 11)) % 11;
  return c + (r === 10 ? 'X' : r);
}

async function zapytaj(numer: string): Promise<Bib | null> {
  const odp = await fetch(`${BN}?isbnIssn=${numer}&limit=1`, {
    signal: AbortSignal.timeout(8000),
    next: { revalidate: MIESIAC },
  });
  if (!odp.ok) throw new Error(`Biblioteka Narodowa HTTP ${odp.status}`);
  const { bibs } = (await odp.json()) as { bibs?: Bib[] };
  return bibs?.[0] ?? null;
}

/** Przy awarii katalogu rzuca wyjatek, zeby chwilowy blad nie zostal zapamietany jako 404. */
export async function zBiblioteki(isbn: string): Promise<RekordBN | null> {
  const stary = isbn10(isbn);
  const b = (await zapytaj(isbn)) ?? (stary ? await zapytaj(stary) : null);
  return b ? czytajBib(b) : null;
}

/** Inny rodzaj ksiazki o tym samym tytule, a nie inne wydanie. */
const INNA =
  /powiesc graficzna|komiks|pakiet|streszczen|opracowan|zeszyt|cwiczen|notatnik|kalendarz|filozofia|wer angielska|wersja angielska/;
const liczby = (t: string) =>
  (norm(t).match(/\b\d{1,3}\b/g) ?? []).map(Number).sort((a, b) => a - b).join();
const poczatek = (t: string) => norm(t.split(/[.:(]| albo | czyli /i)[0]);

/**
 * Wydanie tej samej ksiazki, ktore jest w sprzedazy. Pozycje musza byc
 * juz przefiltrowane do autora. W watpliwosci null: lepiej pokazac strone
 * ksiazki bez cen, niz zaprowadzic do innego tomu.
 */
export function innaEdycja(r: RekordBN, pozycje: Wydanie[]): Wydanie | null {
  const cel = norm(r.tytul);
  const pelny = `${r.tytul} ${r.podtytul ?? ''}`;
  const podtytul = norm(r.podtytul ?? '');
  // "Pomoc domowa : z ukrycia" to nie "Pomoc domowa". Gdy autor ma kilka ksiazek
  // zaczynajacych sie tak samo, sam poczatek tytulu nie wystarcza.
  const rodzenstwo =
    podtytul !== '' && pozycje.some((p) => norm(bezDopiskow(p.tytul)).startsWith(`${cel} `));
  const ocen = (p: Wydanie): number => {
    const t = norm(p.tytul);
    if (INNA.test(t) && !INNA.test(norm(pelny))) return 0;
    if (podtytul.length > 4 && ` ${t} `.includes(` ${cel} `) && ` ${t} `.includes(` ${podtytul} `)) return 3;
    if (rodzenstwo) return 0;
    const b = rozbierz(p.tytul);
    // Numer czesci w bibliotece i w ksiegarni musi sie zgadzac.
    if (r.tom !== null && b.tom !== r.tom) return 0;
    if (r.tom === null && b.tom !== null && !b.jawna) return 0;
    if (norm(b.dzielo) === cel || norm(b.dzielo) === norm(pelny)) return 2;
    if (b.tom !== null) return 0;
    return poczatek(p.tytul) === poczatek(r.tytul) && liczby(p.tytul) === liczby(pelny) ? 1 : 0;
  };
  return (
    pozycje
      .map((p) => ({ p, o: ocen(p) }))
      .filter((x) => x.o > 0 && x.p.ofert > 0)
      .sort((a, b) => b.o - a.o || b.p.ofert - a.p.ofert)[0]?.p ?? null
  );
}
