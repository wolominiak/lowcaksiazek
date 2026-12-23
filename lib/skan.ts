import { baza } from './supabase';
import { innaEdycja, zBiblioteki } from './biblioteka';
import { kluczOsoby, norm, osoby } from './isbn';
import type { Wydanie } from './tytuly';

export type Ksiazeczka = { slug: string; tytul: string; autor: string | null; cena: number | null };
export type WynikSkanu =
  | { stan: 'jest'; ksiazka: Ksiazeczka }
  | { stan: 'inne'; tytul: string; autor: string | null; wydanie: Ksiazeczka }
  | { stan: 'brak'; tytul: string | null; autor: string | null };

const POLA = 'id, slug, tytul, autor_tekst, cena_min, ofert';
const zWydania = (k: Wydanie): Ksiazeczka =>
  ({ slug: k.slug, tytul: k.tytul, autor: k.autor_tekst, cena: k.cena_min });

function dane<T>(w: { data: unknown; error: { message: string } | null }): T {
  if (w.error) throw new Error(w.error.message);
  return (w.data ?? []) as T;
}

/** Co wiemy o ksiazce z tym kodem: katalog, scalone wydania, na koncu Biblioteka Narodowa. */
export async function znajdzPoKodzie(isbn: string): Promise<WynikSkanu> {
  const [k] = dane<Wydanie[]>(
    await baza.from('ksiazki').select(POLA).eq('isbn', isbn).neq('isbn', '')
      .not('towar', 'is', true).order('ofert', { ascending: false }).limit(1)
  );
  if (k && k.ofert > 0) return { stan: 'jest', ksiazka: zWydania(k) };

  const [n] = dane<{ ksiazki: Wydanie | null }[]>(
    await baza.from('ksiazka_numery').select(`ksiazki(${POLA})`).eq('numer', isbn).limit(1)
  );
  if (n?.ksiazki && n.ksiazki.ofert > 0) return { stan: 'jest', ksiazka: zWydania(n.ksiazki) };

  // Katalog biblioteki to dodatek: jego awaria nie moze zepsuc skanera.
  const r = await zBiblioteki(isbn).catch((e) => {
    console.error('Skaner, Biblioteka Narodowa:', e instanceof Error ? e.message : e);
    return null;
  });
  const tytul = r ? `${r.tytul}${r.tom ? `. Tom ${r.tom}` : ''}` : k?.tytul ?? null;
  const autor = r?.autor ?? k?.autor_tekst ?? null;
  if (r?.autor) {
    const slowa = norm(r.autor).split(' ').filter(Boolean);
    const lista = dane<Wydanie[]>(
      await baza.from('ksiazki').select(POLA)
        .filter('szukaj', 'fts(simple)', slowa.map((s) => `${s}:C`).join('&'))
        .gt('ofert', 0).not('towar', 'is', true).order('ofert', { ascending: false }).limit(1000)
    ).filter((p) => osoby(p.autor_tekst).some((a) => kluczOsoby(a) === kluczOsoby(r.autor!)));
    const inne = innaEdycja(r, lista);
    if (inne) return { stan: 'inne', tytul: tytul!, autor, wydanie: zWydania(inne) };
  }
  if (!tytul) console.warn(`SKAN_BRAK ${isbn}`);
  return { stan: 'brak', tytul, autor };
}
