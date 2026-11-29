import type { Metadata } from 'next';
import { Szukajka, Pusto } from '@/components/Szukajka';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { baza, type Ksiazka } from '@/lib/supabase';

export const metadata: Metadata = {
  title: 'Wyniki wyszukiwania',
  // Strony wynikow nie maja wartosci dla wyszukiwarek, a rozcienczaja
  // obraz serwisu w indeksie.
  robots: { index: false, follow: true },
};

export default async function Wyniki({
  searchParams,
}: {
  searchParams: Promise<{ q?: string }>;
}) {
  const { q } = await searchParams;
  const fraza = (q ?? '').trim();

  if (!fraza) {
    return (
      <div className="max-w-2xl py-8">
        <h1 className="tytul text-2xl font-bold mb-4">Czego szukasz?</h1>
        <Szukajka />
      </div>
    );
  }

  // Cale wyszukiwanie robi funkcja w bazie: wektor pelnotekstowy
  // z wagami plus trigramy na literowki. Aplikacja tylko wyswietla.
  const { data, error } = await baza.rpc('szukaj_ksiazki', {
    fraza,
    ile: 40,
  });

  const wyniki = (data ?? []) as Ksiazka[];

  return (
    <div className="py-4">
      <div className="max-w-2xl mb-8">
        <Szukajka wartosc={fraza} />
      </div>

      {error ? (
        <p style={{ color: 'var(--color-akcent)' }}>
          Wyszukiwarka chwilowo nie odpowiada. Spróbuj za moment.
        </p>
      ) : wyniki.length === 0 ? (
        <Pusto fraza={fraza} />
      ) : (
        <>
          <p className="mb-4 text-sm" style={{ color: 'var(--tekst-slaby)' }}>
            {wyniki.length === 40 ? 'Ponad 40' : wyniki.length}{' '}
            {wyniki.length === 1 ? 'wynik' : 'wyników'} dla &bdquo;{fraza}&rdquo;
          </p>
          <div className="grid gap-4 sm:grid-cols-2">
            {wyniki.map((k) => (
              <KartaKsiazki key={k.id} k={k} />
            ))}
          </div>
        </>
      )}
    </div>
  );
}
