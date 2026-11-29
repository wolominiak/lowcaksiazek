/*
 * NOCNE ODSWIEZANIE CEN
 *
 *   npm run podgrzej -- --minut=50 --na-sekunde=1.5
 *
 * To jest rola, ktora w starej wersji serwisu pelnil "poziom zerowy".
 * Tamten komentarz mowil wprost: nie chodzilo o swiezosc danych
 * w bazie, tylko o to, zeby cache byl cieply i strona otwierala sie
 * bez czekania 600-2800 ms na odpowiedz partnera.
 *
 * U nas nikt nie czeka, bo dociaganie leci PO odpowiedzi. Ale pierwszy
 * odwiedzajacy widzi wtedy same oferty z feedow, a komplet dostaje
 * dopiero nastepny. Ten przebieg zamyka te luke z wyprzedzeniem.
 *
 * LIMIT TEMPA. Stara wersja zmierzyla przepustowosc API na okolo
 * 1,4 zapytania na sekunde i rozbila sie o to przy puli 4966 pozycji:
 * poziom zerowy odswiezal sie realnie co 48 godzin zamiast co godzine.
 * Dlatego tempo jest tu jawne i domyslnie ostrozne, a przebieg konczy
 * sie po zadanym czasie zamiast gonic cala liste.
 */
import { bazaSerwerowa } from '../lib/supabase';
import { dociagnijOferty } from '../lib/dociaganie';

const arg = new Map<string, string>();
for (const a of process.argv.slice(2)) {
  const [k, v] = a.replace(/^--/, '').split('=');
  arg.set(k, v ?? 'tak');
}

const minut = Number(arg.get('minut') ?? 50);
const naSekunde = Number(arg.get('na-sekunde') ?? 1.5);
const probny = arg.has('probny');

const odstepMs = Math.max(50, Math.round(1000 / Math.max(0.1, naSekunde)));
const koniec = Date.now() + minut * 60_000;

function czekaj(ms: number) {
  return new Promise((r) => setTimeout(r, ms));
}

type Pozycja = {
  id: number; slug: string; isbn: string | null; tytul: string;
  autor_tekst: string | null; bb_oid: string | null;
  api_sprawdzone: string | null; klikniete: string | null;
};

async function main() {
  const baza = bazaSerwerowa();

  console.log('ODSWIEZANIE CEN Z API BUY.BOX');
  console.log(`Budzet czasu : ${minut} min`);
  console.log(`Tempo        : ${naSekunde}/s (odstep ${odstepMs} ms)`);
  console.log(probny ? 'TRYB PROBNY - nic nie zapisuje' : 'Zapis wlaczony');
  console.log('-'.repeat(70));

  const { data, error } = await baza.rpc('kandydaci_do_odswiezenia', { p_ile: 5000 });
  if (error) {
    console.error('BLAD POBRANIA LISTY:', error.message);
    process.exit(1);
  }

  const lista = (data ?? []) as Pozycja[];
  console.log(`Do odswiezenia: ${lista.length} pozycji\n`);

  if (probny) {
    for (const k of lista.slice(0, 20)) {
      console.log(
        `  ${k.tytul.slice(0, 44).padEnd(46)}` +
        `${k.klikniete ? 'ogladana' : '        '}  ` +
        `${k.api_sprawdzone ? 'pytana ' + k.api_sprawdzone.slice(0, 16) : 'nigdy nie pytana'}`
      );
    }
    return;
  }

  let zrobione = 0;
  let zOfertami = 0;
  let dopisanych = 0;

  for (const k of lista) {
    if (Date.now() > koniec) {
      console.log('\nBudzet czasu wyczerpany - konczę.');
      break;
    }

    const start = Date.now();
    const ile = await dociagnijOferty(
      {
        id: k.id, isbn: k.isbn, tytul: k.tytul, autor: k.autor_tekst,
        bbOid: k.bb_oid, apiSprawdzone: k.api_sprawdzone, klikniete: k.klikniete,
      },
      true // na zadanie: przebieg nocny dziala takze przy wylaczonym dociaganiu
    );

    zrobione++;
    if (ile > 0) { zOfertami++; dopisanych += ile; }

    if (zrobione % 100 === 0) {
      const minutyZostalo = Math.max(0, Math.round((koniec - Date.now()) / 60000));
      console.log(
        `  ${zrobione}/${lista.length}  z ofertami: ${zOfertami}  ` +
        `dopisanych: ${dopisanych}  zostalo ${minutyZostalo} min`
      );
    }

    // Odstep liczony od POCZATKU zapytania: gdy API odpowiada wolno,
    // nie dokladamy do tego jeszcze pelnej przerwy.
    const uplynelo = Date.now() - start;
    if (uplynelo < odstepMs) await czekaj(odstepMs - uplynelo);
  }

  console.log('-'.repeat(70));
  console.log(`Odpytanych   : ${zrobione}`);
  console.log(`Z ofertami   : ${zOfertami}`);
  console.log(`Dopisanych   : ${dopisanych}`);
  console.log(`Odrzuconych  : ${zrobione - zOfertami} (API nie zna numeru albo zwrocilo cudzy produkt)`);
}

main().catch((e) => {
  console.error('BLAD:', e instanceof Error ? e.message : e);
  process.exit(1);
});
