import { baza } from '@/lib/supabase';
import { naglowkiXml, wpis } from '@/lib/mapa';

export const revalidate = 86400;

/** Strony stale, litery alfabetu i autorzy. */
export async function GET() {
  /*
   * Autorow sklada baza, jednym wierszem.
   *
   * Pobieranie ich tutaj dawalo rowno 1000 pozycji z 9 502 - limit
   * wierszy PostgREST obcina odpowiedz bez bledu. Litery zostaja po
   * tej stronie, bo jest ich kilkadziesiat i zaden limit im nie grozi.
   */
  const [{ data: litery }, { data: autorzy, error: bladAutorow }, { data: spisy }] =
    await Promise.all([
      baza.rpc('autorzy_litery'),
      baza.rpc('mapa_autorzy_xml', { p_min_ksiazek: 2 }),
      baza.rpc('mapa_spisy_xml'),
    ]);

  if (bladAutorow) {
    return new Response(`<!-- ${bladAutorow.message} -->`, {
      status: 503,
      headers: { 'Content-Type': 'application/xml; charset=utf-8' },
    });
  }

  let x = '<?xml version="1.0" encoding="UTF-8"?>\n';
  x += '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n';

  x += wpis('/', 'daily', '1.0');
  x += wpis('/promocje', 'daily', '0.9');
  x += wpis('/bestsellery', 'daily', '0.9');
  x += wpis('/nowosci', 'daily', '0.9');
  x += wpis('/zapowiedzi', 'daily', '0.7');
  x += wpis('/autorzy', 'weekly', '0.8');
  x += wpis('/wydawnictwa', 'weekly', '0.7');
  x += wpis('/kategorie', 'weekly', '0.8');
  x += wpis('/skanuj', 'monthly', '0.6');
  x += wpis('/jak-to-dziala', 'monthly', '0.5');

  for (const l of (litery ?? []) as { litera: string }[]) {
    x += wpis(`/autorzy/${encodeURIComponent(l.litera.toLowerCase())}`, 'weekly', '0.6');
  }

  // Wydawnictwa i gatunki - jeden wiersz z bazy, jak autorzy.
  const spisyXml = (spisy as string | null) ?? '';
  if (spisyXml) x += spisyXml + '\n';

  const wiersze = (autorzy as string | null) ?? '';
  if (wiersze) x += wiersze + '\n';

  x += '</urlset>\n';
  return new Response(x, { headers: naglowkiXml() });
}
