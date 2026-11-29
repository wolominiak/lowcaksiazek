import { SaxesParser } from 'saxes';
import type { Wezel } from './feedy';

/**
 * Strumieniowy czytnik feedow.
 *
 * Feedy maja po 100-200 MB, wiec wczytanie calosci do pamieci nie
 * wchodzi w gre. Parser idzie znak po znaku i buduje drzewo WYLACZNIE
 * dla biezacego rekordu - po oddaniu go wywolujacemu drzewo jest
 * porzucane. Pamiec zajeta przez jeden rekord, nie przez caly plik.
 */
/**
 * Rozpoznanie kodowania z deklaracji XML.
 *
 * NIE wszystkie feedy sa w UTF-8. Ebookpoint podaje ISO-8859-2
 * i bez tego kazdy polski znak zamienial sie w znak zastepczy:
 * "Pi<?> pestek pomara<?>czy" zamiast "Piec pestek pomaranczy".
 * Taki tekst trafilby do katalogu i do adresow stron.
 */
function rozpoznajKodowanie(pierwszeBajty: Uint8Array): string {
  // Deklaracja jest w ASCII niezaleznie od kodowania reszty pliku.
  const poczatek = new TextDecoder('latin1').decode(pierwszeBajty.slice(0, 200));
  const m = poczatek.match(/encoding\s*=\s*["']([\w-]+)["']/i);
  if (!m) return 'utf-8';

  const nazwa = m[1].toLowerCase();
  try {
    new TextDecoder(nazwa);
    return nazwa;
  } catch {
    console.error(`  nieznane kodowanie "${nazwa}", czytam jako UTF-8`);
    return 'utf-8';
  }
}

export async function* czytajRekordy(
  strumien: AsyncIterable<Uint8Array> | ReadableStream<Uint8Array>,
  nazwaRekordu: string
): AsyncGenerator<Wezel> {
  const parser = new SaxesParser({ fragment: false });
  let dekoder: TextDecoder | null = null;

  let stos: Wezel[] = [];
  let zebrane: Wezel[] = [];
  let wRekordzie = false;

  parser.on('opentag', (tag) => {
    if (!wRekordzie && tag.name !== nazwaRekordu) return;

    if (!wRekordzie && tag.name === nazwaRekordu) {
      wRekordzie = true;
      stos = [];
    }

    const atrybuty: Record<string, string> = {};
    for (const [k, v] of Object.entries(tag.attributes)) {
      atrybuty[k] = typeof v === 'string' ? v : String(v);
    }

    const wezel: Wezel = { nazwa: tag.name, atrybuty, tekst: '', dzieci: [] };
    if (stos.length > 0) stos[stos.length - 1].dzieci.push(wezel);
    stos.push(wezel);
  });

  parser.on('text', (t) => {
    if (stos.length > 0) stos[stos.length - 1].tekst += t;
  });

  parser.on('cdata', (t) => {
    if (stos.length > 0) stos[stos.length - 1].tekst += t;
  });

  parser.on('closetag', (tag) => {
    if (!wRekordzie) return;
    const zamkniety = stos.pop();
    if (stos.length === 0 && tag.name === nazwaRekordu && zamkniety) {
      wRekordzie = false;
      zebrane.push(zamkniety);
    }
  });

  // Blad w jednym rekordzie nie moze przerwac calego importu - feedy
  // sklepowe potrafia miec pojedyncze znaki spoza deklarowanego
  // kodowania. Zapisujemy i idziemy dalej.
  parser.on('error', (e) => {
    console.error('  blad XML:', e.message);
  });

  const czesci =
    Symbol.asyncIterator in Object(strumien)
      ? (strumien as AsyncIterable<Uint8Array>)
      : streamDoIteratora(strumien as ReadableStream<Uint8Array>);

  for await (const czesc of czesci) {
    if (!dekoder) {
      const kodowanie = rozpoznajKodowanie(czesc);
      dekoder = new TextDecoder(kodowanie);
      if (kodowanie !== 'utf-8') {
        console.error(`  kodowanie feedu: ${kodowanie}`);
      }
    }
    parser.write(dekoder.decode(czesc, { stream: true }));
    if (zebrane.length) {
      for (const r of zebrane) yield r;
      zebrane = [];
    }
  }

  parser.close();
  for (const r of zebrane) yield r;
}

async function* streamDoIteratora(s: ReadableStream<Uint8Array>): AsyncIterable<Uint8Array> {
  const czytnik = s.getReader();
  try {
    for (;;) {
      const { done, value } = await czytnik.read();
      if (done) break;
      if (value) yield value;
    }
  } finally {
    czytnik.releaseLock();
  }
}

/** Pomocnicze: parsowanie XML z tekstu. Uzywane w testach. */
export async function rekordyZTekstu(xml: string, nazwaRekordu: string): Promise<Wezel[]> {
  const bajty = new TextEncoder().encode(xml);
  async function* jeden() {
    yield bajty;
  }
  const wynik: Wezel[] = [];
  for await (const r of czytajRekordy(jeden(), nazwaRekordu)) wynik.push(r);
  return wynik;
}
