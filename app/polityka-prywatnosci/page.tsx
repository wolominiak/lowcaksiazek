import type { Metadata } from 'next';
import Link from 'next/link';

export const metadata: Metadata = {
  title: 'Polityka prywatności',
  description:
    'Jakie dane zbiera Łowca Książek: bez kont, bez reklam, bez ' +
    'śledzenia. Co dokładnie trafia do licznika przejść i co widzi księgarnia.',
  alternates: { canonical: '/polityka-prywatnosci' },
};

export default function Prywatnosc() {
  return (
    <article className="max-w-[62ch] py-4">
      <h1 className="display text-3xl font-semibold sm:text-4xl">
        Polityka prywatności
      </h1>

      <div className="mt-8 space-y-8 leading-relaxed">
        <section>
          <h2 className="display text-xl font-semibold">Krótko</h2>
          <p className="mt-2">
            Nie musisz zakładać konta, żeby korzystać z serwisu. Nie ma tu
            reklam ani skryptów śledzących. Nie zbieram Twojego adresu IP
            ani historii przeglądania.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Co faktycznie zapisuję</h2>
          <p className="mt-2">
            Jedną liczbę: ile razy danego dnia ktoś przeszedł z danej
            książki do księgarni. Bez adresu IP, bez identyfikatora sesji,
            bez nagłówków przeglądarki - sam licznik przy książce i dacie.
          </p>
          <p className="mt-3">
            Na tej podstawie powstaje lista najpopularniejszych tytułów.
            Z takiego licznika nie da się odtworzyć, kto co oglądał,
            bo te dane nigdy nie zostały zapisane.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Skaner książek</h2>
          <p className="mt-2">
            Kod kreskowy odczytuje Twój telefon. Obraz z aparatu i zdjęcia
            kodów nie są nigdzie wysyłane. Do serwisu trafia tylko numer
            książki, żeby znaleźć jej ceny. Gdy nie ma jej w katalogu, ten
            numer sprawdzam w katalogu Biblioteki Narodowej.
          </p>
          <p className="mt-3">
            Listę ostatnio skanowanych książek pamięta wyłącznie Twoja
            przeglądarka. Możesz ją wyczyścić na stronie skanera.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Co widzi księgarnia</h2>
          <p className="mt-2">
            Kiedy przechodzisz do sklepu, księgarnia i system partnerski
            BUY.BOX widzą, że przyszedłeś z lowcaksiazek.pl. Celowo nie
            przekazuję pełnego adresu podstrony, więc tytuł oglądanej
            książki nie wychodzi poza ten serwis.
          </p>
          <p className="mt-3">
            To, co dzieje się dalej w sklepie - w tym jego własne pliki
            cookie - podlega już polityce prywatności tej księgarni.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Pliki cookie</h2>
          <p className="mt-2">
            Serwis nie używa plików cookie do śledzenia ani do reklam.
            Jeśli w przyszłości pojawią się konta użytkowników, potrzebne
            będzie ciasteczko sesji - opiszę to tutaj, zanim to nastąpi.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Twoje prawa</h2>
          <p className="mt-2">
            Ponieważ nie przechowuję danych, które pozwalałyby Cię
            rozpoznać, nie mam czego udostępnić ani usunąć na żądanie.
            Jeśli masz pytanie o prywatność, napisz na{' '}
            <a href="mailto:kontakt@lowcaksiazek.pl" className="underline underline-offset-4">
              kontakt@lowcaksiazek.pl
            </a>
            .
          </p>
        </section>
      </div>

      <p className="mt-10 text-sm" style={{ color: 'var(--tekst-2)' }}>
        Zobacz też:{' '}
        <Link href="/regulamin" className="underline underline-offset-4">
          regulamin
        </Link>
        .
      </p>
    </article>
  );
}
