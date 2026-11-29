import { baza } from '@/lib/supabase';
import { naglowkiXml, wpis, xml as esc } from '@/lib/mapa';

export const revalidate = 86400;

/** Strony stale, litery alfabetu i autorzy. */
export async function GET() {
  const [{ data: litery }, { data: autorzy }] = await Promise.all([
    baza.rpc('autorzy_litery'),
    baza
      .from('autorzy')
      .select('slug')
      // Autor z jedna ksiazka to zwykle pojedyncze wydanie albo blad
      // w danych zrodlowych. Takie strony tylko rozcienczaja serwis.
      .gte('ksiazek', 2)
      .order('ksiazek', { ascending: false })
      .limit(20000),
  ]);

  let x = '<?xml version="1.0" encoding="UTF-8"?>\n';
  x += '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n';

  x += wpis('/', 'daily', '1.0');
  x += wpis('/promocje', 'daily', '0.9');
  x += wpis('/bestsellery', 'daily', '0.9');
  x += wpis('/nowosci', 'daily', '0.9');
  x += wpis('/zapowiedzi', 'daily', '0.7');
  x += wpis('/autorzy', 'weekly', '0.8');
  x += wpis('/jak-to-dziala', 'monthly', '0.5');

  for (const l of (litery ?? []) as { litera: string }[]) {
    x += wpis(`/autorzy/${encodeURIComponent(l.litera.toLowerCase())}`, 'weekly', '0.6');
  }

  for (const a of (autorzy ?? []) as { slug: string }[]) {
    x += wpis(`/autor/${esc(a.slug)}`, 'weekly', '0.6');
  }

  x += '</urlset>\n';
  return new Response(x, { headers: naglowkiXml() });
}
