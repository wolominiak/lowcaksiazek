/** TESTY SKANERA - bez bazy i bez aparatu.  npm run skan:test */
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { czytajBib, innaEdycja, isbn10 } from '../lib/biblioteka';
import { isbn13 } from '../lib/isbn';
import type { Wydanie } from '../lib/tytuly';

assert.equal(isbn13('978-83-773-1419-7'), '9788377314197');
assert.equal(isbn13('9788377314198'), null, 'zla cyfra kontrolna');
assert.equal(isbn13('5901234123457'), null, 'kod towaru, nie ksiazki');
assert.equal(isbn10('9788308035191'), '8308035191');

// Plik czytnika musi pasowac do wersji pakietu, inaczej iPhone nie zeskanuje nic.
const wersja = JSON.parse(readFileSync('node_modules/zxing-wasm/package.json', 'utf8')).version;
const plik = `public/skaner/zxing_reader-${wersja}.wasm`;
assert.ok(existsSync(plik), `brak ${plik} - skopiuj go z node_modules/zxing-wasm/dist/reader`);
assert.ok(readFileSync(plik).equals(readFileSync('node_modules/zxing-wasm/dist/reader/zxing_reader.wasm')));
assert.ok(readFileSync('lib/czytnik-kodow.ts', 'utf8').includes(`zxing_reader-${wersja}.wasm`));

const w = (slug: string, tytul: string, ofert = 10): Wydanie => ({ id: ofert, slug, tytul, autor_tekst: null, cena_min: 1, ofert });
const r = czytajBib({
  marc: { fields: [
    { '100': { subfields: [{ a: 'McFadden, Freida' }, { d: '(1980- )' }] } },
    { '245': { subfields: [{ a: 'Pomoc domowa :' }, { b: 'z ukrycia /' }] } },
  ] },
})!;
assert.equal(r.autor, 'Freida McFadden');
assert.equal(innaEdycja(r, [w('a', 'Pomoc domowa', 50), w('b', 'Pomoc domowa: Z ukrycia', 30)])?.slug, 'b');

console.log('WSZYSTKIE PRZESZLY');
