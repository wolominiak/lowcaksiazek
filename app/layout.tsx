import type { Metadata, Viewport } from 'next';
import Link from 'next/link';
import { SzukajkaNaglowka } from '@/components/SzukajkaNaglowka';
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

export const viewport: Viewport = {
  themeColor: [
    { media: '(prefers-color-scheme: light)', color: '#ffffff' },
    { media: '(prefers-color-scheme: dark)', color: '#0a0f1c' },
  ],
};

/*
 * Menu w dwoch rzedach, bo to dwie rozne decyzje.
 *
 * Pierwszy rzad: CZEGO szukam - format. To najczestszy pierwszy wybor
 * czytelnika ("chce audiobooka"), a u nas kazdy format ma inna cene
 * tej samej ksiazki, wiec to tez najwazniejszy podzial w danych.
 *
 * Drugi rzad: dzialy serwisu. Oddzielone, zeby wybor formatu nie
 * ginal miedzy nimi.
 */
const FORMATY = [
  { adres: '/format/ebooki',     podpis: 'Ebooki' },
  { adres: '/format/audiobooki', podpis: 'Audiobooki' },
  { adres: '/format/papier',     podpis: 'Papier' },
];

const DZIALY = [
  { adres: '/promocje',    podpis: 'Promocje' },
  { adres: '/nowosci',     podpis: 'Nowości' },
  { adres: '/bestsellery', podpis: 'Bestsellery' },
  { adres: '/zapowiedzi',  podpis: 'Zapowiedzi' },
  /*
   * Gatunki przed autorami: czytelnik czesciej szuka "kryminalu" niz
   * konkretnego nazwiska. Wydawnictwa sa z tej trojki najwezsze, wiec
   * ida na koniec.
   */
  { adres: '/kategorie',   podpis: 'Gatunki' },
  { adres: '/autorzy',     podpis: 'Autorzy' },
  { adres: '/wydawnictwa', podpis: 'Wydawnictwa' },
];

export default function Layout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="pl">
      <body className="min-h-screen flex flex-col">
        <header className="border-b" style={{ borderColor: 'var(--linia)' }}>
          <div className="mx-auto max-w-[72rem] px-5">
            {/* Rzad 1: nazwa i wyszukiwarka - wyszukiwarka jest tu
                najwazniejsza, wiec dostaje najwiecej miejsca. */}
            <div className="flex items-center gap-6 py-4">
              <Link href="/" className="display shrink-0 text-[1.35rem] font-bold">
                Łowca Książek
              </Link>
              <div className="hidden min-w-0 flex-1 sm:block">
                <SzukajkaNaglowka />
              </div>
            </div>

            {/* Rzad 2: format po lewej, dzialy po prawej. */}
            <div className="flex flex-wrap items-center justify-between gap-x-8 gap-y-3 pb-3">
              <nav aria-label="Formaty" className="flex gap-6 text-[0.9375rem] font-medium">
                {FORMATY.map((p) => (
                  <Link key={p.adres} href={p.adres} className="hover:underline underline-offset-4">
                    {p.podpis}
                  </Link>
                ))}
              </nav>
              <nav aria-label="Działy" className="flex flex-wrap gap-x-6 gap-y-2 text-[0.9375rem]">
                {DZIALY.map((p) => (
                  <Link
                    key={p.adres}
                    href={p.adres}
                    className="hover:underline underline-offset-4"
                    style={{ color: 'var(--tekst-2)' }}
                  >
                    {p.podpis}
                  </Link>
                ))}
              </nav>
            </div>

            {/* Na telefonie wyszukiwarka idzie pod menu, zeby nie
                spychac nawigacji pod krawedz ekranu. */}
            <div className="pb-4 sm:hidden empty:hidden">
              <SzukajkaNaglowka />
            </div>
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
              <Link href="/skanuj" className="hover:underline underline-offset-4">Skaner książek</Link>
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
