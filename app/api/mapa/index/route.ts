import { baza } from '@/lib/supabase';
import { BAZOWY, NA_PLIK, naglowkiXml } from '@/lib/mapa';

export const revalidate = 600;

type Czesc = { czesc: number; ile: number; zmieniono: string | null };

/** Plik nadrzedny: wskazuje pozostale czesci mapy. */
export async function GET() {
  const { data, error } = await baza.rpc('mapa_czesci', { p_na_plik: NA_PLIK });
  const czesci = (data ?? []) as Czesc[];

  /*
   * Pusta lista czesci to zawsze awaria, nigdy prawda - katalog ma
   * 200 tysiecy pozycji. Plik nadrzedny z jedna czescia powiedzialby
   * Google, ze reszta serwisu zniknela, i wypisalby ja z indeksu.
   *
   * Tak wlasnie prawie sie stalo: mapa_czesci dostala uprawnienie dla
   * authenticated i service_role, a strona laczy sie kluczem
   * publicznym, czyli jako anon. Zapytanie wracalo puste bez bledu
   * widocznego w aplikacji.
   */
  if (error || czesci.length === 0) {
    return new Response(`<!-- ${error?.message ?? 'brak czesci mapy'} -->`, {
      status: 503,
      headers: { 'Content-Type': 'application/xml; charset=utf-8' },
    });
  }

  let xml = '<?xml version="1.0" encoding="UTF-8"?>\n';
  xml += '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n';

  /*
   * lastmod bierzemy z danych, nie z zegara.
   *
   * Pierwsza wersja wstawiala dzisiejsza date przy kazdej czesci, przy
   * kazdym zadaniu. To mowi Google, ze wszystko zmienilo sie dzis,
   * takze gdy nic sie nie zmienilo - a wtedy lastmod przestaje byc
   * sygnalem i wyszukiwarka zaczyna go ignorowac. Przy rosnacym
   * katalogu to jedyna informacja, ze warto pobrac plik ponownie.
   */
  const najswiezsza = czesci
    .map((c) => c.zmieniono)
    .filter((d): d is string => !!d)
    .sort()
    .at(-1);

  xml += `  <sitemap><loc>${BAZOWY}/sitemap-strony.xml</loc>` +
         (najswiezsza ? `<lastmod>${najswiezsza.slice(0, 10)}</lastmod>` : '') +
         '</sitemap>\n';

  for (const c of czesci) {
    xml += `  <sitemap><loc>${BAZOWY}/sitemap-ksiazki-${c.czesc}.xml</loc>` +
           (c.zmieniono ? `<lastmod>${c.zmieniono.slice(0, 10)}</lastmod>` : '') +
           '</sitemap>\n';
  }
  xml += '</sitemapindex>\n';

  // Plik nadrzedny: krotki cache, bo to on mowi, ile jest czesci.
  return new Response(xml, { headers: naglowkiXml(600) });
}
