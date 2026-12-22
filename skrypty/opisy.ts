/**
 * OPISY KSIAZEK Z FEEDOW DO TABELI "opisy"
 *
 *   npm run opisy -- --zrodlo=wszystkie --probny
 *   npm run opisy -- --zrodlo=gandalf
 *
 * --probny        liczy, ile opisow pasuje do katalogu, nic nie zapisuje
 * --harmonogram   nic nie robi, dopoki ktos nie zapisal opisow recznie
 */
import { REJESTR } from '../lib/feedy';
import { czytajRekordy } from '../lib/feed-czytnik';
import { opisZRekordu, ZRODLA_OPISOW } from '../lib/opisy';
import { zPonawianiem } from '../lib/ponawianie';
import { bazaSerwerowa } from '../lib/supabase';

const arg = new Map(
  process.argv.slice(2).map((a) => {
    const [k, v] = a.replace(/^--/, '').split('=');
    return [k, v ?? '1'] as const;
  })
);
const PROBNY = arg.has('probny');
const PARTIA = 200;
const CISZA_MS = 180_000;

type Wynik = { rekordow: number; zIsbn: number; zOpisem: number; pasuje: number; zapisane: number; znaczniki: string };

async function jedno(klucz: string): Promise<Wynik> {
  const f = REJESTR[klucz];
  const baza = bazaSerwerowa();
  const stat = { rekordow: 0, zIsbn: 0, zOpisem: 0, pasuje: 0, zapisane: 0 };
  const znaczniki = new Map<string, number>();
  // Ten sam ISBN wraca w feedzie po kilka razy; drugi raz nie wysylamy.
  const widziane = new Map<string, number>();
  let bufor: { isbn: string; opis: string }[] = [];
  let przyklad = '';

  async function wyslij() {
    if (bufor.length === 0) return;
    const paczka = bufor;
    bufor = [];
    const blad = await zPonawianiem('opisy', 6, async () => {
      const { data, error } = await baza.rpc('zapisz_opisy', { p_zrodlo: klucz, p_opisy: paczka, p_probny: PROBNY });
      if (error) return error.message;
      const w = (data ?? [])[0] as { w_katalogu: number; zapisane: number } | undefined;
      stat.pasuje += w?.w_katalogu ?? 0;
      stat.zapisane += w?.zapisane ?? 0;
      return null;
    });
    if (blad) throw new Error(`zapis: ${blad}`);
  }

  const sterownik = new AbortController();
  let czujka = setTimeout(() => sterownik.abort(), CISZA_MS);
  try {
    const odp = await fetch(f.url, {
      headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
      signal: sterownik.signal,
    });
    if (!odp.ok || !odp.body) throw new Error(`HTTP ${odp.status}`);
    const strumien = odp.body.pipeThrough(
      new TransformStream<Uint8Array, Uint8Array>({
        transform(porcja, kolejka) {
          clearTimeout(czujka);
          czujka = setTimeout(() => sterownik.abort(), CISZA_MS);
          kolejka.enqueue(porcja);
        },
      })
    );

    for await (const rekord of czytajRekordy(strumien, f.rekord ?? 'o')) {
      stat.rekordow++;
      if (stat.rekordow % 100_000 === 0) console.log(`  ${stat.rekordow} rekordow, opisow ${stat.zOpisem}`);
      const { isbn, opis, znacznik } = opisZRekordu(rekord, f);
      if (!isbn) continue;
      stat.zIsbn++;
      if (!opis) continue;
      znaczniki.set(znacznik, (znaczniki.get(znacznik) ?? 0) + 1);
      if ((widziane.get(isbn) ?? 0) >= opis.length) continue;
      if (!widziane.has(isbn)) stat.zOpisem++;
      widziane.set(isbn, opis.length);
      if (!przyklad) przyklad = `${isbn}: ${opis.slice(0, 200)}`;
      bufor.push({ isbn, opis });
      if (bufor.length >= PARTIA) await wyslij();
    }
    await wyslij();
  } finally {
    clearTimeout(czujka);
  }
  if (przyklad) console.log(`  przyklad: ${przyklad.replace(/\n/g, ' / ')}`);
  return { ...stat, znaczniki: [...znaczniki].map(([n, i]) => `${n} ${i}`).join(', ') || 'brak' };
}

async function main() {
  const zadane = arg.get('zrodlo') ?? 'wszystkie';
  const zrodla: readonly string[] = zadane === 'wszystkie' ? ZRODLA_OPISOW : [zadane];
  for (const z of zrodla) {
    if (!REJESTR[z]) {
      console.error(`Nieznane zrodlo: "${z}"`);
      process.exit(1);
    }
  }

  if (arg.has('harmonogram')) {
    const { count, error } = await bazaSerwerowa().from('opisy').select('isbn', { count: 'exact', head: true });
    if (error) throw new Error(error.message);
    if (!count) {
      console.log('Tabela opisow jest pusta: pierwszy zapis uruchom recznie z zakladki Actions.');
      return;
    }
  }

  console.log(PROBNY ? 'TRYB PROBNY - nic nie zostanie zapisane' : 'TRYB ZAPISU');
  const tabela: Record<string, unknown>[] = [];
  let bledow = 0;
  for (const z of zrodla) {
    console.log(`\n=== ${z}`);
    const start = Date.now();
    try {
      const w = await jedno(z);
      tabela.push({
        zrodlo: z, rekordow: w.rekordow, 'z ISBN': w.zIsbn, 'roznych opisow': w.zOpisem,
        'pasuje do katalogu': w.pasuje, zapisane: w.zapisane, znaczniki: w.znaczniki,
        minut: Math.round((Date.now() - start) / 6000) / 10,
      });
    } catch (e) {
      // Jedna ksiegarnia bez odpowiedzi nie zatrzymuje pozostalych.
      bledow++;
      console.error(`BLAD ${z}:`, e instanceof Error ? e.message : e);
      tabela.push({ zrodlo: z, znaczniki: 'BLAD' });
    }
  }

  console.log('\nPODSUMOWANIE');
  console.table(tabela);
  if (PROBNY) console.log('Tryb probny - nic nie zapisano.');
  if (bledow > 0) process.exit(1);
}

main().catch((e) => {
  console.error('BLAD:', e instanceof Error ? e.message : e);
  process.exit(1);
});
