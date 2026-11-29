import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { baza, type Ksiazka } from '@/lib/supabase';
import { zl, odmianaOfert } from '@/lib/format';

export const revalidate = 86400;

async function autor(slug: string) {
  const { data } = await baza
    .from('autorzy')
    .select('slug, nazwa, ksiazek')
    .eq('slug', slug)
    .maybeSingle();
  return data as { slug: string; nazwa: string; ksiazek: number } | null;
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  const a = await autor(slug);
  if (!a) return { title: 'Nie znaleziono autora', robots: { index: false, follow: true } };

  return {
    title: { absolute: `${a.nazwa} - książki i ceny | Łowca Książek` },
    description:
      `Wszystkie książki, których autorem jest ${a.nazwa}. ` +
      `Porównanie cen w księgarniach - papier, ebook i audiobook.`,
    alternates: { canonical: `/autor/${a.slug}` },
    robots: { index: a.ksiazek > 0, follow: true },
  };
}

export default async function StronaAutora({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug } = await params;
  const a = await autor(slug);
  if (!a) notFound();

  const { data } = await baza.rpc('ksiazki_autora', { p_slug: slug, p_limit: 120 });
  const ksiazki = ((data ?? []) as Ksiazka[]).map((k, i) => ({ ...k, id: i }));

  const najtansza = ksiazki.reduce<number | null>(
    (m, k) => (k.cena_min !== null && (m === null || k.cena_min < m) ? k.cena_min : m),
    null
  );

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">{a.nazwa}</h1>
      <p className="mt-2" style={{ color: 'var(--tekst-slaby)' }}>
        {a.ksiazek} {a.ksiazek === 1 ? 'tytuł' : 'tytułów'} w porównywarce
        {najtansza !== null ? `, najtaniej od ${zl(najtansza)}` : ''}.
      </p>

      {ksiazki.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Na razie nie mam ofert na książki tego autora.
        </p>
      ) : (
        <div className="mt-6 grid gap-4 sm:grid-cols-2">
          {ksiazki.map((k) => (
            <KartaKsiazki key={k.slug} k={k} />
          ))}
        </div>
      )}
    </div>
  );
}
