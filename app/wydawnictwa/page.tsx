import type { Metadata } from 'next';
import Link from 'next/link';
import { baza } from '@/lib/supabase';

export const revalidate = 3600;

export const metadata: Metadata = {
  title: 'Wydawnictwa - książki i ceny',
  description:
    'Spis wydawnictw, których książki są w porównywarce. Przejdź do ' +
    'wydawcy i porównaj ceny jego tytułów w księgarniach.',
  alternates: { canonical: '/wydawnictwa' },
};

type Wydawca = { slug: string; nazwa: string; ksiazek: number };

export default async function Wydawnictwa() {
  const { data, error } = await baza
    .from('wydawnictwa')
    .select('slug, nazwa, ksiazek')
    // Wydawca bez ani jednego widocznego tytulu to martwy odnosnik.
    .gt('ksiazek', 0)
    .order('ksiazek', { ascending: false })
    .order('nazwa')
    .limit(300);

  if (error) console.error('Wydawnictwa:', error.message);
  const lista = (data ?? []) as Wydawca[];

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Wydawnictwa</h1>
      <p className="mt-2 max-w-[62ch]" style={{ color: 'var(--tekst-slaby)' }}>
        Wydawcy, których tytuły mamy w porównywarce. Największe na górze.
      </p>

      {lista.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Spis wydawnictw jest w przygotowaniu.
        </p>
      ) : (
        <ul className="mt-6 grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
          {lista.map((w) => (
            <li key={w.slug}>
              <Link
                href={`/wydawnictwo/${w.slug}`}
                className="hover:underline underline-offset-4"
              >
                {w.nazwa}
              </Link>
              {/*
                * Liczba tylko wtedy, gdy ja znamy. Licznik odswieza
                * import, wiec zaraz po dolozeniu wydawcy jeszcze go
                * nie ma - a "0" obok nazwy wygladaloby jak pusta
                * strona, choc tytuly tam sa.
                */}
              {w.ksiazek > 0 ? (
                <span className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
                  {' '}
                  {w.ksiazek}
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
