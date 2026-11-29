/**
 * TESTY ODPORNOSCI IMPORTU - bez sieci.
 *
 *   npx tsx skrypty/import-test.ts
 *
 * Sprawdzaja jedna rzecz: czy import odroznia blad, ktory za chwile
 * minie, od bledu, ktory nie minie nigdy. Od tego zalezy, czy
 * dziesieciominutowy przebieg przezyje mrugniecie bazy, czy zginie
 * tuz przed koncem.
 *
 * Powod powstania: Supabase stoi za Cloudflare i przy obciazeniu
 * oddaje STRONE HTML z bledem 520 zamiast odpowiedzi API. Import
 * TaniejKsiazki padl na zapisie do tabeli przejsciowej po tym, jak
 * sparsowal juz pol feedu, a komunikat w logu to byl caly dokument
 * HTML.
 *
 * Rownie wazne sa przypadki NEGATYWNE. Limit instrukcji nie moze byc
 * uznany za przejsciowy, bo jego obsluga to zmniejszenie porcji,
 * a nie ponawianie tej samej. A blad w rodzaju "brak wiersza
 * w tabeli sklepy" ponawiany w kolko tylko ukrylby prawdziwa
 * przyczyne.
 */
import { toLimitCzasu, toPrzejsciowy } from '../lib/ponawianie';

const STRONA_520 = `<!DOCTYPE html>
<html><head><title>supabase.co | 520: Web server is returning an unknown error</title></head>
<body><h1>Web server is returning an unknown error<span class="code-label">Error code 520</span></h1></body></html>`;

let bledow = 0;

function sprawdz(opis: string, tekst: string, oczPrzejsciowy: boolean, oczLimit: boolean) {
  const p = toPrzejsciowy(tekst);
  const l = toLimitCzasu(tekst);
  const ok = p === oczPrzejsciowy && l === oczLimit;
  if (!ok) bledow++;
  console.log(
    `${ok ? '[OK]  ' : '[BLAD]'} ${opis.padEnd(44)}` +
    (ok ? '' : `  przejsciowy=${p} (oczekiwane ${oczPrzejsciowy}), limit=${l} (oczekiwane ${oczLimit})`)
  );
}

console.log('BLEDY PRZEJSCIOWE - ponawiamy\n');
sprawdz('strona 520 z Cloudflare zamiast odpowiedzi', STRONA_520, true, false);
sprawdz('fetch failed', 'TypeError: fetch failed', true, false);
sprawdz('Bad Gateway', 'Error POSTing to endpoint: Bad Gateway', true, false);
sprawdz('zerwane polaczenie', 'Connection terminated due to timeout', true, false);
sprawdz('502 od posrednika', 'Request failed with status 502', true, false);

console.log('\nBLEDY, KTORYCH NIE WOLNO PONAWIAC\n');
sprawdz('limit instrukcji - zmniejszamy porcje', 'canceling statement due to statement timeout', false, true);
sprawdz('brak sklepu - blad nasz, nie sieci', 'Brak wiersza w tabeli sklepy dla: Empik', false, false);
sprawdz('zly typ danych', 'invalid input syntax for type smallint', false, false);
sprawdz('naruszenie klucza', 'duplicate key value violates unique constraint', false, false);

console.log('\n' + '='.repeat(58));
console.log(bledow === 0 ? 'WSZYSTKIE PRZESZLY' : `BLEDOW: ${bledow}`);
process.exit(bledow === 0 ? 0 : 1);
