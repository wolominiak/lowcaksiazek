'use client';

import { usePathname } from 'next/navigation';
import { Szukajka } from './Szukajka';

/**
 * Wyszukiwarka w naglowku - wszedzie POZA strona glowna.
 *
 * Na stronie glownej wyszukiwarka jest bohaterem sekcji otwierajacej
 * i ma tam byc duza. Druga, mniejsza, tuz nad nia wygladala jak blad
 * skladania strony, a nie jak wybor.
 */
export function SzukajkaNaglowka() {
  if (usePathname() === '/') return null;
  return <Szukajka />;
}
