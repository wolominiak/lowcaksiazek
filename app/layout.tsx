import type { Metadata } from 'next';
import Link from 'next/link';
import './globals.css';

/*
 * Kroje ustawia globals.css regulami @font-face, a pliki leza
 * w public/fonty - patrz public/fonty/README.md.
 *
 * Swiadomie NIE przez next/font/google: tamto pobiera kroje w czasie
 * budowania, wiec build zalezy od dostepnosci fonts.googleapis.com
 * i nie da sie go wykonac w srodowisku bez sieci. A build, ktorego
 * nie moge uruchomic, to build, ktorego nie moge sprawdzic.
 */

export const metadata: Metadata = {
  metadataBase: new URL('https://lowcaksiazek.pl'),
  title: {
    default: 'Łowca Książek - porównaj ceny książek, ebooków i audiobooków',
    template: '%s | Łowca Książek',
  },
  description:
    'Ta sama książka potrafi kosztować dwa razy tyle w innej księgarni. ' +
    'Sprawdź, gdzie jest najtaniej - papier, ebook i audiobook obok siebie.',
};

const MENU = [
  { adres: '/autorzy', podpis: 'Autorzy' },
  { adres: '/promocje', podpis: 'Promocje dnia' },
  { adres: '/bestsellery', podpis: 'Najpopularniejsze' },
  { adres: '/nowosci', podpis: 'Nowości' },
  { adres: '/zapowiedzi', podpis: 'Zapowiedzi' },
  { adres: '/jak-to-dziala', podpis: 'Jak to działa' },
];

export default function Layout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="pl">
      <body className="min-h-screen flex flex-col">
        <header className="border-b" style={{ borderColor: 'var(--linia)' }}>
          <div className="mx-auto max-w-[72rem] px-5">
            <div className="flex items-baseline gap-8 py-5">
              <Link href="/" className="display text-[1.35rem] font-bold shrink-0">
                Łowca Książek
              </Link>
              <nav className="hidden md:flex flex-wrap gap-x-6 gap-y-2 text-[0.9375rem]">
                {MENU.map((p) => (
                  <Link
                    key={p.adres}
                    href={p.adres}
                    className="hover:text-[var(--tekst)] transition-colors"
                    style={{ color: 'var(--tekst-2)' }}
                  >
                    {p.podpis}
                  </Link>
                ))}
              </nav>
            </div>
            <nav className="md:hidden flex gap-5 overflow-x-auto pb-4 text-[0.9375rem]">
              {MENU.map((p) => (
                <Link
                  key={p.adres}
                  href={p.adres}
                  className="whitespace-nowrap"
                  style={{ color: 'var(--tekst-2)' }}
                >
                  {p.podpis}
                </Link>
              ))}
            </nav>
          </div>
        </header>

        <main className="flex-1 mx-auto w-full max-w-[72rem] px-5 py-10">{children}</main>

        <footer className="border-t mt-16" style={{ borderColor: 'var(--linia)' }}>
          <div className="mx-auto max-w-[72rem] px-5 py-10 text-[0.9375rem]">
            <p className="display text-lg">Łowca Książek</p>
            <p className="mt-1 max-w-md leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
              Porównywarka cen książek, ebooków i audiobooków. Bez reklam,
              bez zakładania konta.
            </p>
            <div className="mt-6 flex flex-wrap gap-x-6 gap-y-2" style={{ color: 'var(--tekst-2)' }}>
              <Link href="/jak-to-dziala" className="hover:underline underline-offset-4">Jak to działa</Link>
              <Link href="/regulamin" className="hover:underline underline-offset-4">Regulamin</Link>
              <Link href="/polityka-prywatnosci" className="hover:underline underline-offset-4">Prywatność</Link>
              <span>&copy; {new Date().getFullYear()}</span>
            </div>
          </div>
        </footer>
      </body>
    </html>
  );
}
