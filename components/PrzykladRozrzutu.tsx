import Link from 'next/link';
import { PODPISY_FORMATOW, zl } from '@/lib/format';
import type { Format } from '@/lib/supabase';

export type Przyklad = {
  slug: string;
  tytul: string;
  autor: string | null;
  wiele_sklepow: boolean;
  oferty: { format: Format; cena: number; sklep: string }[];
};

/**
 * Prawdziwy przyklad rozrzutu cen, pobierany z katalogu.
 *
 * To jest bohater strony glownej i jest to swiadomy wybor: serwis
 * obiecuje, ze pokaze roznice w cenie tej samej ksiazki, wiec niech
 * pokaze ja od razu, na prawdziwym tytule, zamiast obiecywac haslem.
 *
 * UCZCIWOSC TRESCI: podpis pod roznica zalezy od flagi wiele_sklepow.
 * Dzis w bazie jest jedna ksiegarnia, wiec rozrzut bierze sie wylacznie
 * z formatu (ebook kontra audiobook) i tak jest podpisany. Nazwanie
 * tego "roznica miedzy ksiegarniami" byloby klamstwem, ktore uzytkownik
 * wychwyci przy pierwszym kliknieciu. Po wgraniu pozostalych feedow
 * flaga zmieni sie sama i podpis tez.
 */
export function PrzykladRozrzutu({ p }: { p: Przyklad }) {
  if (p.oferty.length < 2) return null;

  const ceny = p.oferty.map((o) => o.cena);
  const najtansza = Math.min(...ceny);
  const roznica = Math.max(...ceny) - najtansza;

  const dzis = new Intl.DateTimeFormat('pl-PL', {
    day: 'numeric',
    month: 'long',
  }).format(new Date());

  return (
    <figure className="panel p-5 sm:p-6">
      <figcaption className="text-sm" style={{ color: 'var(--tekst-2)' }}>
        Przykład z katalogu, {dzis}
      </figcaption>

      <Link href={`/ksiazka/${p.slug}`} className="group mt-3 block">
        <span className="display block text-xl font-semibold leading-snug group-hover:underline underline-offset-4 decoration-2">
          {p.tytul}
        </span>
        {p.autor ? (
          <span className="mt-0.5 block text-sm" style={{ color: 'var(--tekst-2)' }}>
            {p.autor}
          </span>
        ) : null}
      </Link>

      <table className="mt-5 w-full">
        <caption className="sr-only">
          Ceny tego tytułu {p.wiele_sklepow ? 'w różnych księgarniach' : 'w różnych formatach'}
        </caption>
        <tbody>
          {p.oferty.map((o, i) => (
            <tr key={`${o.format}-${o.sklep}-${i}`}>
              <th scope="row" className="py-1.5 text-left font-medium">
                {PODPISY_FORMATOW[o.format]}
              </th>
              <td className="py-1.5 text-sm" style={{ color: 'var(--tekst-2)' }}>
                {o.sklep}
              </td>
              <td className="py-1.5 text-right">
                <span
                  className={`kwota inline-block text-lg font-semibold ${
                    o.cena === najtansza ? 'naklejka px-2' : ''
                  }`}
                >
                  {zl(o.cena)}
                </span>
              </td>
            </tr>
          ))}
        </tbody>
      </table>

      <p
        className="mt-4 flex items-baseline justify-between border-t pt-3 text-sm"
        style={{ borderColor: 'var(--linia)' }}
      >
        <span style={{ color: 'var(--tekst-2)' }}>
          {p.wiele_sklepow ? 'Różnica między księgarniami' : 'Różnica między formatami'}
        </span>
        <span className="kwota font-semibold" style={{ color: 'var(--taniej)' }}>
          {zl(roznica)}
        </span>
      </p>
    </figure>
  );
}
