import { createClient } from '@supabase/supabase-js';

/**
 * Klient do czytania katalogu.
 *
 * WAZNE: ten modul NIE rzuca wyjatkiem przy braku konfiguracji.
 *
 * Wczesniej rzucal - i efekt byl taki, ze brak jednej zmiennej
 * srodowiskowej wywracal KAZDA strone serwisu komunikatem
 * "A server error occurred", bez wskazania przyczyny. Blad w jednym
 * miejscu nie moze kasowac calej aplikacji; ma byc widoczny
 * i nazwany po imieniu. Stan konfiguracji sprawdzisz pod /stan.
 */
const url = process.env.NEXT_PUBLIC_SUPABASE_URL ?? '';
const klucz = process.env.NEXT_PUBLIC_SUPABASE_KLUCZ ?? '';

export const brakiKonfiguracji: string[] = [
  ...(url ? [] : ['NEXT_PUBLIC_SUPABASE_URL']),
  ...(klucz ? [] : ['NEXT_PUBLIC_SUPABASE_KLUCZ']),
];

export const konfiguracjaOk = brakiKonfiguracji.length === 0;

if (!konfiguracjaOk) {
  console.error(
    'Brak zmiennych srodowiskowych: ' + brakiKonfiguracji.join(', ') +
      '. Serwis dziala, ale zadne dane sie nie zaladuja. Sprawdz /stan.'
  );
}

/*
 * Adres zastepczy, gdy konfiguracji brak. Klient powstaje, wiec
 * strony sie renderuja, a zapytania zwracaja blad, ktory trafia
 * do dziennika z nazwa brakujacej zmiennej.
 */
export const baza = createClient(
  url || 'https://brak-konfiguracji.invalid',
  klucz || 'brak',
  { auth: { persistSession: false } }
);

/** Klient serwerowy - omija RLS. Tylko w kodzie, ktory nie idzie do przegladarki. */
export function bazaSerwerowa() {
  const kluczSerwerowy = process.env.SUPABASE_KLUCZ_SERWEROWY;
  if (!url || !kluczSerwerowy) {
    throw new Error(
      'Brak NEXT_PUBLIC_SUPABASE_URL albo SUPABASE_KLUCZ_SERWEROWY.'
    );
  }
  return createClient(url, kluczSerwerowy, { auth: { persistSession: false } });
}

export type Format = 'papier' | 'ebook' | 'audiobook' | 'uzywana';

export type Ksiazka = {
  id: number;
  slug: string;
  tytul: string;
  podtytul: string | null;
  autor_tekst: string | null;
  okladka_url: string | null;
  cena_min: number | null;
  ofert: number;
  formaty: Format[] | null;
};
