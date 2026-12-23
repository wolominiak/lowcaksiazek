import Link from 'next/link';
import { PrzyciskSkanera } from '@/components/PrzyciskSkanera';
import { Szukajka } from '@/components/Szukajka';
import { Szyna } from '@/components/Szyna';
import { KartaOkladki, type PozycjaOkladkowa } from '@/components/KartaOkladki';
import { PrzykladRozrzutu, type Przyklad } from '@/components/PrzykladRozrzutu';
import { baza } from '@/lib/supabase';

export const revalidate = 3600;

const FORMATY = [
  { klucz: 'papier',    adres: '/format/papier',     nazwa: 'Książki papierowe', opis: 'Wydania drukowane' },
  { klucz: 'ebook',     adres: '/format/ebooki',     nazwa: 'Ebooki',            opis: 'Na czytnik i telefon' },
  { klucz: 'audiobook', adres: '/format/audiobooki', nazwa: 'Audiobooki',        opis: 'Do słuchania' },
] as const;

function liczba(n: number): string {
  return n.toLocaleString('pl-PL');
}

export default async function Strona() {
  /*
   * Wszystko naraz. Zadne z tych zapytan nie moze wywrocic strony -
   * wyszukiwarka jest tu najwazniejsza i ma dzialac nawet wtedy,
   * gdy ktorakolwiek lista sie nie zaladuje.
   */
  const [przyk, liczby, nowe, tanieEbooki, tanieAudio] = await Promise.all([
    baza.rpc('przyklad_rozrzutu'),
    baza.rpc('liczby_formatow'),
    baza.rpc('nowosci', { p_limit: 18 }),
    baza.rpc('ksiazki_formatu', { p_format: 'ebook', p_porzadek: 'cena', p_limit: 18, p_od_ceny: 5, p_do_ceny: 15 }),
    baza.rpc('ksiazki_formatu', { p_format: 'audiobook', p_porzadek: 'cena', p_limit: 18, p_od_ceny: 5, p_do_ceny: 25 }),
  ]);

  for (const [nazwa, w] of [
    ['przyklad', przyk], ['liczby', liczby], ['nowosci', nowe],
    ['tanie ebooki', tanieEbooki], ['tanie audiobooki', tanieAudio],
  ] as const) {
    if (w.error) console.error(`Strona glowna, ${nazwa}:`, w.error.message);
  }

  const przyklad = (przyk.data as Przyklad | null) ?? null;
  const ile = (liczby.data as Record<string, number> | null) ?? {};
  const listaNowe = (nowe.data ?? []) as PozycjaOkladkowa[];
  const listaEbooki = (tanieEbooki.data ?? []) as PozycjaOkladkowa[];
  const listaAudio = (tanieAudio.data ?? []) as PozycjaOkladkowa[];

  return (
    <>
      <section className="grid items-start gap-10 pb-10 pt-2 lg:grid-cols-[1.1fr_1fr] lg:gap-16 lg:pb-12 lg:pt-6">
        <div className="min-w-0">
          <h1 className="display-xl text-[2.25rem] font-semibold sm:text-[3rem]">
            Ile naprawdę kosztuje ta książka?
          </h1>
          <p className="mt-5 max-w-prose text-lg leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
            Papier, ebook i audiobook obok siebie, w jednej kolumnie cen.
            Bez reklam i bez zakładania konta.
          </p>
          <div className="mt-7">
            <Szukajka duza />
            <PrzyciskSkanera />
          </div>
        </div>

        {przyklad ? <PrzykladRozrzutu p={przyklad} /> : null}
      </section>

      {/* Wejscia w formaty z prawdziwymi licznikami. Liczba jest tu
          informacja, nie ozdoba: mowi, czego naprawde warto tu szukac. */}
      <nav aria-label="Formaty" className="grid gap-4 sm:grid-cols-3">
        {FORMATY.map((f) => (
          <Link
            key={f.klucz}
            href={f.adres}
            className="panel group p-5 transition-colors hover:border-[var(--tekst)]"
          >
            <span className="display block text-lg font-semibold group-hover:underline underline-offset-4">
              {f.nazwa}
            </span>
            <span className="mt-1 block text-sm" style={{ color: 'var(--tekst-2)' }}>
              {f.opis}
            </span>
            {/*
              * Gdy liczby nie znamy, NIE pokazujemy zera.
              *
              * Bylo `ile[f.klucz] ?? 0`, wiec kazde nieudane zapytanie
              * rysowalo na stronie glownej "0 tytulow z cenami" -
              * i ISR zapamietywal to na godzine. Zero na porownywarce
              * mowi odwiedzajacemu, ze katalog jest pusty, czyli jest
              * gorsze od braku liczby. Kafelek dziala jako wejscie do
              * formatu tak samo bez niej.
              */}
            {typeof ile[f.klucz] === 'number' && ile[f.klucz] > 0 ? (
              <>
                <span className="kwota mt-4 block text-2xl font-semibold">
                  {liczba(ile[f.klucz])}
                </span>
                <span className="block text-sm" style={{ color: 'var(--tekst-2)' }}>
                  tytułów z cenami
                </span>
              </>
            ) : (
              <span className="mt-4 block text-sm" style={{ color: 'var(--tekst-2)' }}>
                Zobacz oferty
              </span>
            )}
          </Link>
        ))}
      </nav>

      {listaNowe.length > 0 ? (
        <Szyna tytul="Nowości" wiecej="/nowosci">
          {listaNowe.map((k) => <KartaOkladki key={k.slug} k={k} />)}
        </Szyna>
      ) : null}

      {listaEbooki.length > 0 ? (
        <Szyna tytul="Ebooki do 15 zł" wiecej="/format/ebooki">
          {listaEbooki.map((k) => <KartaOkladki key={k.slug} k={k} />)}
        </Szyna>
      ) : null}

      {listaAudio.length > 0 ? (
        <Szyna tytul="Audiobooki do 25 zł" wiecej="/format/audiobooki">
          {listaAudio.map((k) => <KartaOkladki key={k.slug} k={k} />)}
        </Szyna>
      ) : null}

      <section className="panel mt-14 p-6 sm:p-8">
        <h2 className="display text-xl font-semibold">Skąd biorą się te ceny</h2>
        <p className="mt-3 max-w-[62ch] leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
          Ceny pobieram prosto z plików, które księgarnie udostępniają do
          porównywarek, i odświeżam je codziennie. Nie pokazuję cen
          abonamentowych jako „najtaniej”, bo za tę kwotę nie kupisz tej
          jednej książki. Przy każdym tytule widzisz, która księgarnia ma
          go najtaniej - i nic poza tym.
        </p>
        <Link href="/jak-to-dziala" className="mt-5 inline-block underline underline-offset-4 decoration-2">
          Jak to działa
        </Link>
      </section>
    </>
  );
}
