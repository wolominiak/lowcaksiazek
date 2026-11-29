import type { Metadata } from 'next';
import Link from 'next/link';
import { baza } from '@/lib/supabase';

export const revalidate = 86400;

export const metadata: Metadata = {
  title: 'Gatunki książek - przeglądaj i porównuj ceny',
  description:
    'Książki według gatunku: literatura piękna, kryminał, fantastyka, ' +
    'poradniki, dla dzieci i więcej. W każdym porównanie cen księgarń.',
  alternates: { canonical: '/kategorie' },
};

type Kategoria = { slug: string; nazwa: string; ksiazek: number };

export default async function Kategorie() {
  const { data, error } = await baza
    .from('kategorie')
    .select('slug, nazwa, ksiazek')
    // Tabela kategorii jest drzewem. Gatunki z feedow sa plaskie,
    // czyli siedza w korzeniach - tylko one maja wlasne strony.
    .is('rodzic_id', null)
    .order('ksiazek', { ascending: false })
    .order('nazwa')
    .limit(300);

  if (error) console.error('Kategorie:', error.message);
  const lista = (data ?? []) as Kategoria[];

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Gatunki</h1>
      <p className="mt-2 max-w-[62ch]" style={{ color: 'var(--tekst-slaby)' }}>
        Gatunki pochodzą wprost z działów księgarń, nie z naszego
        podziału. Największe na górze.
      </p>

      {lista.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Spis gatunków jest w przygotowaniu.
        </p>
      ) : (
        <ul className="mt-6 grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
          {lista.map((k) => (
            <li key={k.slug}>
              <Link
                href={`/kategoria/${k.slug}`}
                className="hover:underline underline-offset-4"
              >
                {k.nazwa}
              </Link>
              {k.ksiazek > 0 ? (
                <span className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
                  {' '}
                  {k.ksiazek}
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
