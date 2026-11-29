import { Szukajka } from '@/components/Szukajka';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { PrzykladRozrzutu, type Przyklad } from '@/components/PrzykladRozrzutu';
import { baza, type Ksiazka } from '@/lib/supabase';

// Strona glowna odswieza sie co godzine - ceny zmieniaja sie czesto,
// ale nie na tyle, zeby renderowac ja przy kazdym wejsciu.
export const revalidate = 3600;

export default async function Strona() {
  /*
   * Oba zapytania naraz. Zadne z nich nie moze wywrocic strony:
   * wyszukiwarka jest tu najwazniejsza i ma dzialac nawet wtedy,
   * gdy baza nie odpowie.
   */
  const [wynikPrzyklad, wynikNowosci] = await Promise.all([
    baza.rpc('przyklad_rozrzutu'),
    baza
      .from('ksiazki')
      .select('id, slug, tytul, podtytul, autor_tekst, okladka_url, cena_min, ofert, formaty')
      .eq('indeksowalna', true)
      .order('utworzono', { ascending: false })
      .limit(10),
  ]);

  if (wynikPrzyklad.error) {
    console.error('Strona glowna, przyklad rozrzutu:', wynikPrzyklad.error.message);
  }
  if (wynikNowosci.error) {
    console.error('Strona glowna, lista nowosci:', wynikNowosci.error.message);
  }

  const przyklad = (wynikPrzyklad.data as Przyklad | null) ?? null;
  const nowosci = (wynikNowosci.data ?? []) as Ksiazka[];

  return (
    <>
      {/*
       * Naglowek zadaje pytanie, a przyklad obok odpowiada na nie
       * prawdziwymi liczbami. Stad uklad dwukolumnowy: po lewej
       * pytanie i wyszukiwarka, po prawej dowod, ze jest o co pytac.
       */}
      <section className="grid items-start gap-10 pb-10 pt-2 lg:grid-cols-[1.1fr_1fr] lg:gap-16 lg:pb-14 lg:pt-6">
        <div>
          <h1 className="display-xl text-[2.5rem] font-semibold sm:text-[3.25rem]">
            Ile naprawdę kosztuje ta książka?
          </h1>
          <p className="mt-5 max-w-prose text-lg leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
            Papier, ebook i audiobook obok siebie, w jednej kolumnie cen.
            Bez reklam i bez zakładania konta.
          </p>
          <div className="mt-7">
            <Szukajka duza />
          </div>
        </div>

        {przyklad ? <PrzykladRozrzutu p={przyklad} /> : null}
      </section>

      {nowosci.length > 0 ? (
        <section>
          <h2
            className="display border-b pb-3 text-sm font-semibold"
            style={{ borderColor: 'var(--linia)' }}
          >
            Ostatnio dodane
          </h2>
          <div>
            {nowosci.map((k) => (
              <KartaKsiazki key={k.id} k={k} />
            ))}
          </div>
        </section>
      ) : null}
    </>
  );
}
