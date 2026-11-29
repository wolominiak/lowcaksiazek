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
import { adresOkladki, hostDozwolony } from '../lib/okladki';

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

console.log('\nPOSREDNIK OKLADEK - tylko serwery okladek ksiegarn\n');
/*
 * Ta sama klasa problemu co przekierowanie wyzej. Trasa, ktora pobiera
 * dowolny adres podany w zapytaniu, jest otwartym posrednikiem: da sie
 * przez nia pukac do adresow wewnetrznych chmury albo przepuszczac
 * cudzy ruch na nasz rachunek.
 */
sprawdz('serwer okladek TaniejKsiazki',
  hostDozwolony('https://cf-tk.statiki.pl/images/a.jpg'), true);
sprawdz('serwer okladek Publio',
  hostDozwolony('https://publio.pl/files/product/medium/a.webp'), true);
sprawdz('obca domena - ODRZUCONA',
  hostDozwolony('https://zly.example/obrazek.jpg'), false);
sprawdz('adres wewnetrzny chmury - ODRZUCONY',
  hostDozwolony('https://169.254.169.254/latest/meta-data/'), false);
sprawdz('localhost - ODRZUCONY',
  hostDozwolony('http://localhost:3000/'), false);
sprawdz('podszywanie sie nazwa hosta - ODRZUCONE',
  hostDozwolony('https://publio.pl.zly.example/a.jpg'), false);
sprawdz('http zamiast https - ODRZUCONE',
  hostDozwolony('http://publio.pl/a.jpg'), false);
sprawdz('smieci zamiast adresu - ODRZUCONE',
  hostDozwolony('nie-adres'), false);

sprawdz('znany host idzie przez nasza trase',
  adresOkladki('https://publio.pl/a.webp'),
  '/api/okladka?a=' + encodeURIComponent('https://publio.pl/a.webp'));
/*
 * Nowy feed doklada nowy serwer okladek. Taki adres ma chodzic po
 * staremu - wolniej, ale chodzic. Zniknieta okladka byloby gorsza
 * od wolnej.
 */
sprawdz('nieznany host zostaje bez zmiany',
  adresOkladki('https://nowy-sklep.example/a.jpg'),
  'https://nowy-sklep.example/a.jpg');
sprawdz('brak okladki zostaje brakiem',
  adresOkladki(null), null);

console.log('\n' + '='.repeat(58));
console.log(bledow === 0 ? 'WSZYSTKIE PRZESZLY' : `BLEDOW: ${bledow}`);
process.exit(bledow === 0 ? 0 : 1);
