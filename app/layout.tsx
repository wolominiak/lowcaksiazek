import type { Metadata } from 'next';
import Link from 'next/link';
import './globals.css';

export const metadata: Metadata = {
  metadataBase: new URL('https://lowcaksiazek.pl'),
  title: {
    default: 'Łowca Książek - porównaj ceny książek, ebooków i audiobooków',
    template: '%s | Łowca Książek',
  },
  description:
    'Porównaj ceny książek, ebooków i audiobooków w kilkudziesięciu księgarniach. ' +
    'Bez reklam, bez zakładania konta.',
};

/*
 * Wydawnictwa i Kategorie beda tu, gdy import zacznie dostarczac te dane.
 * Lepiej nie miec pozycji w menu niz miec taka, ktora prowadzi na pusta
 * strone - uzytkownik traci zaufanie szybciej, niz odzyskuje.
 */
const MENU = [
  { adres: '/autorzy', podpis: 'Autorzy' },
  { adres: '/promocje', podpis: 'Promocje dnia' },
  { adres: '/bestsellery', podpis: 'Bestsellery' },
  { adres: '/nowosci', podpis: 'Nowości' },
  { adres: '/zapowiedzi', podpis: 'Zapowiedzi' },
  { adres: '/jak-to-dziala', podpis: 'Jak to działa' },
];

export default function Layout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="pl">
      <body className="min-h-screen flex flex-col">
        <header
          className="border-b"
          style={{ borderColor: 'var(--ramka)', background: 'var(--karta)' }}
        >
          <div className="mx-auto max-w-6xl px-4">
            <div className="flex items-center gap-6 py-4">
              <Link href="/" className="tytul text-xl font-bold tracking-tight">
                Łowca Książek
              </Link>
              <nav className="hidden md:flex flex-wrap gap-5 text-sm">
                {MENU.map((p) => (
                  <Link
                    key={p.adres}
                    href={p.adres}
                    className="hover:underline underline-offset-4"
                    style={{ color: 'var(--tekst-slaby)' }}
                  >
                    {p.podpis}
                  </Link>
                ))}
              </nav>
            </div>
            <nav className="md:hidden flex gap-4 overflow-x-auto pb-3 text-sm">
              {MENU.map((p) => (
                <Link
                  key={p.adres}
                  href={p.adres}
                  className="whitespace-nowrap"
                  style={{ color: 'var(--tekst-slaby)' }}
                >
                  {p.podpis}
                </Link>
              ))}
            </nav>
          </div>
        </header>

        <main className="flex-1 mx-auto w-full max-w-6xl px-4 py-8">{children}</main>

        <footer
          className="border-t mt-12"
          style={{ borderColor: 'var(--ramka)' }}
        >
          <div
            className="mx-auto max-w-6xl px-4 py-8 text-sm flex flex-wrap gap-x-6 gap-y-2"
            style={{ color: 'var(--tekst-slaby)' }}
          >
            <span>&copy; {new Date().getFullYear()} LowcaKsiazek.pl</span>
            <Link href="/jak-to-dziala" className="hover:underline">Jak to działa</Link>
            <Link href="/regulamin" className="hover:underline">Regulamin</Link>
            <Link href="/polityka-prywatnosci" className="hover:underline">Prywatność</Link>
          </div>
        </footer>
      </body>
    </html>
  );
}
