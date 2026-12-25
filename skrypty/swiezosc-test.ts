/** TESTY SWIEZOSCI CEN - bez sieci. npx tsx skrypty/swiezosc-test.ts */
import assert from 'node:assert/strict';
import { bezStarych, dzien, pora, staraCena } from '../lib/swiezosc';
import { pogrupuj, type OfertaWidok } from '../lib/oferty';
import { najnizszaCena } from '../lib/format';

const teraz = Date.parse('2026-12-25T12:00:00Z');
const temu = (h: number) => new Date(teraz - h * 3600_000).toISOString();

assert.equal(pora(null, null, teraz), true);
assert.equal(pora(temu(3), null, teraz), false);
assert.equal(pora(temu(3), temu(20), teraz), true, 'goraca po 2 godzinach');
assert.equal(pora(temu(3), temu(24 * 8), teraz), false, 'klikniecie sprzed 8 dni sie nie liczy');
assert.equal(pora(temu(25), null, teraz), true);
assert.equal(staraCena(temu(24 * 7), teraz), false);
assert.equal(staraCena(temu(24 * 9), teraz), true);
assert.equal(dzien('2026-11-29T19:43:15Z'), '29 listopada');

const o = (format: 'papier' | 'ebook', cena: number, dni: number, abonament = false) =>
  ({ format, cena, zebrano: temu(dni * 24), sklepy: { abonament } });
const lista = [o('papier', 20, 26), o('papier', 30, 0), o('ebook', 25, 26), o('ebook', 5, 0, true)];
assert.equal(najnizszaCena(bezStarych(lista, teraz)), 25, 'stary papier odpada, jedyny kupny ebook zostaje');
assert.deepEqual(bezStarych(lista, teraz).map((x) => x.cena), [30, 25, 5]);

const w = (id: number, sklep: string, cena: number, staraZ: string | null, abonament = false): OfertaWidok =>
  ({ id, format: 'papier', cena, url: '', sklep, logo: null, abonament, staraZ });
const [g] = pogrupuj([w(1, 'A', 20, '29 listopada'), w(2, 'A', 32, null), w(3, 'B', 30, null), w(4, 'C', 10, '29 listopada'), w(5, 'D', 1, null, true)]);
assert.deepEqual(g.oferty.map((x) => x.id), [3, 2, 4, 5]);
assert.equal(g.najtansza, 30);
console.log('WSZYSTKIE PRZESZLY');
