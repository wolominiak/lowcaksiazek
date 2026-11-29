import type { Metadata } from 'next';
import { notFound, permanentRedirect } from 'next/navigation';
import { baza } from '@/lib/supabase';
import {
  PODPISY_FORMATOW,
  zl,
  odmianaOfert,
  najnizszaCena,
  najwyzszaCena,
} from '@/lib/format';
import type { Format } from '@/lib/supabase';

export const revalidate = 3600;

type Oferta = {
  id: number;
  format: Format;
  cena: number;
  cena_katalogowa: number | null;
  url: string;
  sklepy: { nazwa: string; abonament: boolean } | null;
};

type KsiazkaPelna = {
  id: number;
  slug: string;
  tytul: string;
  podtytul: string | null;
  autor_tekst: string | null;
  okladka_url: string | null;
  opis: string | null;
  isbn: string | null;
  rok: number | null;
  cena_min: number | null;
  ofert: number;
  formaty: Format[] | null;
  indeksowalna: boolean;
  oferty: Oferta[] | null;
};

/*
 * Ksztalt zlaczenia opisany jawnie.
 *
 * Bez wygenerowanych typow bazy Supabase nie potrafi wywnioskowac
 * struktury zagniezdzonego zapytania i zwraca unie z typem bledu.
 * Docelowo: supabase gen types typescript.
 */
async function pobierz(slug: string): Promise<KsiazkaPelna | null> {
  const { data } = await baza
    .from('ksiazki')
    .select(
      'id, slug, tytul, podtytul, autor_tekst, okladka_url, opis, isbn, rok, ' +
        'cena_min, ofert, formaty, indeksowalna, ' +
        'oferty(id, format, cena, cena_katalogowa, url, sklepy(nazwa, abonament))'
    )
    .eq('slug', slug)
    .maybeSingle();

  return (data as unknown as KsiazkaPelna) ?? null;
}

/*
 * METADANE PRZENIESIONE ZE STAREJ WERSJI CO DO ZNAKU.
 *
 * Te tytuly i opisy siedza w indeksie Google przy kilkunastu tysiacach
 * adresow i generuja ruch z zapytan w rodzaju "gdzie kupic X najtaniej".
 * Zmiana wzoru oznaczalaby przepisanie wszystkich snippetow naraz,
 * z nieprzewidywalnym skutkiem dla klikalnosci. Wzor zostaje:
 *
 *   tytul: Chiny - Edward Rutherfurd: ceny od 39,14 zl | Lowca Ksiazek
 *   opis:  Gdzie kupic "Chiny" - Edward Rutherfurd najtaniej?
 *          Porownanie 20 ofert - papier, ebook, audiobook i oferty
 *          gieldowe. Najtaniej 39,14 zl.
 *
 * Patrz dokumentacja/seo.md.
 */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  const k = await pobierz(slug);

  if (!k) {
    return {
      title: { absolute: 'Nie znaleziono książki | Łowca Książek' },
      description: 'Ta strona nie istnieje albo tytuł zniknął z oferty księgarni.',
      robots: { index: false, follow: true },
    };
  }

  const oferty = k.oferty ?? [];
  const autor = k.autor_tekst ? ` - ${k.autor_tekst}` : '';
  const kanon = { canonical: `/ksiazka/${k.slug}` };

  // Bez ofert nie ma czego porownywac - stara wersja tez nie wpuszczala
  // takich stron do indeksu.
  if (oferty.length === 0) {
    return {
      title: { absolute: `${k.tytul}${autor} | Łowca Książek` },
      description: `„${k.tytul}”${autor} - obecnie bez ofert w księgarniach.`,
      robots: { index: false, follow: true },
      alternates: kanon,
    };
  }

  const ile = oferty.length;
  const od = zl(najnizszaCena(oferty));

  return {
    title: { absolute: `${k.tytul}${autor}: ceny od ${od} | Łowca Książek` },
    description:
      `Gdzie kupić „${k.tytul}”${autor} najtaniej? Porównanie ${ile} ` +
      `${odmianaOfert(ile)} - papier, ebook, audiobook i oferty giełdowe. ` +
      `Najtaniej ${od}.`,
    robots: { index: k.indeksowalna, follow: true },
    alternates: kanon,
  };
}

export default async function StronaKsiazki({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug } = await params;
  const k = await pobierz(slug);

  if (!k) {
    // Slug mogl sie zmienic. Stare adresy sa w osobnej tabeli
    // i odpowiadaja przekierowaniem 301, nie bledem 404 - w indeksie
    // Google jest kilkanascie tysiecy takich adresow.
    const { data: stary } = await baza
      .from('stare_adresy')
      .select('nowy_slug')
      .eq('stary_slug', slug)
      .maybeSingle();

    if (stary?.nowy_slug) {
      permanentRedirect(`/ksiazka/${stary.nowy_slug}`);
    }
    notFound();
  }

  const oferty = (k.oferty ?? []).slice().sort((a, b) => a.cena - b.cena);
  const najtaniej = najnizszaCena(oferty);
  const najdrozej = najwyzszaCena(oferty);

  /*
   * Dane strukturalne. To dzieki nim Google pokazuje cene i liczbe
   * ofert pod wynikiem wyszukiwania - w starej wersji dawalo to
   * wyrozniony snippet z kwota, a to widoczna roznica w klikalnosci.
   */
  const daneStrukturalne: Record<string, unknown> = {
    '@context': 'https://schema.org',
    '@type': 'Book',
    name: k.tytul,
  };
  if (najtaniej !== null) {
    daneStrukturalne.offers = {
      '@type': 'AggregateOffer',
      priceCurrency: 'PLN',
      lowPrice: najtaniej.toFixed(2),
      highPrice: (najdrozej ?? najtaniej).toFixed(2),
      offerCount: oferty.length,
    };
  }
  if (k.autor_tekst) {
    daneStrukturalne.author = { '@type': 'Person', name: k.autor_tekst };
  }
  if (k.okladka_url) {
    daneStrukturalne.image = k.okladka_url;
  }

  const wgFormatu = new Map<Format, Oferta[]>();
  for (const o of oferty) {
    const lista = wgFormatu.get(o.format) ?? [];
    lista.push(o);
    wgFormatu.set(o.format, lista);
  }

  return (
    <article className="py-4">
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(daneStrukturalne) }}
      />

      <div className="flex flex-col sm:flex-row gap-6">
        <div
          className="h-64 w-44 shrink-0 overflow-hidden rounded-lg"
          style={{ background: 'var(--color-papier-ciemny)' }}
        >
          {k.okladka_url ? (
            /* eslint-disable-next-line @next/next/no-img-element */
            <img src={k.okladka_url} alt="" className="h-full w-full object-cover" />
          ) : null}
        </div>

        <div className="min-w-0">
          <h1 className="tytul text-3xl font-bold leading-tight">{k.tytul}</h1>
          {k.podtytul ? (
            <p className="tytul text-xl" style={{ color: 'var(--tekst-slaby)' }}>
              {k.podtytul}
            </p>
          ) : null}
          {k.autor_tekst ? <p className="mt-2 text-lg">{k.autor_tekst}</p> : null}

          {najtaniej !== null ? (
            <p className="mt-4 text-2xl font-bold" style={{ color: 'var(--color-zielen)' }}>
              od {zl(najtaniej)}
            </p>
          ) : (
            <p className="mt-4" style={{ color: 'var(--tekst-slaby)' }}>
              Na razie bez ofert.
            </p>
          )}
        </div>
      </div>

      {[...wgFormatu.entries()].map(([format, lista]) => (
        <section key={format} className="mt-8">
          <h2 className="tytul text-xl font-bold mb-3">{PODPISY_FORMATOW[format]}</h2>
          <ul className="space-y-2">
            {lista.map((o) => (
              <li
                key={o.id}
                className="flex items-center justify-between gap-4 rounded-lg border p-3"
                style={{ borderColor: 'var(--ramka)', background: 'var(--karta)' }}
              >
                <div className="min-w-0">
                  <span className="font-medium">{o.sklepy?.nazwa ?? 'Księgarnia'}</span>
                  {o.sklepy?.abonament ? (
                    <span className="ml-2 text-xs" style={{ color: 'var(--tekst-slaby)' }}>
                      opłata miesięczna, nie cena książki
                    </span>
                  ) : null}
                </div>
                <div className="flex items-center gap-3 shrink-0">
                  <span className="font-semibold">{zl(o.cena)}</span>
                  <a
                    href={o.url}
                    rel="nofollow sponsored noopener"
                    target="_blank"
                    className="rounded-lg px-4 py-2 text-sm font-medium text-white"
                    style={{ background: 'var(--color-akcent)' }}
                  >
                    Przejdź
                  </a>
                </div>
              </li>
            ))}
          </ul>
        </section>
      ))}

      {k.opis ? (
        <section className="mt-10 max-w-3xl">
          <h2 className="tytul text-xl font-bold mb-3">Opis</h2>
          <div className="space-y-3 leading-relaxed" style={{ color: 'var(--tekst-slaby)' }}>
            {k.opis.split('\n').filter(Boolean).map((akapit, i) => (
              <p key={i}>{akapit}</p>
            ))}
          </div>
        </section>
      ) : null}
    </article>
  );
}
