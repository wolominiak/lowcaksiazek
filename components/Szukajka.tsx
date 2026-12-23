import Link from 'next/link';
import { PrzyciskSkanera } from './PrzyciskSkanera';

/**
 * Formularz wyszukiwania. Zwykly formularz GET, bez JavaScriptu -
 * dziala tez wtedy, gdy skrypty sie nie zaladuja, a wynik ma wlasny
 * adres, ktory da sie wyslac znajomemu.
 */
export function Szukajka({ wartosc = '', duza = false }: { wartosc?: string; duza?: boolean }) {
  return (
    <form
      action="/szukaj"
      className="flex items-stretch border-2"
      style={{ borderColor: 'var(--tekst)', background: 'var(--tlo)' }}
    >
      <input
        type="search"
        name="q"
        defaultValue={wartosc}
        required
        placeholder="Tytuł, autor albo ISBN"
        aria-label="Tytuł, autor albo ISBN"
        className={`min-w-0 flex-1 bg-transparent px-4 outline-none placeholder:opacity-55 ${
          duza ? 'py-4 text-lg' : 'py-3 text-base'
        }`}
        style={{ color: 'var(--tekst)' }}
      />
      {duza ? null : <PrzyciskSkanera maly />}
      <button
        type="submit"
        className={`shrink-0 font-medium transition-opacity hover:opacity-85 ${
          duza ? 'px-7 text-lg' : 'px-5'
        }`}
        style={{ background: 'var(--tekst)', color: 'var(--tlo)' }}
      >
        Szukaj
      </button>
    </form>
  );
}

export function Pusto({ fraza }: { fraza: string }) {
  return (
    <div className="py-16 max-w-lg">
      <p className="display text-2xl font-semibold">Nic nie znalazłem</p>
      <p className="mt-2 leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
        W katalogu nie ma nic, co pasuje do &bdquo;{fraza}&rdquo;. Spróbuj
        samego tytułu, bez autora - albo numeru ISBN z okładki.
      </p>
      <Link href="/" className="mt-6 inline-block underline underline-offset-4 decoration-2">
        Wróć do wyszukiwarki
      </Link>
    </div>
  );
}
