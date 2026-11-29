import { baza } from '@/lib/supabase';
import { NA_PLIK, naglowkiXml } from '@/lib/mapa';

export const revalidate = 86400;

/*
 * XML sklada baza i zwraca go jako JEDEN wiersz.
 *
 * Wczesniej ta trasa pobierala 20 000 wierszy i budowala XML tutaj.
 * PostgREST ma ustawiony limit 1000 wierszy na odpowiedz, a obciecie
 * nie jest dla niego bledem - wiec kazda czesc mapy podawala rowno
 * 1000 adresow i nic tego nie zglaszalo. Razem 12 038 adresow przy
 * 201 103 pozycjach: Google widzial 6% serwisu.
 *
 * Jeden wiersz znosi ten limit raz na zawsze, takze dla przyszlych
 * czesci, i przesyla mniej danych niz 20 000 obiektow JSON.
 */
export async function GET(
  _zadanie: Request,
  kontekst: { params: Promise<{ n: string }> }
) {
  const { n } = await kontekst.params;
  const czesc = Math.max(1, Number(n) || 1);

  const { data, error } = await baza.rpc('mapa_ksiazki_xml', {
    p_czesc: czesc,
    p_na_plik: NA_PLIK,
  });

  /*
   * Przy bledzie nie podajemy pustej mapy. Pusty, poprawny plik mowi
   * Google "tych stron nie ma", a to przy zyjacej domenie wypisuje
   * adresy z indeksu. Blad HTTP mowi "wroc pozniej".
   */
  if (error) {
    return new Response(`<!-- ${error.message} -->`, {
      status: 503,
      headers: { 'Content-Type': 'application/xml; charset=utf-8' },
    });
  }

  const wiersze = (data as string | null) ?? '';

  const x =
    '<?xml version="1.0" encoding="UTF-8"?>\n' +
    '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
    (wiersze ? wiersze + '\n' : '') +
    '</urlset>\n';

  return new Response(x, { headers: naglowkiXml() });
}
