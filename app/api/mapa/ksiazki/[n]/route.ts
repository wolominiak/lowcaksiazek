import { baza } from '@/lib/supabase';
import { NA_PLIK, naglowkiXml, wpis, xml as esc } from '@/lib/mapa';

export const revalidate = 86400;

export async function GET(
  _zadanie: Request,
  kontekst: { params: Promise<{ n: string }> }
) {
  const { n } = await kontekst.params;
  const czesc = Math.max(1, Number(n) || 1);
  const od = (czesc - 1) * NA_PLIK;

  const { data } = await baza
    .from('ksiazki')
    .select('slug, zaktualizowano')
    .eq('indeksowalna', true)
    .order('id')
    .range(od, od + NA_PLIK - 1);

  const ksiazki = (data ?? []) as { slug: string; zaktualizowano: string }[];

  let x = '<?xml version="1.0" encoding="UTF-8"?>\n';
  x += '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n';
  for (const k of ksiazki) {
    x += `  <url><loc>https://lowcaksiazek.pl/ksiazka/${esc(k.slug)}</loc>` +
         `<changefreq>weekly</changefreq></url>\n`;
  }
  x += '</urlset>\n';

  return new Response(x, { headers: naglowkiXml() });
}
