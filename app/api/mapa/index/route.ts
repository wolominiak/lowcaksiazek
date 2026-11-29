import { baza } from '@/lib/supabase';
import { BAZOWY, NA_PLIK, naglowkiXml } from '@/lib/mapa';

export const revalidate = 3600;

/** Plik nadrzedny: wskazuje pozostale czesci mapy. */
export async function GET() {
  const { count } = await baza
    .from('ksiazki')
    .select('id', { count: 'exact', head: true })
    .eq('indeksowalna', true);

  const czesci = Math.max(1, Math.ceil((count ?? 0) / NA_PLIK));

  let xml = '<?xml version="1.0" encoding="UTF-8"?>\n';
  xml += '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n';
  xml += `  <sitemap><loc>${BAZOWY}/sitemap-strony.xml</loc></sitemap>\n`;
  for (let n = 1; n <= czesci; n++) {
    xml += `  <sitemap><loc>${BAZOWY}/sitemap-ksiazki-${n}.xml</loc></sitemap>\n`;
  }
  xml += '</sitemapindex>\n';

  return new Response(xml, { headers: naglowkiXml() });
}
