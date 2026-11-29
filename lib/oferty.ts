import type { Format } from './supabase';

/**
 * Logika grupowania ofert.
 *
 * Celowo W OSOBNYM module, nie razem z komponentem zakladek.
 * Komponent ma dyrektywe 'use client', a w App Routerze KAZDY eksport
 * z modulu klienckiego staje sie dla serwera odnosnikiem, a nie
 * prawdziwa funkcja. Wywolanie takiej funkcji w komponencie
 * serwerowym konczy sie wyjatkiem dopiero w czasie dzialania -
 * budowanie tego nie wychwyci, bo strona ksiazki renderuje sie
 * na zadanie.
 */

export type OfertaWidok = {
  id: number;
  format: Format;
  cena: number;
  url: string;
  sklep: string;
  logo: string | null;
  abonament: boolean;
};

export type Grupa = {
  format: Format;
  oferty: OfertaWidok[];
  najtansza: number;
};

/**
 * Kolejnosc zakladek - stala, niezalezna od cen.
 *
 * Pierwsza dostepna otwiera sie domyslnie, czyli zwykle papier.
 * Kusi, zeby otwierac te z najnizsza cena, ale wtedy uzytkownik
 * szukajacy ksiazki papierowej trafia na audiobook i musi sie cofac.
 * Kolejnosc stala jest przewidywalna.
 */
export const KOLEJNOSC_FORMATOW: Format[] = ['papier', 'ebook', 'audiobook', 'uzywana'];

export function pogrupuj(oferty: OfertaWidok[]): Grupa[] {
  const grupy: Grupa[] = [];
  for (const format of KOLEJNOSC_FORMATOW) {
    const lista = oferty
      .filter((o) => o.format === format)
      .sort((a, b) => a.cena - b.cena);
    if (lista.length === 0) continue;
    grupy.push({ format, oferty: lista, najtansza: lista[0].cena });
  }
  return grupy;
}
