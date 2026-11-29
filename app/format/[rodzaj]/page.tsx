import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { baza, type Format } from '@/lib/supabase';
import { KartaOkladki, type PozycjaOkladkowa } from '@/components/KartaOkladki';
import { SLUGI_FORMATOW } from '@/lib/format';

export const revalidate = 3600;

const NA_STRONE = 48;

/*
 * Adresy /format/papier, /format/ebooki i /format/audiobooki pochodza
 * ze starej wersji serwisu i siedza w indeksie Google. Po przeniesieniu
 * na Vercel zwracaly 404 - to najszybszy sposob na utrate pozycji,
 * bo 404 wyrzuca strone z indeksu duzo szybciej niz blad 500.
 */
const OPISY: Record<Format, { nazwa: string; dopelniacz: string; wstep: string }> = {
  ebook:     { nazwa: 'Ebooki',     dopelniacz: 'ebooków',     wstep: 'Pliki do czytania na telefonie, czytniku i tablecie.' },
  audiobook: { nazwa: 'Audiobooki', dopelniacz: 'audiobooków', wstep: 'Książki do słuchania, w plikach i w abonamentach.' },
  papier:    { nazwa: 'Książki papierowe', dopelniacz: 'książek', wstep: 'Wydania drukowane, z wysyłką z polskich księgarni.' },
  uzywana:   { nazwa: 'Giełda',     dopelniacz: 'ofert',       wstep: 'Egzemplarze z drugiej ręki i oferty giełdowe.' },
};

function rozpoznaj(rodzaj: string): Format | null {
  return SLUGI_FORMATOW[rodzaj] ?? null;
}

export function generateStaticParams() {
  return Object.keys(SLUGI_FORMATOW).map((rodzaj) => ({ rodzaj }));
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ rodzaj: string }>;
}): Promise<Metadata> {
  const { rodzaj } = await params;
  const format = rozpoznaj(rodzaj);
  if (!format) return { title: 'Nie znaleziono' };

  const o = OPISY[format];
  return {
    title: `${o.nazwa} - porównanie cen`,
    description:
      `Ceny ${o.dopelniacz} z polskich księgarni, zestawione obok siebie. ` +
      `${o.wstep} Bez reklam i bez zakładania konta.`,
    alternates: { canonical: `/format/${rodzaj}` },
  };
}

export default async function StronaFormatu({
  params,
  searchParams,
}: {
  params: Promise<{ rodzaj: string }>;
  searchParams: Promise<{ sort?: string; strona?: string }>;
}) {
  const { rodzaj } = await params;
  const { sort, strona } = await searchParams;

  const format = rozpoznaj(rodzaj);
  if (!format) notFound();

  /*
   * Domyslnie OSTATNIO DODANE, nie od najtanszych.
   *
   * Sortowanie po cenie otwiera dzial papierowy broszurkami
   * kulinarnymi po 1,71 zl bez autora - formalnie to najtansze
   * ksiazki papierowe w katalogu, ale jako wizytowka dzialu sa
   * bezuzyteczne. "Od najtanszych" zostaje do wyboru dla tych,
   * ktorzy swiadomie szukaja najnizszej ceny.
   */
  const porzadek = sort === 'cena' ? 'cena' : 'nowe';
  const nr = Math.max(1, Number(strona) || 1);

  const { data, error } = await baza.rpc('ksiazki_formatu', {
    p_format: format,
    p_porzadek: porzadek,
    p_limit: NA_STRONE,
    p_od: (nr - 1) * NA_STRONE,
  });

  if (error) {
    console.error('Strona formatu', rodzaj, '-', error.message);
  }

  const lista = (data ?? []) as PozycjaOkladkowa[];
  const o = OPISY[format];

  const adres = (zmiany: { sort?: string; strona?: number }) => {
    const p = new URLSearchParams();
    const s = zmiany.sort ?? porzadek;
    if (s !== 'nowe') p.set('sort', s);
    const n = zmiany.strona ?? nr;
    if (n > 1) p.set('strona', String(n));
    const q = p.toString();
    return `/format/${rodzaj}${q ? `?${q}` : ''}`;
  };

  return (
    <div className="py-4">
      <h1 className="display text-3xl font-semibold sm:text-4xl">{o.nazwa}</h1>
      <p className="mt-2 max-w-[62ch]" style={{ color: 'var(--tekst-2)' }}>
        {o.wstep}
      </p>

      {/* Sortowanie jako zwykle odnosniki: dziala bez JavaScriptu,
          a kazdy wariant ma wlasny adres do wyslania. */}
      <div
        className="mt-6 flex gap-6 border-b pb-3 text-sm"
        style={{ borderColor: 'var(--linia)' }}
      >
        {([
          ['nowe', 'Ostatnio dodane'],
          ['cena', 'Od najtańszych'],
        ] as const).map(([klucz, podpis]) => (
          <Link
            key={klucz}
            href={adres({ sort: klucz, strona: 1 })}
            aria-current={porzadek === klucz ? 'page' : undefined}
            className="pb-1"
            style={{
              color: porzadek === klucz ? 'var(--tekst)' : 'var(--tekst-2)',
              fontWeight: porzadek === klucz ? 600 : 400,
              borderBottom: porzadek === klucz ? '2px solid var(--tekst)' : '2px solid transparent',
              marginBottom: '-0.8125rem',
            }}
          >
            {podpis}
          </Link>
        ))}
      </div>

      {lista.length === 0 ? (
        <p className="mt-10" style={{ color: 'var(--tekst-2)' }}>
          Nie ma tu jeszcze żadnych pozycji.
        </p>
      ) : (
        <div className="mt-8 grid grid-cols-2 gap-x-5 gap-y-9 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6">
          {lista.map((k) => (
            <KartaOkladki key={k.slug} k={k} szerokosc="w-full" />
          ))}
        </div>
      )}

      <nav className="mt-12 flex items-center justify-between">
        {nr > 1 ? (
          <Link href={adres({ strona: nr - 1 })} className="underline underline-offset-4">
            Poprzednia strona
          </Link>
        ) : (
          <span />
        )}
        <span className="text-sm" style={{ color: 'var(--tekst-2)' }}>
          Strona {nr}
        </span>
        {lista.length === NA_STRONE ? (
          <Link href={adres({ strona: nr + 1 })} className="underline underline-offset-4">
            Następna strona
          </Link>
        ) : (
          <span />
        )}
      </nav>
    </div>
  );
}
