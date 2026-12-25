import type { Metadata } from 'next';
import Link from 'next/link';
import { notFound, permanentRedirect } from 'next/navigation';
import { DOCIAGANIE_WLACZONE } from '@/lib/dociaganie';
import { bezStarych, dzien, staraCena } from '@/lib/swiezosc';
import { Odswiezacz } from '@/components/Odswiezacz';
import { baza } from '@/lib/supabase';
import { zl, najnizszaCena, najwyzszaCena, odmianaOfert } from '@/lib/format';
import { ZakladkiOfert } from '@/components/ZakladkiOfert';
import { pogrupuj, type OfertaWidok } from '@/lib/oferty';
import { adresOkladki } from '@/lib/okladki';

export const revalidate = 3600;

type Oferta = {
  id: number;
  format: OfertaWidok['format'];
  cena: number;
  cena_katalogowa: number | null;
  url: string;
  zebrano: string;
  sklepy: { nazwa: string; logo_url: string | null; abonament: boolean } | null;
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
  wydawnictwa: { slug: string; nazwa: string } | null;
  /*
   * Gatunek idzie przez tabele laczaca, tak jak autorzy - katalog ma
   * ksiazka_kategoria od poczatku. Bierzemy pierwszy wpis: feedy
   * daja jeden gatunek na pozycje.
   */
  ksiazka_kategoria: { kategorie: { slug: string; nazwa: string } | null }[] | null;
  cena_min: number | null;
  ofert: number;
  formaty: string[] | null;
  indeksowalna: boolean;
  bb_oid: string | null;
  ceny_sprawdzone: string | null;
  api_sprawdzone: string | null;
  klikniete: string | null;
  oferty: Oferta[] | null;
  ksiazka_autor:
    | { kolejnosc: number; autorzy: { slug: string; nazwa: string } | null }[]
    | null;
};

/*
 * Ksztalt zlaczenia opisany jawnie.
 *
 * Bez wygenerowanych typow bazy Supabase nie potrafi wywnioskowac
 * struktury zagniezdzonego zapytania i zwraca unie z typem bledu.
 * Docelowo: supabase gen types typescript.
 */
async function pobierz(slug: string): Promise<KsiazkaPelna | null> {
  const { data, error } = await baza
    .from('ksiazki')
    .select(
      'id, slug, tytul, podtytul, autor_tekst, okladka_url, opis, isbn, rok, ' +
        'cena_min, ofert, formaty, indeksowalna, bb_oid, ceny_sprawdzone, api_sprawdzone, klikniete, ' +
      'wydawnictwa(slug, nazwa), ksiazka_kategoria(kategorie(slug, nazwa)), ' +
      'ksiazka_autor(kolejnosc, autorzy(slug, nazwa)), ' +
        'oferty(id, format, cena, cena_katalogowa, url, zebrano, sklepy(nazwa, logo_url, abonament))'
    )
    .eq('slug', slug)
    // Wycofane oferty zostaja w bazie ze stara cena - nie wolno ich pokazac.
    .eq('oferty.dostepna', true)
    .maybeSingle();

  if (error) {
    console.error('Strona ksiazki', slug, '-', error.message);
  }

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
  const od = zl(najnizszaCena(bezStarych(oferty)));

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

  const autorzy = (k.ksiazka_autor ?? [])
    .filter((x) => x.autorzy)
    .sort((a, b) => a.kolejnosc - b.kolejnosc)
    .map((x) => x.autorzy!);

  const oferty = (k.oferty ?? []).slice().sort((a, b) => a.cena - b.cena);
  const najtaniej = najnizszaCena(bezStarych(oferty));
  const najdrozej = najwyzszaCena(bezStarych(oferty));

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

  // Oferty w ksztalcie, ktorego oczekuje komponent zakladek.
  const doWidoku: OfertaWidok[] = oferty.map((o) => ({
    id: o.id,
    format: o.format,
    cena: o.cena,
    url: o.url,
    sklep: o.sklepy?.nazwa ?? 'Księgarnia',
    logo: o.sklepy?.logo_url ?? null,
    abonament: o.sklepy?.abonament ?? false,
    staraZ: staraCena(o.zebrano) ? dzien(o.zebrano) : null,
  }));
  const grupy = pogrupuj(doWidoku);

  // Feedy daja jeden gatunek na pozycje, wiec bierzemy pierwszy wpis.
  const gatunek = k.ksiazka_kategoria?.find((x) => x.kategorie)?.kategorie ?? null;

  /*
   * DOCIAGNIECIE OFERT PRZY PIERWSZYM WEJSCIU.
   *
   * Strona renderuje sie natychmiast z tym, co mamy. Zaraz po jej
   * wyswietleniu przegladarka prosi o odswiezenie, a gdy nowe oferty
   * dojda, lista podmienia sie sama po 1-3 sekundach.
   *
   * Stara wersja serwisu pobierala ceny PRZED pokazaniem strony:
   * czytelnik czekal na odpowiedz partnera 600-2800 ms patrzac na
   * pusta przegladarke, a cron podgrzewal cache wlasnie po to, zeby
   * tego uniknac. Tutaj nie czeka nikt, a komplet ofert i tak jest
   * przy PIERWSZYM wejsciu.
   *
   * Dlaczego nie after() po stronie serwera, jak bylo wczesniej:
   * tamto dzialalo juz po wyslaniu odpowiedzi, wiec swieze oferty
   * widzial dopiero NASTEPNY odwiedzajacy. O tym, czy pora pytac,
   * decyduje przegladarka (components/Odswiezacz.tsx).
   */

  return (
    <article className="py-4">
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(daneStrukturalne) }}
      />

      <div className="flex flex-col gap-7 sm:flex-row sm:gap-9">
        <div
          className="h-72 w-48 shrink-0 overflow-hidden"
          style={{ background: 'var(--tlo-panel)' }}
        >
          {k.okladka_url ? (
            /* eslint-disable-next-line @next/next/no-img-element */
            <img
              src={adresOkladki(k.okladka_url) ?? k.okladka_url}
              alt=""
              className="h-full w-full object-cover"
              /* Okladka jest najwiekszym obrazem nad zagieciem, wiec
                 nigdy lazy - to ona decyduje o odczuciu szybkosci. */
              fetchPriority="high"
              decoding="async"
            />
          ) : null}
        </div>

        <div className="min-w-0 flex-1">
          <h1 className="display text-[2rem] font-semibold leading-[1.1] sm:text-[2.5rem]">
            {k.tytul}
          </h1>
          {k.podtytul ? (
            <p className="display mt-1 text-xl" style={{ color: 'var(--tekst-2)' }}>
              {k.podtytul}
            </p>
          ) : null}

          {/*
            * Nazwisko prowadzi na strone autora.
            *
            * Powiazania bierzemy z tabeli, nie z pola tekstowego: tam
            * autorzy sa juz rozbici na osoby i maja wlasne adresy.
            * Gdy powiazan brak - bo autor jest zbiorowy albo pozycja
            * czeka na przetworzenie - pokazujemy sam tekst, zamiast
            * odnosnika prowadzacego donikad.
            */}
          {autorzy.length > 0 ? (
            <p className="mt-3 text-lg">
              {autorzy.map((a, i) => (
                <span key={a.slug}>
                  {i > 0 ? ', ' : ''}
                  <Link
                    href={`/autor/${a.slug}`}
                    className="underline underline-offset-4 decoration-1 hover:decoration-2"
                  >
                    {a.nazwa}
                  </Link>
                </span>
              ))}
            </p>
          ) : k.autor_tekst ? (
            <p className="mt-3 text-lg">{k.autor_tekst}</p>
          ) : null}

          {/*
           * Podsumowanie cen. Najnizsza kwota jest tu najwieksza
           * liczba na stronie - po to ludzie tu przychodza. Zakres
           * obok mowi, ile mozna przeplacic, nie siegajac dalej.
           */}
          {najtaniej !== null ? (
            <div className="mt-7">
              {/*
                * Zolta naklejka, ta sama co przy najtanszej ofercie
                * w zakladkach nizej. Jeden sposob oznaczania w calym
                * serwisie, nie drugi wymyslony tutaj.
                */}
              <span className="naklejka inline-block px-2 py-0.5 text-sm font-medium">
                Najtaniej
              </span>
              <p className="kwota display mt-2 text-[2.75rem] font-semibold leading-none">
                {zl(najtaniej)}
              </p>
              <p className="mt-3 text-sm" style={{ color: 'var(--tekst-2)' }}>
                {oferty.length} {odmianaOfert(oferty.length)}
                {najdrozej !== null && najdrozej > najtaniej ? (
                  <>
                    , najdroższa{' '}
                    <span className="kwota font-medium" style={{ color: 'var(--uwaga)' }}>
                      {zl(najdrozej)}
                    </span>
                  </>
                ) : null}
              </p>
              {/*
                * Roznica slownie. Czerwona kwota mowi "tyle kosztuje
                * najdrozej", ale pracuje dopiero wtedy, gdy obok stoi,
                * ile sie na tym traci. Ponizej zlotowki nie pokazujemy -
                * "taniej o 0,30 zl" osmiesza obietnice.
                */}
              {najdrozej !== null && najdrozej - najtaniej >= 1 ? (
                <p className="mt-1 text-sm font-medium" style={{ color: 'var(--taniej)' }}>
                  Oszczędzasz {zl(najdrozej - najtaniej)}
                </p>
              ) : null}
            </div>
          ) : (
            <p className="mt-7" style={{ color: 'var(--tekst-2)' }}>
              Na razie bez ofert. Dodaj tytuł do obserwowanych, a sprawdzę
              za Ciebie.
            </p>
          )}
        </div>
      </div>

      <Odswiezacz
        slug={k.slug}
        sprawdzone={k.api_sprawdzone}
        klikniete={k.klikniete}
        narysowano={Date.now()}
        wlaczone={DOCIAGANIE_WLACZONE && k.indeksowalna}
      />

      <ZakladkiOfert grupy={grupy} />

      {k.opis ? (
        <section className="mt-12 max-w-[62ch]">
          <h2
            className="display border-b pb-3 text-sm font-semibold"
            style={{ borderColor: 'var(--linia)' }}
          >
            Opis
          </h2>
          <div className="mt-4 space-y-4 leading-relaxed">
            {k.opis.split('\n').filter(Boolean).map((akapit, i) => (
              <p key={i}>{akapit}</p>
            ))}
          </div>
        </section>
      ) : null}

      {/*
        * SZCZEGOLY WYDANIA.
        *
        * Dwa zadania naraz. Czytelnikowi mowia, ktore to wydanie -
        * przy ksiazce dostepnej w kilkunastu wersjach to realna
        * informacja. Serwisowi daja odnosniki do stron wydawnictwa
        * i gatunku, bez ktorych te strony sa wyspami: Google trafia
        * na nie tylko przez mape, a nie przez tresc.
        *
        * Pokazujemy sekcje tylko wtedy, gdy mamy co w niej napisac.
        */}
      {k.wydawnictwa || gatunek || k.rok || k.isbn ? (
        <section className="mt-12 max-w-[62ch]">
          <h2
            className="display border-b pb-3 text-sm font-semibold"
            style={{ borderColor: 'var(--linia)' }}
          >
            Szczegóły wydania
          </h2>
          <dl className="mt-4 grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
            {k.wydawnictwa ? (
              <>
                <dt style={{ color: 'var(--tekst-2)' }}>Wydawnictwo</dt>
                <dd>
                  <Link
                    href={`/wydawnictwo/${k.wydawnictwa.slug}`}
                    className="hover:underline underline-offset-4"
                  >
                    {k.wydawnictwa.nazwa}
                  </Link>
                </dd>
              </>
            ) : null}
            {gatunek ? (
              <>
                <dt style={{ color: 'var(--tekst-2)' }}>Gatunek</dt>
                <dd>
                  <Link
                    href={`/kategoria/${gatunek.slug}`}
                    className="hover:underline underline-offset-4"
                  >
                    {gatunek.nazwa}
                  </Link>
                </dd>
              </>
            ) : null}
            {k.rok ? (
              <>
                <dt style={{ color: 'var(--tekst-2)' }}>Rok wydania</dt>
                <dd className="kwota">{k.rok}</dd>
              </>
            ) : null}
            {k.isbn ? (
              <>
                <dt style={{ color: 'var(--tekst-2)' }}>ISBN</dt>
                <dd className="kwota">{k.isbn}</dd>
              </>
            ) : null}
          </dl>
        </section>
      ) : null}
    </article>
  );
}
