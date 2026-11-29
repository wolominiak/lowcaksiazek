import { createClient } from '@supabase/supabase-js';

/**
 * Klient do czytania katalogu.
 *
 * Uzywa klucza publicznego, bo katalog jest publiczny, a RLS
 * przepuszcza na nim wylacznie SELECT. Zapis idzie osobna droga,
 * kluczem serwerowym, i tylko z crona oraz panelu.
 */
const url = process.env.NEXT_PUBLIC_SUPABASE_URL;
const klucz = process.env.NEXT_PUBLIC_SUPABASE_KLUCZ;

if (!url || !klucz) {
  throw new Error(
    'Brak NEXT_PUBLIC_SUPABASE_URL albo NEXT_PUBLIC_SUPABASE_KLUCZ. ' +
      'Ustaw je w zmiennych srodowiskowych projektu (patrz .env.example).'
  );
}

export const baza = createClient(url, klucz, {
  auth: { persistSession: false },
});

/**
 * Klient serwerowy - omija RLS. Wolno go tworzyc wylacznie w kodzie,
 * ktory nigdy nie trafia do przegladarki.
 */
export function bazaSerwerowa() {
  const kluczSerwerowy = process.env.SUPABASE_KLUCZ_SERWEROWY;
  if (!kluczSerwerowy) {
    throw new Error('Brak SUPABASE_KLUCZ_SERWEROWY.');
  }
  return createClient(url!, kluczSerwerowy, {
    auth: { persistSession: false },
  });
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
