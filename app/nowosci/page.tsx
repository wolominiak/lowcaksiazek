import type { Metadata } from 'next';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { baza, type Ksiazka } from '@/lib/supabase';

export const revalidate = 3600;

export const metadata: Metadata = {
  title: 'Nowości książkowe - najnowsze wydania',
  description: 'Najnowsze książki polskich wydawnictw, z cenami papieru, ebooka i audiobooka z wielu księgarń.',
  alternates: { canonical: '/nowosci' },
};

export default async function Nowosci() {
  /*
   * Rok wydania, nie data dodania do bazy. Caly katalog wszedl jednego
   * dnia, wiec sortowanie po "utworzono" pokazywalo przypadkowe pozycje,
   * takze sprzed lat. Liste uklada odswiez_nowosci() w bazie.
   */
  const { data, error } = await baza.rpc('nowosci', { p_limit: 60 });
  // Rzucamy, zeby ISR zostawil poprzednia liste zamiast zapamietac pusta.
  if (error) throw new Error('Nowosci: ' + error.message);

  const ksiazki = (data ?? []) as Ksiazka[];

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Nowości</h1>
      <p className="mt-2" style={{ color: 'var(--tekst-slaby)' }}>
        Najnowsze książki według roku wydania. Wznowienia pomijam, gdy znam starsze wydanie.
      </p>
      <div className="mt-6 grid gap-4 sm:grid-cols-2">
        {ksiazki.map((k) => (
          <KartaKsiazki key={k.id} k={k} />
        ))}
      </div>
    </div>
  );
}
