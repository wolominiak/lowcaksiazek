import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { baza } from '@/lib/supabase';

export const revalidate = 86400;

type Autor = { slug: string; nazwa: string; ksiazek: number };

export async function generateMetadata({
  params,
}: {
  params: Promise<{ litera: string }>;
}): Promise<Metadata> {
  const { litera } = await params;
  const L = decodeURIComponent(litera).toUpperCase();
  return {
    title: `Autorzy na literę ${L}`,
    description: `Spis autorów, których nazwisko zaczyna się na literę ${L}.`,
    alternates: { canonical: `/autorzy/${litera.toLowerCase()}` },
  };
}

export default async function NaLitere({
  params,
  searchParams,
}: {
  params: Promise<{ litera: string }>;
  searchParams: Promise<{ strona?: string }>;
}) {
  const { litera } = await params;
  const { strona } = await searchParams;

  const L = decodeURIComponent(litera).toUpperCase();
  if (L.length !== 1) notFound();

  const NA_STRONE = 300;
  const nr = Math.max(1, Math.min(500, Number(strona ?? 1) || 1));

  const { data, count } = await baza
    .from('autorzy')
    .select('slug, nazwa, ksiazek', { count: 'exact' })
    .eq('litera', L)
    .gt('ksiazek', 0)
    .order('nazwa')
    .range((nr - 1) * NA_STRONE, nr * NA_STRONE - 1);

  const autorzy = (data ?? []) as Autor[];
  const stron = Math.max(1, Math.ceil((count ?? 0) / NA_STRONE));

  return (
    <div className="py-4">
      <p className="text-sm">
        <Link href="/autorzy" className="hover:underline" style={{ color: 'var(--color-akcent)' }}>
          Autorzy
        </Link>
      </p>
      <h1 className="tytul text-3xl font-bold mt-1">Autorzy na literę {L}</h1>
      {/*
        * Bez liczby, gdy jej nie znamy - zamiast "0 autorów" nad
        * wypelniona lista. Ta sama zasada co na stronie glownej:
        * zero jest nieprawda, brak liczby tylko brakiem.
        */}
      {typeof count === 'number' ? (
        <p className="mt-1 text-sm" style={{ color: 'var(--tekst-slaby)' }}>
          {count} {count === 1 ? 'autor' : 'autorów'}
        </p>
      ) : null}

      {autorzy.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Nie mam jeszcze autorów na tę literę.
        </p>
      ) : (
        <ul className="mt-6 grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
          {autorzy.map((a) => (
            <li key={a.slug}>
              <Link href={`/autor/${a.slug}`} className="hover:underline underline-offset-4">
                {a.nazwa}
              </Link>{' '}
              <span className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
                {a.ksiazek}
              </span>
            </li>
          ))}
        </ul>
      )}

      {stron > 1 ? (
        <nav className="mt-8 flex flex-wrap gap-2">
          {Array.from({ length: stron }, (_, i) => i + 1).map((n) => (
            <Link
              key={n}
              href={n === 1 ? `/autorzy/${litera}` : `/autorzy/${litera}?strona=${n}`}
              className="rounded border px-3 py-1.5 text-sm"
              style={{
                borderColor: 'var(--ramka)',
                background: n === nr ? 'var(--color-papier-ciemny)' : 'var(--karta)',
                fontWeight: n === nr ? 600 : 400,
              }}
            >
              {n}
            </Link>
          ))}
        </nav>
      ) : null}
    </div>
  );
}
