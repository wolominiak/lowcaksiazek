/**
 * POBIERANIE I PODGLAD FEEDOW KSIEGARN
 *
 *   npx tsx skrypty/feed.ts --lista
 *   npx tsx skrypty/feed.ts --zrodlo=taniaksiazka --ile=10
 *   npx tsx skrypty/feed.ts --wszystkie --ile=3
 *   npx tsx skrypty/feed.ts --zrodlo=audioteka --odrzucone=5
 *
 * DOMYSLNIE NIC NIE ZAPISUJE. Sluzy do sprawdzenia, czy feed odpowiada
 * i czy parser rozumie jego uklad, zanim cokolwiek trafi do katalogu.
 * Przy 136 tys. pozycji to roznica miedzy wylapaniem bledu na jednej
 * ksiazce a zasmieceniem calego katalogu.
 *
 * Feedy maja po 100-200 MB, wiec czytamy strumieniowo i przerywamy
 * po --ile rekordach, nie pobierajac reszty pliku.
 */

import { REJESTR, zRekordu, zbierzPola, type Oferta, type Wezel } from '../lib/feedy';
import { czytajRekordy } from '../lib/feed-czytnik';
import { dziecko } from '../lib/feedy';

const argumenty = new Map<string, string>();
for (const a of process.argv.slice(2)) {
  const [k, v] = a.replace(/^--/, '').split('=');
  argumenty.set(k, v ?? '1');
}

function kropki(s: string, n: number): string {
  if (s.length <= n) return s.padEnd(n);
  return s.slice(0, n - 1) + '…';
}

async function jedenFeed(klucz: string, ile: number): Promise<void> {
  const f = REJESTR[klucz];
  console.log('\n' + '='.repeat(74));
  console.log(`${klucz}  (${f.sklep})`);
  console.log(f.url);
  console.log('='.repeat(74));

  const start = Date.now();
  let odpowiedz: Response;
  try {
    odpowiedz = await fetch(f.url, {
      headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
      signal: AbortSignal.timeout(60_000),
    });
  } catch (e) {
    console.log('BLAD POBIERANIA:', e instanceof Error ? e.message : String(e));
    return;
  }

  if (!odpowiedz.ok) {
    console.log(`BLAD HTTP ${odpowiedz.status} ${odpowiedz.statusText}`);
    return;
  }
  if (!odpowiedz.body) {
    console.log('BLAD: pusta odpowiedz');
    return;
  }

  const rozmiar = odpowiedz.headers.get('content-length');
  if (rozmiar) {
    console.log(`Rozmiar pliku: ${(Number(rozmiar) / 1048576).toFixed(1)} MB`);
  }
  console.log(`Odpowiedz po ${Date.now() - start} ms\n`);

  const stat = {
    przejrzanych: 0,
    ofert: 0,
    po_isbn: 0,
    po_tytule: 0,
    bez_ceny: 0,
    bez_identyfikacji: 0,
    nie_ksiazka: 0,
  };
  const przyklady: Oferta[] = [];
  const odrzucone: Wezel[] = [];
  const ileOdrzuconych = Number(argumenty.get('odrzucone') ?? 0);

  /*
   * TRYB KATEGORII.
   *
   * Feed TaniaKsiazka zawiera caly asortyment sklepu - po pierwszym
   * imporcie w katalogu wyladowalo 11 535 puzzli, brelokow i kubkow,
   * kazdy z wlasna strona ksiazki. Odsianie ich po tytule to
   * zgadywanie; kategoria podana przez sklep jest faktem.
   *
   * Ten tryb przechodzi przez feed i zlicza kategorie, zamiast
   * pokazywac kilka przykladowych ofert. Na tej podstawie da sie
   * napisac filtr, ktory nie wpuszcza smieci do bazy, zamiast
   * sprzatac je po fakcie.
   */
  const ileKategorii = Number(argumenty.get('kategorie') ?? 0);
  const kategorie = new Map<string, { ile: number; przyklad: string; prefiks: string }>();

  for await (const rekord of czytajRekordy(odpowiedz.body, f.rekord ?? 'o')) {
    stat.przejrzanych++;
    const { oferta, powod } = zRekordu(rekord, f, klucz);
    if (oferta) {
      stat.ofert++;
      if (oferta.sposob === 'isbn') stat.po_isbn++;
      else stat.po_tytule++;
      if (przyklady.length < ile) przyklady.push(oferta);
    } else if (powod) {
      stat[powod]++;
      if (odrzucone.length < ileOdrzuconych) odrzucone.push(rekord);
    }
    if (ileKategorii > 0) {
      const nazwa =
        dziecko(rekord, 'cat')?.tekst.trim() ||
        zbierzPola(rekord)['Kategoria']?.trim() ||
        '(brak kategorii)';
      const wpis = kategorie.get(nazwa);
      if (wpis) {
        wpis.ile++;
      } else {
        kategorie.set(nazwa, {
          ile: 1,
          przyklad: (dziecko(rekord, 'name')?.tekst ?? '').slice(0, 44),
          prefiks: (oferta?.isbn ?? '').slice(0, 3) || '-',
        });
      }
      if (stat.przejrzanych >= ileKategorii) break;
      continue;
    }

    if (stat.przejrzanych >= ile * 5 && przyklady.length >= ile) break;
  }

  if (ileKategorii > 0) {
    const lista = [...kategorie.entries()].sort((a, b) => b[1].ile - a[1].ile);
    console.log(`KATEGORIE W PIERWSZYCH ${stat.przejrzanych} REKORDACH`);
    console.log('-'.repeat(118));
    /*
     * Szeroka kolumna na kategorie jest tu konieczna.
     *
     * Przy 30 znakach "Ksiazki / Dla dzieci / Zabawki drewniane"
     * urywalo sie na "Ksiazki / Dla dzieci /" - czyli gubilo
     * dokladnie ten czlon, dla ktorego sie w to patrzy. To po nim
     * poznajemy zabawke stojaca w dziale ksiazkowym.
     */
    console.log(kropki('ile', 8) + kropki('nr', 5) + kropki('kategoria', 62) + 'przyklad');
    console.log('-'.repeat(118));
    for (const [nazwa, w] of lista.slice(0, 80)) {
      console.log(
        kropki(String(w.ile), 8) + kropki(w.prefiks, 5) +
        kropki(nazwa, 62) + kropki(w.przyklad, 40)
      );
    }
    console.log('-'.repeat(118));
    console.log(`roznych kategorii: ${lista.length}`);
    console.log('Kolumna "nr" to pierwsze trzy cyfry numeru: 978/979 = ksiazka.');
    return;
  }

  if (przyklady.length === 0) {
    console.log('>>> ZERO OFERT. Parser nie rozumie ukladu tego feedu albo');
    console.log('>>> feed zmienil strukture. Sprawdz mapowanie w lib/feedy.ts.');
  } else {
    console.log(
      kropki('ISBN', 15) + kropki('JAK', 6) + kropki('FORMAT', 11) +
      kropki('CENA', 10) + kropki('TYTUL', 22) + 'AUTOR'
    );
    console.log('-'.repeat(74));
    for (const o of przyklady) {
      console.log(
        kropki(o.isbn || '-', 15) +
        kropki(o.sposob === 'isbn' ? 'isbn' : 'tyt+a', 6) +
        kropki(o.format, 11) +
        kropki(o.cena.toFixed(2) + ' zl', 10) +
        kropki(o.tytul || '(brak)', 22) +
        kropki(o.autor || '(brak)', 20)
      );
    }
  }

  console.log();
  console.log(`przejrzanych rekordow     : ${stat.przejrzanych}`);
  console.log(`ofert poprawnych          : ${stat.ofert}`);
  console.log(`  - laczone po ISBN       : ${stat.po_isbn}`);
  console.log(`  - po tytule i autorze   : ${stat.po_tytule}`);
  console.log(`odrzucone bez ceny        : ${stat.bez_ceny}`);
  console.log(`odrzucone bez identyfikacji: ${stat.bez_identyfikacji}  (brak numeru ORAZ brak tytulu lub autora)`);
  console.log(`odrzucone jako nie-ksiazki : ${stat.nie_ksiazka}  (dzial sklepu: muzyka, film, zabawki)`);

  /*
   * Podglad odrzuconych.
   *
   * Gdy feed gubi polowe rekordow, nie zgadujemy, w ktorym polu
   * siedzi numer - pokazujemy, jakie pola ten rekord W OGOLE ma.
   * Wtedy poprawka mapowania jest faktem, a nie przypuszczeniem.
   */
  if (odrzucone.length > 0) {
    console.log('\n--- ODRZUCONE: co te rekordy maja w srodku ---');
    for (const [nr, rekord] of odrzucone.entries()) {
      const pola = zbierzPola(rekord);
      console.log(`\n[${nr + 1}] ${dziecko(rekord, 'name')?.tekst.slice(0, 60) ?? '(bez nazwy)'}`);
      const atrybuty = Object.keys(rekord.atrybuty);
      console.log('    atrybuty <o>  : ' + (atrybuty.join(', ') || '(brak)'));
      const dzieci = [...new Set(rekord.dzieci.map((d) => d.nazwa))];
      console.log('    znaczniki     : ' + (dzieci.join(', ') || '(brak)'));
      const nazwyPol = Object.keys(pola);
      console.log('    pola <a name> : ' + (nazwyPol.join(', ') || '(brak)'));
      for (const nazwa of nazwyPol) {
        if (/isbn|ean|kod|id|nr|numer|index|sku/i.test(nazwa)) {
          console.log(`      -> ${nazwa} = "${pola[nazwa]}"`);
        }
      }
      for (const nazwa of atrybuty) {
        if (/isbn|ean|kod|id|nr|numer|index|sku/i.test(nazwa)) {
          console.log(`      -> atrybut ${nazwa} = "${rekord.atrybuty[nazwa]}"`);
        }
      }
    }
    console.log();
  }

  const bezTytulu = przyklady.filter((o) => !o.tytul).length;
  const bezAutora = przyklady.filter((o) => !o.autor).length;
  if (bezTytulu > 0) {
    console.log(`>>> UWAGA: ${bezTytulu} z ${przyklady.length} bez tytulu - sprawdz mapowanie`);
  }
  if (bezAutora > 0 && f.autor !== 'brak') {
    console.log(`>>> UWAGA: ${bezAutora} z ${przyklady.length} bez autora - sprawdz mapowanie`);
  }
}

async function main() {
  const ile = Math.max(1, Math.min(100, Number(argumenty.get('ile') ?? 10)));

  if (argumenty.has('lista')) {
    console.log('ZRODLA FEEDOW\n');
    for (const [klucz, f] of Object.entries(REJESTR)) {
      console.log(`  ${klucz.padEnd(22)} ${f.sklep.padEnd(18)} ${f.format}`);
    }
    console.log(`\nRazem: ${Object.keys(REJESTR).length} feedow`);
    return;
  }

  const wybrane = argumenty.has('wszystkie')
    ? Object.keys(REJESTR)
    : [argumenty.get('zrodlo') ?? ''];

  for (const klucz of wybrane) {
    if (!REJESTR[klucz]) {
      console.log(`Nieznane zrodlo: "${klucz}"`);
      console.log('Lista dostepnych: npx tsx skrypty/feed.ts --lista');
      process.exitCode = 1;
      return;
    }
  }

  for (const klucz of wybrane) {
    await jedenFeed(klucz, ile);
  }
}

main();
