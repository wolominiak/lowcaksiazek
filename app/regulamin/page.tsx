import type { Metadata } from 'next';
import Link from 'next/link';

export const metadata: Metadata = {
  title: 'Regulamin',
  description:
    'Zasady korzystania z porównywarki cen książek Łowca Książek: skąd ' +
    'pochodzą ceny, czym są linki partnerskie i za co serwis nie odpowiada.',
  alternates: { canonical: '/regulamin' },
};

export default function Regulamin() {
  return (
    <article className="max-w-[62ch] py-4">
      <h1 className="display text-3xl font-semibold sm:text-4xl">Regulamin</h1>

      <div className="mt-8 space-y-8 leading-relaxed">
        <section>
          <h2 className="display text-xl font-semibold">Czym jest ten serwis</h2>
          <p className="mt-2">
            Łowca Książek porównuje ceny książek, ebooków i audiobooków
            w polskich księgarniach internetowych. Sam niczego nie sprzedaje
            i nie przyjmuje płatności. Umowę zawierasz zawsze z księgarnią,
            do której przechodzisz - i to jej regulamin obowiązuje przy
            zakupie, zwrocie i reklamacji.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Skąd pochodzą ceny</h2>
          <p className="mt-2">
            Ceny pobieram automatycznie z plików, które księgarnie
            udostępniają do porównywarek, oraz z systemu partnerskiego
            BUY.BOX. Odświeżam je regularnie, ale między odświeżeniem
            a Twoim wejściem na stronę cena w sklepie może się zmienić.
          </p>
          <p className="mt-3">
            <strong>Wiążąca jest zawsze cena w koszyku księgarni</strong>,
            nie ta pokazana tutaj. Jeśli zobaczysz różnicę, daj znać -
            to znaczy, że coś u mnie nie zadziałało.
          </p>
          <p className="mt-3">
            Przy ofertach abonamentowych pokazuję miesięczną opłatę
            za dostęp do całego katalogu, nie cenę tej jednej książki.
            Takie oferty są opisane jako abonament i celowo nie liczą się
            do ceny najniższej.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Linki partnerskie</h2>
          <p className="mt-2">
            Przejścia do księgarni prowadzą przez linki partnerskie. Jeśli
            kupisz książkę po takim przejściu, serwis może dostać prowizję
            od księgarni. <strong>Nie zmienia to ceny, którą płacisz.</strong>
          </p>
          <p className="mt-3">
            Prowizja nie wpływa też na kolejność ofert: listy są sortowane
            wyłącznie według ceny, od najniższej. Nie ma tu miejsc płatnych
            ani wyróżnień kupionych przez księgarnie.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Za co nie odpowiadam</h2>
          <p className="mt-2">
            Za dostępność książki w księgarni, za realizację zamówienia,
            za treść opisów pochodzących od wydawców i za zmiany cen
            po stronie sklepów. Dokładam starań, żeby dane były aktualne,
            ale nie mogę tego zagwarantować.
          </p>
        </section>

        <section>
          <h2 className="display text-xl font-semibold">Kontakt</h2>
          <p className="mt-2">
            Błędna cena, zła okładka, dwie różne książki sklejone w jedną -
            takie rzeczy się zdarzają i chcę o nich wiedzieć. Napisz na{' '}
            <a href="mailto:kontakt@lowcaksiazek.pl" className="underline underline-offset-4">
              kontakt@lowcaksiazek.pl
            </a>
            .
          </p>
        </section>
      </div>

      <p className="mt-10 text-sm" style={{ color: 'var(--tekst-2)' }}>
        Zobacz też:{' '}
        <Link href="/polityka-prywatnosci" className="underline underline-offset-4">
          politykę prywatności
        </Link>{' '}
        i{' '}
        <Link href="/jak-to-dziala" className="underline underline-offset-4">
          jak to działa
        </Link>
        .
      </p>
    </article>
  );
}
