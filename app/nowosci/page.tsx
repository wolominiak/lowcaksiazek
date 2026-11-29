import type { Metadata } from 'next';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { baza, type Ksiazka } from '@/lib/supabase';

export const revalidate = 3600;

export const metadata: Metadata = {
  title: 'Nowości - książki niedawno dodane',
  description: 'Tytuły, które niedawno trafiły do porównywarki, z cenami z księgarni.',
  alternates: { canonical: '/nowosci' },
};

export default async function Nowosci() {
  const { data } = await baza
    .from('ksiazki')
    .select('id, slug, tytul, podtytul, autor_tekst, okladka_url, cena_min, ofert, formaty')
    .eq('indeksowalna', true)
    .order('utworzono', { ascending: false })
    .limit(60);

  const ksiazki = (data ?? []) as Ksiazka[];

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Nowości</h1>
      <p className="mt-2" style={{ color: 'var(--tekst-slaby)' }}>
        Tytuły, które niedawno trafiły do porównywarki.
      </p>
      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        {ksiazki.map((k) => (
          <KartaKsiazki key={k.id} k={k} />
        ))}
      </div>
    </div>
  );
}
