/** TESTY OPISOW Z FEEDOW - bez sieci.  npm run opisy:test */
import assert from 'node:assert/strict';
import { REJESTR } from '../lib/feedy';
import { rekordyZTekstu } from '../lib/feed-czytnik';
import { isbn13, NAJDLUZSZY, oczyscOpis, opisZRekordu, ZRODLA_OPISOW } from '../lib/opisy';

const DLUGI = 'Warszawa, zima. Komisarz wraca do sprawy, której nikt nie chciał rozwiązać, i szybko żałuje.';

async function rekord(xml: string, klucz: string) {
  const f = REJESTR[klucz];
  return opisZRekordu((await rekordyZTekstu(xml, f.rekord ?? 'o'))[0], f);
}

async function main() {
  for (const z of ZRODLA_OPISOW) assert.ok(REJESTR[z], z);

  // HTML w CDATA
  let w = await rekord(`<offers><o><desc><![CDATA[<p style="x">${DLUGI}</p><p>Drugi&nbsp;akapit.</p><script>zly()</script>]]></desc><attrs><a name="EAN">9788367029797</a></attrs></o></offers>`, 'swiatksiazki-bb-ksiazka');
  assert.deepEqual(w, { isbn: '9788367029797', opis: `${DLUGI}\nDrugi akapit.`, znacznik: 'desc' });

  // HTML zakodowany encjami, podwojnie
  w = await rekord(`<offers><o><desc>&lt;b&gt;${DLUGI}&lt;/b&gt;&lt;br/&gt;Koniec &amp;amp; kropka.</desc><attrs><a name="ISBN">978-83-67029-79-7</a></attrs></o></offers>`, 'gandalf');
  assert.equal(w.opis, `${DLUGI}\nKoniec & kropka.`);

  // HTML jako prawdziwe elementy XML
  w = await rekord(`<offers><o><desc><p>${DLUGI}</p><p>Drugi.</p></desc><attrs><a name="ISBN">9788367029797</a></attrs></o></offers>`, 'dadada');
  assert.equal(w.opis, `${DLUGI}\nDrugi.`);

  // Publio: rekord <product>
  w = await rekord(`<products><product><isbns>9788367029797</isbns><description>${DLUGI}</description></product></products>`, 'publio');
  assert.equal(w.opis, DLUGI);
  assert.equal(w.isbn, '9788367029797');

  // Brak opisu i smieci
  w = await rekord(`<offers><o><name>X</name><attrs><a name="ISBN">9788367029797</a></attrs></o></offers>`, 'gandalf');
  assert.equal(w.opis, '');
  assert.equal(oczyscOpis('Brak opisu'), '');
  assert.equal(oczyscOpis('<p>  </p>'), '');
  assert.ok(!oczyscOpis(`${DLUGI} <img src=x onerror=alert(1)> https://sklep.pl/x`).match(/[<>]|http/));
  assert.ok(oczyscOpis('Zdanie testowe ma kropkę. '.repeat(400)).length <= NAJDLUZSZY);
  assert.match(oczyscOpis('Zdanie testowe ma kropkę. '.repeat(400)), /kropkę\.$/);
  assert.equal(oczyscOpis(`${DLUGI} Gdy 3 < 5, a 7 > 2, nic nie ginie.`), `${DLUGI} Gdy 3 < 5, a 7 > 2, nic nie ginie.`);

  // Znak zerowy i polowki par wywracaly caly zapis paczki (Virtualo)
  assert.equal(oczyscOpis(`${DLUGI}\u0000 A&#0;B \u0007C`), `${DLUGI} AB C`);
  assert.ok(oczyscOpis(`${DLUGI} \ud83d koniec`).isWellFormed());
  assert.ok(oczyscOpis('a'.repeat(NAJDLUZSZY - 1) + '\u{1F600}'.repeat(5)).isWellFormed());
  // Windows-1250 udajacy ISO-8859-2 (Ebookpoint)
  assert.equal(oczyscOpis(`${DLUGI} Lata 1882\u00961890, \u0084cytat\u0094.`), `${DLUGI} Lata 1882-1890, \u201ecytat\u201d.`);

  // Numery
  assert.equal(isbn13('8374805536'), '9788374805537');
  assert.equal(isbn13('9788367029798'), null);
  assert.equal(isbn13('5901234123457'), null);
  console.log('WSZYSTKIE PRZESZLY');
}

main().catch((e) => {
  console.error(e);
  process.exit(1);
});
