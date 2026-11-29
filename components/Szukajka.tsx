import Link from 'next/link';

/**
 * Formularz wyszukiwania. Zwykly formularz GET, bez JavaScriptu -
 * dziala tez wtedy, gdy skrypty sie nie zaladuja, a wynik ma wlasny
 * adres, ktory da sie wyslac znajomemu.
 */
export function Szukajka({ wartosc = '' }: { wartosc?: string }) {
  return (
    <form action="/szukaj" className="flex flex-col sm:flex-row gap-2">
      <input
        type="search"
        name="q"
        defaultValue={wartosc}
        required
        placeholder="Tytuł albo ISBN"
        aria-label="Tytuł albo ISBN"
        className="flex-1 rounded-lg border px-4 py-3 text-base outline-none focus:ring-2"
        style={{
          borderColor: 'var(--ramka)',
          background: 'var(--karta)',
          color: 'var(--tekst)',
        }}
      />
      <button
        type="submit"
        className="rounded-lg px-6 py-3 font-medium text-white transition-opacity hover:opacity-90"
        style={{ background: 'var(--color-akcent)' }}
      >
        Szukaj
      </button>
    </form>
  );
}

export function Pusto({ fraza }: { fraza: string }) {
  return (
    <div className="py-12 text-center">
      <p className="tytul text-xl mb-2">Nic nie znalazłem</p>
      <p style={{ color: 'var(--tekst-slaby)' }}>
        Nie mam w katalogu nic pasującego do &bdquo;{fraza}&rdquo;.
        Spróbuj samego tytułu, bez autora.
      </p>
      <Link
        href="/"
        className="inline-block mt-6 underline underline-offset-4"
        style={{ color: 'var(--color-akcent)' }}
      >
        Wróć do wyszukiwarki
      </Link>
    </div>
  );
}
