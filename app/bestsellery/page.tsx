import type { Metadata } from 'next';
import Link from 'next/link';
import { KartaKsiazki } from '@/components/KartaKsiazki';
import { Szukajka } from '@/components/Szukajka';
import { baza, type Ksiazka } from '@/lib/supabase';

export const revalidate = 3600;

const DNI = 30;

/**
 * Ranking z dwoch sygnalow sprzedazy, nie z liczby wydan.
 *
 * Poprzednia wersja sortowala po liczbie ofert i nazywala to
 * bestsellerami. Wynik byl falszywy z zasady, a nie przez brak danych:
 * najwiecej wydan maja lektury w domenie publicznej, bo wydac je moze
 * kazdy. Lista otwierala sie Krolem Edypem, Kordianem i Fraszkami
 * Kochanowskiego za cztery zlote. Wgranie kolejnych feedow by tego
 * nie naprawilo - wrecz przeciwnie, dolozyloby kolejnych wydan
 * Pana Tadeusza.
 *
 * Teraz licza sie trzy rzeczy: oznaczenie bestsellera z feedu
 * ksiegarni (sklep wie, co mu schodzi), wlasne przejscia czytelnikow
 * do sklepu oraz rok wydania. Przejscia sa mocniejszym sygnalem, ale dopiero od progu
 * 20 w okresie - ponizej nie znacza nic. Bez progu zakladka pokazala
 * nasze wlasne klikniecia z debugowania linkow: siedem przejsc stalo
 * nad tytulem oznaczonym przez ksiegarnie i dostepnym w 42 sklepach.
 *
 * Dlatego tekst na stronie mowi o obu zrodlach. Obiecanie czytelnikowi
 * "rankingu z prawdziwego ruchu" w chwili, gdy ruchu jeszcze nie ma,
 * jest nieprawda, ktora sam wychwyci.
 *
 * Przejscie przez /go/ to czynnosc czlowieka, ktory chce kupic.
 * Robotow nie ma - odsiewa je trasa przekierowania.
 */
async function pobierz(): Promise<Ksiazka[]> {
  const { data, error } = await baza.rpc('bestsellery', {
    ile_dni: DNI,
    ile_pozycji: 60,
  });

  if (error) {
    console.error('Bestsellery:', error.message);
    return [];
  }
  return (data ?? []) as Ksiazka[];
}

export async function generateMetadata(): Promise<Metadata> {
  const ksiazki = await pobierz();

  // Pustej strony nie zglaszamy do indeksu. Zaproszenie Google do
  // zapowiedzi rankingu, ktorego jeszcze nie ma, konczy sie tym,
  // ze trafia do indeksu wlasnie w tej wersji.
  if (ksiazki.length === 0) {
    return {
      title: 'Najpopularniejsze książki',
      description:
        'Ranking liczony przejściami do księgarni. Zbieram dane - lista ' +
        'pojawi się, gdy będzie z czego ją zbudować.',
      robots: { index: false, follow: true },
      alternates: { canonical: '/bestsellery' },
    };
  }

  return {
    title: 'Najpopularniejsze książki',
    description:
      `Tytuły, które księgarnie oznaczają u siebie jako bestsellery, ` +
      `i te, do których najczęściej przechodzą nasi czytelnicy. ` +
      `Najnowsze wydania na górze, ranking z ostatnich ${DNI} dni.`,
    alternates: { canonical: '/bestsellery' },
  };
}

export default async function Bestsellery() {
  const ksiazki = await pobierz();

  return (
    <div className="py-4">
      <h1 className="display text-3xl font-semibold sm:text-4xl">
        Najpopularniejsze
      </h1>

      {ksiazki.length === 0 ? (
        <div className="mt-5 max-w-[62ch]">
          <p className="text-lg leading-relaxed">
            Ta lista powstaje z prawdziwych przejść do księgarni - liczę,
            do których tytułów czytelnicy klikają, żeby je kupić. Właśnie
            zacząłem zbierać te dane, więc na razie nie ma z czego
            zbudować rankingu.
          </p>
          <p className="mt-4 leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
            Mógłbym w tym miejscu posortować katalog po liczbie wydań, ale
            wyszłaby lista lektur z domeny publicznej - najwięcej wydań mają
            zawsze te tytuły, bo wydać je może każdy. Wolę pustą stronę niż
            ranking, który kłamie.
          </p>

          <div className="mt-8">
            <Szukajka />
          </div>

          <p className="mt-6" style={{ color: 'var(--tekst-2)' }}>
            W międzyczasie:{' '}
            <Link href="/promocje" className="underline underline-offset-4">
              promocje dnia
            </Link>{' '}
            albo{' '}
            <Link href="/nowosci" className="underline underline-offset-4">
              nowości
            </Link>
            .
          </p>
        </div>
      ) : (
        <>
          <p className="mt-2 max-w-[62ch]" style={{ color: 'var(--tekst-2)' }}>
            Tytuły, które księgarnie oznaczają u siebie jako bestsellery,
            i te, do których nasi czytelnicy najczęściej przechodzili do
            sklepu w ciągu ostatnich {DNI} dni. Najnowsze wydania na górze.
            Liczę oznaczenia sprzedażowe i prawdziwe przejścia, nie liczbę
            wydań.
          </p>
          <div className="mt-6">
            {ksiazki.map((k) => (
              <KartaKsiazki key={k.id} k={k} />
            ))}
          </div>
        </>
      )}
    </div>
  );
}
