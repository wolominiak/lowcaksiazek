import type { Metadata } from 'next';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { baza, type Ksiazka } from '@/lib/supabase';

export const revalidate = 3600;

export const metadata: Metadata = {
  title: 'Bestsellery - tytuły dostępne w największej liczbie księgarni',
  description:
    'Książki, które ma u siebie najwięcej księgarni naraz - zwykle te, ' +
    'na które jest największy popyt.',
  alternates: { canonical: '/bestsellery' },
};

export default async function Bestsellery() {
  /*
   * "Bestseller" mierzony liczba ksiegarni, ktore maja tytul u siebie.
   * Nie mamy danych sprzedazowych, ale ksiegarnie zamawiaja to, co sie
   * sprzedaje - wiec liczba ofert jest najblizszym przyblizeniem,
   * jakie da sie uczciwie policzyc.
   */
  const { data } = await baza
    .from('ksiazki')
    .select('id, slug, tytul, podtytul, autor_tekst, okladka_url, cena_min, ofert, formaty')
    .eq('indeksowalna', true)
    .order('ofert', { ascending: false })
    .order('cena_min', { ascending: true, nullsFirst: false })
    .limit(60);

  const ksiazki = (data ?? []) as Ksiazka[];

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Bestsellery</h1>
      <p className="mt-2 max-w-2xl" style={{ color: 'var(--tekst-slaby)' }}>
        Tytuły dostępne w największej liczbie księgarni naraz. Nie mam danych
        sprzedażowych, ale księgarnie zamawiają to, co się sprzedaje.
      </p>
      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        {ksiazki.map((k) => (
          <KartaKsiazki key={k.id} k={k} />
        ))}
      </div>
    </div>
  );
}
