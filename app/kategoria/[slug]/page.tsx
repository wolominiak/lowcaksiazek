import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { KartaOkladki } from '@/components/KartaOkladki';
import { baza, type Ksiazka } from '@/lib/supabase';
import { zl } from '@/lib/format';

export const revalidate = 3600;

const NA_STRONE = 60;

type Kategoria = { slug: string; nazwa: string; ksiazek: number };

async function kategoria(slug: string): Promise<Kategoria | null> {
  const { data } = await baza
    .from('kategorie')
    .select('slug, nazwa, ksiazek')
    .is('rodzic_id', null)
    .eq('slug', slug)
    .maybeSingle();
  return (data as Kategoria | null) ?? null;
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  const k = await kategoria(slug);
  if (!k) return { title: 'Nie znaleziono gatunku', robots: { index: false, follow: true } };

  return {
    title: { absolute: `${k.nazwa} - książki i ceny | Łowca Książek` },
    description:
      `Książki z gatunku ${k.nazwa} z porównaniem cen w księgarniach. ` +
      `Papier, ebook i audiobook - sprawdź, gdzie najtaniej.`,
    alternates: { canonical: `/kategoria/${k.slug}` },
    /*
     * Do indeksu ten sam prog co na liscie gatunkow: dziesiec
     * tytulow. Strona dziala i jest podlinkowana ze stron ksiazek,
     * nie zapraszamy do niej tylko wyszukiwarki.
     */
    robots: { index: k.ksiazek >= 10, follow: true },
  };
}

export default async function StronaKategorii({
  params,
  searchParams,
}: {
  params: Promise<{ slug: string }>;
  searchParams: Promise<{ s?: string }>;
}) {
  const { slug } = await params;
  const { s } = await searchParams;
  const k = await kategoria(slug);
  if (!k) notFound();

  const nr = Math.max(1, Number(s) || 1);

  const { data, error } = await baza.rpc('ksiazki_kategorii', {
    p_slug: slug,
    p_limit: NA_STRONE,
    p_od: (nr - 1) * NA_STRONE,
  });
  if (error) console.error('Kategoria:', error.message);

  const ksiazki = ((data ?? []) as Ksiazka[]).map((x, i) => ({ ...x, id: i }));

  const najtansza = ksiazki.reduce<number | null>(
    (m, x) => (x.cena_min !== null && (m === null || x.cena_min < m) ? x.cena_min : m),
    null
  );

  return (
    <div className="py-4">
      <p className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
        <Link href="/kategorie" className="hover:underline underline-offset-4">
          Gatunki
        </Link>
      </p>
      <h1 className="tytul text-3xl font-bold mt-1">{k.nazwa}</h1>

      {k.ksiazek > 0 ? (
        <p className="mt-2" style={{ color: 'var(--tekst-slaby)' }}>
          {k.ksiazek} {k.ksiazek === 1 ? 'tytuł' : 'tytułów'} w porównywarce
          {najtansza !== null ? `, najtaniej od ${zl(najtansza)}` : ''}.
        </p>
      ) : null}

      {ksiazki.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Nie mam jeszcze tytułów w tym gatunku.
        </p>
      ) : (
        <>
          {/*
            * Siatka okladek, nie rzad z cenami - ten sam uklad co na
            * /format/*. Rzedy sa po to, zeby porownac ceny w kolumnie,
            * a tu nikt nie porownuje: czytelnik przeglada gatunek
            * albo wydawce i wybiera OKIEM. Przy 3 311 tytulach rzad
            * z jedna okladka wielkosci znaczka marnowal pol ekranu.
            */}
          <div className="mt-8 grid grid-cols-2 gap-x-5 gap-y-9 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
            {ksiazki.map((x) => (
              <KartaOkladki key={x.slug} k={{ ...x, cena: x.cena_min }} szerokosc="w-full" />
            ))}
          </div>

          <nav className="mt-8 flex gap-4 text-sm">
            {nr > 1 ? (
              <Link
                href={`/kategoria/${k.slug}${nr - 1 > 1 ? `?s=${nr - 1}` : ''}`}
                className="hover:underline underline-offset-4"
              >
                Poprzednia strona
              </Link>
            ) : null}
            {ksiazki.length === NA_STRONE ? (
              <Link
                href={`/kategoria/${k.slug}?s=${nr + 1}`}
                className="hover:underline underline-offset-4"
              >
                Następna strona
              </Link>
            ) : null}
          </nav>
        </>
      )}
    </div>
  );
}
