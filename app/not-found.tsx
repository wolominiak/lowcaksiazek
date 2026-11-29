import Link from 'next/link';
import { Szukajka } from '@/components/Szukajka';

export default function NieZnaleziono() {
  return (
    <div className="py-16 max-w-2xl mx-auto text-center">
      <h1 className="tytul text-2xl font-bold">Nie znaleziono</h1>
      <p className="mt-3" style={{ color: 'var(--tekst-slaby)' }}>
        Ta strona nie istnieje albo tytuł zniknął z oferty księgarni.
      </p>
      <div className="mt-8 text-left">
        <Szukajka />
      </div>
      <Link
        href="/"
        className="mt-6 inline-block underline underline-offset-4"
        style={{ color: 'var(--color-akcent)' }}
      >
        Strona główna
      </Link>
    </div>
  );
}
