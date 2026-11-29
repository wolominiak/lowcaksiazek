import { revalidatePath } from 'next/cache';
import { bazaSerwerowa } from '@/lib/supabase';
import { dociagnijOferty } from '@/lib/dociaganie';

export const dynamic = 'force-dynamic';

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
  _zadanie: Request,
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
      return Response.json({ dopisanych: 0 }, { status: 404 });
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
      return Response.json({ dopisanych: 0, powod: 'swieze' });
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

    return Response.json({ dopisanych });
  } catch (blad) {
    console.error('Odswiezenie na zadanie,', slug, '-', blad);
    return Response.json({ dopisanych: 0 }, { status: 500 });
  }
}
