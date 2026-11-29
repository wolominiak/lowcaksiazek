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

export function zlotowki(kwota: number | null | undefined): string {
  if (kwota === null || kwota === undefined) return '';
  return new Intl.NumberFormat('pl-PL', {
    style: 'currency',
    currency: 'PLN',
    minimumFractionDigits: 2,
  }).format(kwota);
}
