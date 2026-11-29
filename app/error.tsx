'use client';

import { useEffect } from 'react';
import Link from 'next/link';

/**
 * Granica bledu. Bez niej kazdy nieobsluzony wyjatek po stronie
 * serwera konczy sie komunikatem przegladarki "A server error
 * occurred" - bez informacji dla uzytkownika i bez sladu dla nas.
 */
export default function Blad({
  error,
  reset,
}: {
  error: Error & { digest?: string };
  reset: () => void;
}) {
  useEffect(() => {
    // Trafia do dziennika wdrozenia razem z identyfikatorem,
    // po ktorym da sie znalezc konkretne zadanie.
    console.error('Blad strony:', error.digest ?? '(brak identyfikatora)', error);
  }, [error]);

  return (
    <div className="py-16 text-center">
      <h1 className="tytul text-2xl font-bold">Coś się popsuło po naszej stronie</h1>
      <p className="mt-3" style={{ color: 'var(--tekst-slaby)' }}>
        To nie twoja wina i nie wina przeglądarki. Spróbuj odświeżyć -
        jeśli to chwilowy problem z bazą, zadziała za moment.
      </p>

      {error.digest ? (
        <p className="mt-2 text-xs" style={{ color: 'var(--tekst-slaby)' }}>
          Identyfikator błędu: {error.digest}
        </p>
      ) : null}

      <div className="mt-8 flex justify-center gap-3">
        <button
          type="button"
          onClick={reset}
          className="rounded-lg px-5 py-2.5 font-medium text-white"
          style={{ background: 'var(--color-akcent)' }}
        >
          Spróbuj ponownie
        </button>
        <Link
          href="/"
          className="rounded-lg border px-5 py-2.5 font-medium"
          style={{ borderColor: 'var(--ramka)' }}
        >
          Strona główna
        </Link>
      </div>
    </div>
  );
}
