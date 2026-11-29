/**
 * TESTY LINKOW PARTNERSKICH - bez sieci.
 *
 *   npx tsx skrypty/buybox-test.ts
 *
 * Sprawdzaja dwie rzeczy: dopasowanie nazw sklepow miedzy feedem
 * a odpowiedzia partnera oraz zabezpieczenie przed otwartym
 * przekierowaniem. To drugie jest wazniejsze niz prowizja: bez niego
 * kazdy moglby uzyc naszej domeny do podszywania sie w phishingu.
 */

import { celDozwolony, kluczSklepu } from '../lib/buybox';

let bledow = 0;

function sprawdz(opis: string, mam: unknown, oczekiwane: unknown) {
  const ok = mam === oczekiwane;
  if (!ok) bledow++;
  console.log(`${ok ? '[OK]  ' : '[BLAD]'} ${opis}` + (ok ? '' : `  mam ${JSON.stringify(mam)}`));
}

console.log('NAZWY SKLEPOW - feed kontra odpowiedz partnera\n');
sprawdz('swiatksiazki.pl = Świat Książki',
  kluczSklepu('swiatksiazki.pl'), kluczSklepu('Świat Książki'));
sprawdz('Woblink.com = woblink',
  kluczSklepu('Woblink.com'), kluczSklepu('woblink'));
sprawdz('audioteka.com = Audioteka',
  kluczSklepu('audioteka.com'), kluczSklepu('Audioteka'));
sprawdz('TaniaKsiazka.pl = Tania Książka',
  kluczSklepu('TaniaKsiazka.pl'), kluczSklepu('Tania Książka'));
sprawdz('rozne sklepy daja rozne klucze',
  kluczSklepu('Empik') === kluczSklepu('Woblink'), false);

console.log('\nCEL PRZEKIEROWANIA - przyjmujemy WYLACZNIE buybox.click\n');
sprawdz('zwykly link partnerski',
  celDozwolony('https://buybox.click/21555/x?y=1'), true);
sprawdz('poddomena partnera',
  celDozwolony('https://go.buybox.click/abc'), true);
sprawdz('sklep wprost - ODRZUCONY',
  celDozwolony('https://woblink.com/ksiazka/1'), false);
sprawdz('obca domena - ODRZUCONA',
  celDozwolony('https://zly.example/phishing'), false);
sprawdz('podszywanie sie nazwa domeny - ODRZUCONE',
  celDozwolony('https://buybox.click.zly.example/x'), false);
sprawdz('buybox.click jako sciezka, nie host - ODRZUCONE',
  celDozwolony('https://zly.example/buybox.click'), false);
sprawdz('http zamiast https - ODRZUCONE',
  celDozwolony('http://buybox.click/21555/x'), false);
sprawdz('smieci zamiast adresu - ODRZUCONE',
  celDozwolony('nie-adres'), false);
sprawdz('pusty adres - ODRZUCONY',
  celDozwolony(''), false);

console.log('\n' + '='.repeat(58));
console.log(bledow === 0 ? 'WSZYSTKIE PRZESZLY' : `BLEDOW: ${bledow}`);
process.exit(bledow === 0 ? 0 : 1);
