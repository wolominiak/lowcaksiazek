import type { Metadata } from 'next';
import { notFound, permanentRedirect } from 'next/navigation';
import { baza } from '@/lib/supabase';
import { PODPISY_FORMATOW, zlotowki } from '@/lib/format';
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
        'cena_min, ofert, formaty, ' +
        'oferty(id, format, cena, cena_katalogowa, url, sklepy(nazwa, abonament))'
    )
    .eq('slug', slug)
    .maybeSingle();

  return (data as unknown as KsiazkaPelna) ?? null;
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  const k = await pobierz(slug);
  if (!k) return { title: 'Nie znaleziono' };

  const autor = k.autor_tekst ? ` - ${k.autor_tekst}` : '';
  return {
    title: `${k.tytul}${autor} - porównanie cen`,
    description: k.cena_min
      ? `${k.tytul}${autor}. Najniższa cena ${zlotowki(k.cena_min)} spośród ${k.ofert} ofert.`
      : `${k.tytul}${autor}. Porównanie cen w księgarniach.`,
    alternates: { canonical: `/ksiazka/${k.slug}` },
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

  const wgFormatu = new Map<Format, Oferta[]>();
  for (const o of oferty) {
    const lista = wgFormatu.get(o.format) ?? [];
    lista.push(o);
    wgFormatu.set(o.format, lista);
  }

  return (
    <article className="py-4">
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

          {k.cena_min !== null ? (
            <p className="mt-4 text-2xl font-bold" style={{ color: 'var(--color-zielen)' }}>
              od {zlotowki(k.cena_min)}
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
                  <span className="font-semibold">{zlotowki(o.cena)}</span>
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
