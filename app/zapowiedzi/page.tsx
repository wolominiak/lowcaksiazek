import type { Metadata } from 'next';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { baza, type Ksiazka } from '@/lib/supabase';

export const revalidate = 3600;

export const metadata: Metadata = {
  title: 'Zapowiedzi - książki przed premierą',
  description: 'Tytuły zapowiedziane, których jeszcze nie ma w sprzedaży.',
  alternates: { canonical: '/zapowiedzi' },
};

export default async function Zapowiedzi() {
  const { data } = await baza
    .from('ksiazki')
    .select('id, slug, tytul, podtytul, autor_tekst, okladka_url, cena_min, ofert, formaty')
    .eq('zapowiedz', true)
    .order('utworzono', { ascending: false })
    .limit(60);

  const ksiazki = (data ?? []) as Ksiazka[];

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Zapowiedzi</h1>
      <p className="mt-2 max-w-2xl" style={{ color: 'var(--tekst-slaby)' }}>
        Tytuły zapowiedziane, których jeszcze nie ma w sprzedaży.
      </p>

      {ksiazki.length === 0 ? (
        <p className="mt-8" style={{ color: 'var(--tekst-slaby)' }}>
          Na razie nie śledzę żadnych zapowiedzi. Pojawią się tu, gdy księgarnie
          zaczną je zgłaszać przed premierą.
        </p>
      ) : (
        <div className="mt-6 grid gap-4 sm:grid-cols-2">
          {ksiazki.map((k) => (
            <KartaKsiazki key={k.id} k={k} />
          ))}
        </div>
      )}
    </div>
  );
}
