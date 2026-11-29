import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { KartaOkladki } from '@/components/KartaOkladki';
import { baza, type Ksiazka } from '@/lib/supabase';
import { zl } from '@/lib/format';

export const revalidate = 86400;

const NA_STRONE = 60;

type Wydawca = { slug: string; nazwa: string; ksiazek: number };

async function wydawca(slug: string): Promise<Wydawca | null> {
  const { data } = await baza
    .from('wydawnictwa')
    .select('slug, nazwa, ksiazek')
    .eq('slug', slug)
    .maybeSingle();
  return (data as Wydawca | null) ?? null;
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  const w = await wydawca(slug);
  if (!w) return { title: 'Nie znaleziono wydawnictwa', robots: { index: false, follow: true } };

  return {
    title: { absolute: `${w.nazwa} - książki i ceny | Łowca Książek` },
    description:
      `Książki wydawnictwa ${w.nazwa} z porównaniem cen w księgarniach. ` +
      `Papier, ebook i audiobook - sprawdź, gdzie najtaniej.`,
    alternates: { canonical: `/wydawnictwo/${w.slug}` },
    /*
     * Do indeksu wchodza wydawnictwa z co najmniej dwoma tytulami -
     * ten sam prog co w mapie strony. 1 340 z 4 001 ma dokladnie
     * jeden, zwykle przez literowke w nazwie albo pojedyncze wydanie,
     * a tysiac cienkich stron rozciencza serwis. Strona dziala
     * normalnie i jest podlinkowana ze stron ksiazek - nie
     * zapraszamy do niej tylko wyszukiwarki.
     */
    robots: { index: w.ksiazek >= 2, follow: true },
  };
}

export default async function StronaWydawnictwa({
  params,
  searchParams,
}: {
  params: Promise<{ slug: string }>;
  searchParams: Promise<{ s?: string }>;
}) {
  const { slug } = await params;
  const { s } = await searchParams;
  const w = await wydawca(slug);
  if (!w) notFound();

  const nr = Math.max(1, Number(s) || 1);

  const { data, error } = await baza.rpc('ksiazki_wydawnictwa', {
    p_slug: slug,
    p_limit: NA_STRONE,
    p_od: (nr - 1) * NA_STRONE,
  });
  if (error) console.error('Wydawnictwo:', error.message);

  const ksiazki = ((data ?? []) as Ksiazka[]).map((k, i) => ({ ...k, id: i }));

  const najtansza = ksiazki.reduce<number | null>(
    (m, k) => (k.cena_min !== null && (m === null || k.cena_min < m) ? k.cena_min : m),
    null
  );

  return (
    <div className="py-4">
      <p className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
        <Link href="/wydawnictwa" className="hover:underline underline-offset-4">
          Wydawnictwa
        </Link>
      </p>
      <h1 className="tytul text-3xl font-bold mt-1">{w.nazwa}</h1>

      {w.ksiazek > 0 ? (
        <p className="mt-2" style={{ color: 'var(--tekst-slaby)' }}>
          {w.ksiazek} {w.ksiazek === 1 ? 'tytuł' : 'tytułów'} w porównywarce
          {najtansza !== null ? `, najtaniej od ${zl(najtansza)}` : ''}.
        </p>
      ) : null}

      {ksiazki.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Nie mam jeszcze tytułów tego wydawnictwa.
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
            {ksiazki.map((k) => (
              <KartaOkladki key={k.slug} k={{ ...k, cena: k.cena_min }} szerokosc="w-full" />
            ))}
          </div>

          {/*
            * Nastepna strona tylko wtedy, gdy ta jest PELNA. Inaczej
            * wiedzie do pustej listy, a tego nie chcemy ani pokazywac
            * czytelnikowi, ani podsuwac wyszukiwarce.
            */}
          <nav className="mt-8 flex gap-4 text-sm">
            {nr > 1 ? (
              <Link
                href={`/wydawnictwo/${w.slug}${nr - 1 > 1 ? `?s=${nr - 1}` : ''}`}
                className="hover:underline underline-offset-4"
              >
                Poprzednia strona
              </Link>
            ) : null}
            {ksiazki.length === NA_STRONE ? (
              <Link
                href={`/wydawnictwo/${w.slug}?s=${nr + 1}`}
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
