import { revalidatePath } from 'next/cache';
import { bazaSerwerowa } from '@/lib/supabase';
import { dociagnijOferty } from '@/lib/dociaganie';

export const dynamic = 'force-dynamic';

/*
 * Bukoteka czyta te sama baze i prosi o swieze ceny z przegladarki
 * czytelnika. Termin (raz na dobe) pilnuje zajmij_do_odswiezenia.
 */
const ZAUFANE = new Set(['https://www.bukoteka.pl', 'https://bukoteka.pl']);

function json(dane: object, zadanie: Request, status = 200): Response {
  const skad = zadanie.headers.get('origin') ?? '';
  return Response.json(dane, {
    status,
    headers: { Vary: 'Origin', ...(ZAUFANE.has(skad) ? { 'Access-Control-Allow-Origin': skad } : {}) },
  });
}

/**
 * ODSWIEZENIE OFERT NA ZADANIE PRZEGLADARKI.
 *
 * Wywolywane przez stronę książki zaraz po jej wyświetleniu.
 * Czytelnik widzi od razu to, co mamy, a gdy przyjdą nowe oferty,
 * lista podmienia się sama.
 *
 * Stara wersja serwisu robiła to inaczej: pobierała ceny PRZED
 * pokazaniem strony, więc użytkownik czekał na odpowiedź partnera
 * 600-2800 ms patrząc na pustą przeglądarkę. Tutaj nie czeka nikt,
 * a efekt jest ten sam - komplet ofert przy pierwszym wejściu.
 */
export async function POST(
  zadanie: Request,
  { params }: { params: Promise<{ slug: string }> }
) {
  const { slug } = await params;

  try {
    const baza = bazaSerwerowa();

    const { data: ksiazka, error } = await baza
      .from('ksiazki')
      .select('id, isbn, tytul, autor_tekst, bb_oid, api_sprawdzone, klikniete')
      .eq('slug', slug)
      .maybeSingle();

    if (error || !ksiazka) {
      return json({ dopisanych: 0 }, zadanie, 404);
    }

    const k = ksiazka as {
      id: number; isbn: string | null; tytul: string;
      autor_tekst: string | null; bb_oid: string | null;
      api_sprawdzone: string | null; klikniete: string | null;
    };

    /*
     * Zajecie pozycji sprawdza termin I oznacza ja jednym poleceniem.
     * Dwie osoby wchodzace w tej samej sekundzie nie wysla przez to
     * dwoch zapytan do API o to samo.
     */
    const { data: wolne } = await baza.rpc('zajmij_do_odswiezenia', {
      p_ksiazka: k.id,
    });

    if (wolne !== true) {
      return json({ dopisanych: 0, powod: 'swieze' }, zadanie);
    }

    const dopisanych = await dociagnijOferty(
      {
        id: k.id, isbn: k.isbn, tytul: k.tytul, autor: k.autor_tekst,
        bbOid: k.bb_oid, apiSprawdzone: k.api_sprawdzone, klikniete: k.klikniete,
      },
      true
    );

    // Strona ma wlasny cache godzinny - bez tego czytelnik dostalby
    // z powrotem te sama wersje, mimo ze oferty juz sa w bazie.
    if (dopisanych > 0) {
      revalidatePath(`/ksiazka/${slug}`);
    }

    return json({ dopisanych }, zadanie);
  } catch (blad) {
    console.error('Odswiezenie na zadanie,', slug, '-', blad);
    return json({ dopisanych: 0 }, zadanie, 500);
  }
}
