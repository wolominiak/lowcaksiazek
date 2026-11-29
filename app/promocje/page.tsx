import type { Metadata } from 'next';
import Link from 'next/link';
import { baza } from '@/lib/supabase';
import { PODPISY_FORMATOW, zlotowki } from '@/lib/format';
import type { Format } from '@/lib/supabase';

export const revalidate = 1800;

export const metadata: Metadata = {
  title: 'Promocje dnia - prawdziwe obniżki cen książek',
  description:
    'Książki, które dziś kosztują mniej niż przez ostatni tydzień. ' +
    'Porównanie z własną historią cen, nie z ceną katalogową.',
  alternates: { canonical: '/promocje' },
};

type Wiersz = {
  slug: string;
  tytul: string;
  autor_tekst: string | null;
  okladka_url: string | null;
  format: Format;
  cena_teraz: number;
  cena_tydzien: number;
  spadek_proc: number;
};

export default async function Promocje() {
  // Widok materializowany jest prywatny - czytamy go przez funkcje,
  // ktora ma twardy limit i nie pozwala klientowi na dowolne zapytania.
  const { data, error } = await baza.rpc('promocje_dnia', { ile: 60 });

  if (error) {
    console.error('Promocje dnia:', error.message);
  }

  const lista = (data ?? []) as unknown as Wiersz[];

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Promocje dnia</h1>
      <p className="mt-2 max-w-2xl" style={{ color: 'var(--tekst-slaby)' }}>
        Tylko prawdziwe obniżki: cena niższa niż najniższa z ostatnich
        siedmiu dni. Strzałka w dół pokazuje spadek w czasie, a nie
        różnicę między księgarniami.
      </p>

      {lista.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Dziś nic nie staniało poniżej ceny z ostatniego tygodnia.
        </p>
      ) : (
        <ul className="mt-6 grid gap-3 sm:grid-cols-2">
          {lista.map((w) => (
            <li
              key={`${w.slug}-${w.format}`}
              className="rounded-xl border p-4"
              style={{ borderColor: 'var(--ramka)', background: 'var(--karta)' }}
            >
              <Link href={`/ksiazka/${w.slug}`} className="tytul text-lg hover:underline">
                {w.tytul}
              </Link>
              {w.autor_tekst ? (
                <p className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
                  {w.autor_tekst}
                </p>
              ) : null}
              <div className="mt-2 flex items-baseline gap-3">
                <span className="text-xl font-bold" style={{ color: 'var(--color-zielen)' }}>
                  {zlotowki(w.cena_teraz)}
                </span>
                <span className="line-through text-sm" style={{ color: 'var(--tekst-slaby)' }}>
                  {zlotowki(w.cena_tydzien)}
                </span>
                <span className="text-sm font-semibold" style={{ color: 'var(--color-akcent)' }}>
                  &darr;{w.spadek_proc}%
                </span>
                <span className="text-xs" style={{ color: 'var(--tekst-slaby)' }}>
                  {PODPISY_FORMATOW[w.format]}
                </span>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
