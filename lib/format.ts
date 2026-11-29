import type { Format } from './supabase';

/**
 * Podpisy formatow.
 *
 * "Gielda" zamiast "Uzywane": Allegro sprzedaje nowe i uzywane pod tym
 * samym typem, a BUY.BOX nie podaje stanu egzemplarza. Podpis mowiacy
 * o zrodle jest uczciwszy niz zgadywanie stanu.
 */
export const PODPISY_FORMATOW: Record<Format, string> = {
  papier: 'Papier',
  ebook: 'Ebook',
  audiobook: 'Audiobook',
  uzywana: 'Giełda',
};

/** Slugi formatow w adresach - zostaja z poprzedniej wersji serwisu. */
export const SLUGI_FORMATOW: Record<string, Format> = {
  papier: 'papier',
  ebooki: 'ebook',
  audiobooki: 'audiobook',
};

/**
 * 24.9 -> "24,90 zł"
 *
 * Wlasna implementacja zamiast Intl.NumberFormat, bo Intl wstawia
 * waska spacje nierozdzielajaca przed "zl", a stare tytuly stron
 * w indeksie Google maja zwykla spacje. Przy odtwarzaniu metadanych
 * jeden do jednego takie drobiazgi maja znaczenie.
 */
export function zl(kwota: number | null | undefined): string {
  if (kwota === null || kwota === undefined) return '';
  const [calosc, grosze] = kwota.toFixed(2).split('.');
  const zTysiacami = calosc.replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return `${zTysiacami},${grosze} zł`;
}

/** Odmiana: 1 oferta, 3 oferty, 27 ofert */
export function odmianaOfert(n: number): string {
  const d = n % 10;
  const s = n % 100;
  if (n === 1) return 'oferta';
  if (d >= 2 && d <= 4 && !(s >= 12 && s <= 14)) return 'oferty';
  return 'ofert';
}

type ZCena = { cena: number; format: Format };

/**
 * Najnizsza cena - Z POMINIECIEM egzemplarzy uzywanych.
 *
 * "Najtaniej" w naglowku i w wynikach Google ma dotyczyc nowej
 * ksiazki. Wliczanie antykwarycznych obnizaloby te liczbe do poziomu,
 * ktorego nie da sie uzyskac kupujac nowa - a to dokladnie ten rodzaj
 * obietnicy, ktory kosztuje zaufanie po kliknieciu.
 *
 * Gdy NIE MA nic poza uzywanymi, bierzemy je: lepiej pokazac cene
 * niz nic.
 */
export function najnizszaCena(oferty: ZCena[]): number | null {
  const nowe = oferty.filter((o) => o.format !== 'uzywana');
  const pula = nowe.length > 0 ? nowe : oferty;
  if (pula.length === 0) return null;
  return pula.reduce((min, o) => (o.cena < min ? o.cena : min), pula[0].cena);
}

/** Najwyzsza cena sposrod wszystkich formatow, uzywane wliczone. */
export function najwyzszaCena(oferty: ZCena[]): number | null {
  if (oferty.length === 0) return null;
  return oferty.reduce((max, o) => (o.cena > max ? o.cena : max), oferty[0].cena);
}

/** Zachowane dla zgodnosci ze starszym kodem widokow. */
export const zlotowki = zl;
