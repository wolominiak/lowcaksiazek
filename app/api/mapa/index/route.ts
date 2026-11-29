import { baza } from '@/lib/supabase';
import { BAZOWY, NA_PLIK, naglowkiXml } from '@/lib/mapa';

export const revalidate = 600;

/** Plik nadrzedny: wskazuje pozostale czesci mapy. */
export async function GET() {
  const { count } = await baza
    .from('ksiazki')
    .select('id', { count: 'exact', head: true })
    .eq('indeksowalna', true);

  const czesci = Math.max(1, Math.ceil((count ?? 0) / NA_PLIK));

  let xml = '<?xml version="1.0" encoding="UTF-8"?>\n';
  xml += '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n';
  /*
   * lastmod przy kazdej czesci. Bez niego Google nie ma sygnalu,
   * ze plik sie zmienil, i odklada ponowne pobranie - a przy
   * rosnacym katalogu kazda zwloka to tysiace stron, ktorych
   * wyszukiwarka nie widzi.
   */
  const dzis = new Date().toISOString().slice(0, 10);

  xml += `  <sitemap><loc>${BAZOWY}/sitemap-strony.xml</loc>` +
         `<lastmod>${dzis}</lastmod></sitemap>\n`;
  for (let n = 1; n <= czesci; n++) {
    xml += `  <sitemap><loc>${BAZOWY}/sitemap-ksiazki-${n}.xml</loc>` +
           `<lastmod>${dzis}</lastmod></sitemap>\n`;
  }
  xml += '</sitemapindex>\n';

  // Plik nadrzedny: krotki cache, bo to on mowi, ile jest czesci.
  return new Response(xml, { headers: naglowkiXml(600) });
}
