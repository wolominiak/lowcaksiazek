import type { Metadata } from 'next';
import Link from 'next/link';

export const metadata: Metadata = {
  title: 'Jak to działa',
  description:
    'Skąd biorę ceny, dlaczego nie ma tu reklam i na czym zarabiam. ' +
    'Bez owijania w bawełnę.',
  alternates: { canonical: '/jak-to-dziala' },
};

export default function JakToDziala() {
  return (
    <article className="py-4 max-w-2xl">
      <h1 className="tytul text-3xl font-bold">Jak to działa</h1>

      <div className="mt-6 space-y-4 leading-relaxed">
        <p>
          Łowcę Książek zrobiłem, bo miałem dość płacenia za książki więcej,
          niż trzeba. Ta sama powieść potrafi kosztować 24 zł w jednej
          księgarni i 49 zł w drugiej, tego samego dnia. Sprawdzanie tego
          ręcznie w kilkunastu sklepach jest stratą czasu, więc zrobiłem coś,
          co sprawdza za mnie.
        </p>

        <h2 className="tytul text-xl font-bold pt-4">Skąd biorę ceny</h2>
        <p>
          Księgarnie udostępniają swoje katalogi w formie plików z cenami
          i to z nich pobieram dane. Każdy taki plik czytam w całości
          i codziennie od nowa, bo ceny zmieniają się częściej, niż
          się wydaje.
        </p>
        <p>
          Nie wpisuję niczego ręcznie i nie negocjuję z nikim pozycji na
          liście. Kolejność ofert wynika wyłącznie z ceny - najtańsza jest
          na górze, bo po to tu jesteś.
        </p>

        <h2 className="tytul text-xl font-bold pt-4">Czego tu nie ma</h2>
        <p>
          Nie ma reklam, wyskakujących okien ani zapisu do newslettera
          po trzech sekundach. Nie zbieram danych, żeby je komuś odsprzedać.
          Nie musisz zakładać konta, żeby porównać ceny - konto przydaje się
          tylko wtedy, gdy chcesz, żebym dał ci znać o obniżce.
        </p>

        <h2 className="tytul text-xl font-bold pt-4">Na czym zarabiam</h2>
        <p>
          Gdy przejdziesz stąd do księgarni i kupisz książkę, dostaję niewielką
          prowizję od sklepu. Ty płacisz dokładnie tyle samo, co wchodząc
          do tej księgarni wprost - prowizja idzie z jej marży, nie z twojej
          kieszeni.
        </p>
        <p>
          To jedyne źródło przychodu tej strony i dlatego nie ma tu reklam.
          Ma to też jeden skutek, o którym warto wiedzieć: nie opłaca mi się
          pokazywać ci droższej oferty, bo wtedy po prostu kupisz gdzie indziej.
          Mój interes jest tu zbieżny z twoim.
        </p>

        <h2 className="tytul text-xl font-bold pt-4">Gdy coś się nie zgadza</h2>
        <p>
          Zdarza się, że cena na stronie różni się od tej w księgarni, bo
          sklep zmienił ją w międzyczasie. Zdarza się też, że dwie różne
          książki o tym samym tytule trafią na jedną stronę. Jeśli coś takiego
          zobaczysz, napisz - poprawiam to ręcznie i zwykle tego samego dnia.
        </p>

        <p className="pt-6" style={{ color: 'var(--tekst-slaby)' }}>
          Za stroną stoi jedna osoba, nie firma. Piszę ten kod wieczorami
          i czytam każdą wiadomość.
        </p>
        <p className="tytul text-lg">Paweł</p>
      </div>

      <p className="mt-10">
        <Link href="/" className="underline underline-offset-4" style={{ color: 'var(--color-akcent)' }}>
          Wróć do wyszukiwarki
        </Link>
      </p>
    </article>
  );
}
