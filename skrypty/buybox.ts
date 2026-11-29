/*
 * PODGLAD ODPOWIEDZI BUY.BOX
 *
 *   npm run buybox -- --tytul="Chłopki" --autor="Kuciel-Frydryszak"
 *   npm run buybox -- --oid=123456
 *   npm run buybox -- --tytul="Wiedźmin" --surowo
 *
 * Po co: feedy daja katalog i ceny tych ksiegarni, ktore publikuja
 * pliki produktowe. API BUY.BOX zwraca oferty WSZYSTKICH ksiegarni,
 * ktore partner ma u siebie - takze tych bez feedu. Ten skrypt
 * pokazuje, kto naprawde wraca, zamiast zgadywac.
 */
import { zapytajBuybox, kluczSklepu, BUYBOX_ID } from '../lib/buybox';

const arg = new Map<string, string>();
for (const a of process.argv.slice(2)) {
  const [k, v] = a.replace(/^--/, '').split('=');
  arg.set(k, v ?? 'tak');
}

const tytul = arg.get('tytul') ?? '';
const autor = arg.get('autor') ?? '';
const oid = arg.get('oid') ?? '';
const isbn = (arg.get('isbn') ?? '').replace(/[^0-9Xx]/g, '').toUpperCase();

if (!tytul && !oid && !isbn) {
  console.error('Podaj --tytul="..." albo --oid=...');
  console.error('Przyklad: npm run buybox -- --tytul="Chłopki" --autor="Kuciel-Frydryszak"');
  process.exit(2);
}

function zl(n: number): string {
  const [c, g] = n.toFixed(2).split('.');
  return `${c.replace(/\B(?=(\d{3})+(?!\d))/g, ' ')},${g} zł`;
}

async function main() {
  /*
   * Kolejnosc jak w dociaganiu na stronie: oid, potem numer ISBN,
   * dopiero na koncu tytul z autorem.
   */
  const parametry: Record<string, string> = oid
    ? { oid, name: '', info: '' }
    : isbn
      ? { number: isbn }
      : { name: tytul, info: autor };

  // Identyfikator wypisany jawnie: gdy jest pusty albo inny niz
  // oczekiwany, widac to od razu, zamiast szukac bledu w tytule.
  console.log(`BUY.BOX, identyfikator wydawcy: ${BUYBOX_ID}`);
  console.log(
    oid ? `oid = ${oid}` : isbn ? `number = ${isbn}` : `name = "${tytul}"   info = "${autor}"`
  );
  console.log('─'.repeat(72));

  const oferty = await zapytajBuybox(parametry, 15000);

  if (oferty.length === 0) {
    console.log('Brak ofert. Mozliwe przyczyny: API nie zna tego tytulu,');
    console.log('zly klucz BUYBOX_ID, albo zapytanie zostalo odrzucone.');
    return;
  }

  oferty.sort((a, b) => a.cena - b.cena);

  console.log(
    'sklep'.padEnd(24) + 'format'.padEnd(12) + 'cena'.padStart(12) + '  uwagi'
  );
  console.log('─'.repeat(72));
  for (const o of oferty) {
    console.log(
      o.sklep.padEnd(24) +
        o.format.padEnd(12) +
        zl(o.cena).padStart(12) +
        (o.abonament ? `  abonament (przedrostek "${o.przedrostek}")` : '')
    );
  }

  console.log('─'.repeat(72));
  const sklepy = [...new Set(oferty.map((o) => kluczSklepu(o.sklep)))].sort();
  console.log(`Ofert: ${oferty.length}, ksiegarni: ${sklepy.length}`);
  console.log(`Klucze sklepow: ${sklepy.join(', ')}`);

  // Ktore z tych ksiegarni NIE maja u nas feedu - czyli co zyskujemy,
  // dociagajac oferty z API zamiast wylacznie z plikow produktowych.
  const { REJESTR } = await import('../lib/feedy');
  const zFeedow = new Set(
    Object.values(REJESTR).map((f) => kluczSklepu(f.sklep))
  );
  const tylkoApi = sklepy.filter((s) => !zFeedow.has(s));
  if (tylkoApi.length > 0) {
    console.log(`\nDOSTEPNE TYLKO Z API (bez feedu u nas): ${tylkoApi.join(', ')}`);
  } else {
    console.log('\nWszystkie te ksiegarnie mamy juz w feedach.');
  }

  if (arg.has('surowo')) {
    /*
     * SUROWA ODPOWIEDZ, nie nasze zmapowane oferty.
     *
     * Szukamy identyfikatora PRODUKTU (oid), ktory widget w panelu
     * pokazuje jako data-bb-oid. Punkt 6 dokumentacji nazywa go
     * jedynym pewnym sposobem wskazania wlasciwej pozycji, gdy API
     * myli produkty - ale nie wiemy, czy odpowiedz go niesie.
     * Dlatego wypisujemy WSZYSTKIE pola najwyzszego poziomu
     * i jeden wpis oferty w calosci, zamiast tego, co juz czytamy.
     */
    console.log('\n─── SUROWA ODPOWIEDZ, pola najwyzszego poziomu ───');
    const pytanie = new URLSearchParams(parametry);
    const adres = `https://buybox.click/${encodeURIComponent(BUYBOX_ID)}/buybox.json?${pytanie}`;
    const surowa = await (await fetch(adres, {
      headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
    })).json() as Record<string, unknown>;

    for (const [k, v] of Object.entries(surowa)) {
      if (k === 'data') {
        const wpisy = Object.entries(v as Record<string, unknown>);
        console.log(`data: ${wpisy.length} ofert, klucz pierwszej:`);
        console.log('  ' + (wpisy[0]?.[0] ?? '(brak)'));
        console.log('  pierwszy wpis w calosci:');
        console.log('  ' + JSON.stringify(wpisy[0]?.[1], null, 2).replace(/\n/g, '\n  '));
      } else {
        console.log(`${k}: ${JSON.stringify(v)}`);
      }
    }
  }
}

main().catch((e) => {
  console.error('BLAD:', e instanceof Error ? e.message : e);
  process.exit(1);
});
