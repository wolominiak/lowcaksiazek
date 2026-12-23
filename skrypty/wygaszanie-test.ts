/** TESTY WYGASZANIA OFERT - bez bazy.  npm run wygaszanie:test */
import assert from 'node:assert/strict';
import { coWygasic } from '../lib/wygaszanie';

const start = new Date('2026-12-23T03:00:00Z');
const dni = (od: string) => Math.round((start.getTime() - Date.parse(od)) / 86_400_000);

// Pelny plik: gasnie wszystko, czego nie potwierdzil ten przebieg
let d = coWygasic(74_000, 73_000, start);
assert.equal(d.pelny, true);
assert.equal(d.od, '2026-12-23T02:59:00.000Z');

// Gandalf z 23.12.2026: 88 tys. ze 157 tys.
d = coWygasic(157_485, 88_095, start);
assert.equal(d.pelny, false);
assert.equal(dni(d.od), 45);

// Dokladnie na progu i tuz pod nim
assert.equal(coWygasic(1000, 800, start).pelny, true);
assert.equal(coWygasic(1000, 799, start).pelny, false);

// Pierwszy import zrodla
assert.equal(coWygasic(0, 5000, start).pelny, true);
// Nieznana liczba potwierdzonych nie moze niczego skasowac
assert.equal(dni(coWygasic(1000, 0, start).od), 45);
// Swiadome wymuszenie
assert.equal(coWygasic(1000, 100, start, true).pelny, true);

console.log('WSZYSTKIE PRZESZLY');
