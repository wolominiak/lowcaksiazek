import { Szukajka } from '@/components/Szukajka';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { baza, type Ksiazka } from '@/lib/supabase';

// Strona glowna odswieza sie co godzine - ceny zmieniaja sie czesto,
// ale nie na tyle, zeby renderowac ja przy kazdym wejsciu.
export const revalidate = 3600;

export default async function Strona() {
  // Blad bazy nie moze wywracac strony glownej - wyszukiwarka ma
  // dzialac nawet wtedy, gdy lista nowosci sie nie zaladuje.
  const { data, error } = await baza
    .from('ksiazki')
    .select('id, slug, tytul, podtytul, autor_tekst, okladka_url, cena_min, ofert, formaty')
    .eq('indeksowalna', true)
    .order('utworzono', { ascending: false })
    .limit(8);

  if (error) {
    console.error('Strona glowna, lista nowosci:', error.message);
  }

  const nowosci = (data ?? []) as Ksiazka[];

  return (
    <>
      <section className="py-10 sm:py-16">
        <h1 className="tytul text-4xl sm:text-5xl font-bold tracking-tight">
          Znajdź najtańsze <em>wydanie</em>.
        </h1>
        <p className="mt-3 max-w-2xl text-lg" style={{ color: 'var(--tekst-slaby)' }}>
          Papier, ebook i audiobook obok siebie. Ceny z kilkudziesięciu
          księgarni, bez reklam i bez zakładania konta.
        </p>
        <div className="mt-6 max-w-2xl">
          <Szukajka />
        </div>
      </section>

      {nowosci.length > 0 ? (
        <section>
          <h2 className="tytul text-2xl font-bold mb-4">Ostatnio dodane</h2>
          <div className="grid gap-4 sm:grid-cols-2">
            {nowosci.map((k) => (
              <KartaKsiazki key={k.id} k={k} />
            ))}
          </div>
        </section>
      ) : null}
    </>
  );
}
