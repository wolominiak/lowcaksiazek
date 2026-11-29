import Link from 'next/link';
import { zl } from '@/lib/format';
import { adresOkladki } from '@/lib/okladki';

export type PozycjaOkladkowa = {
  slug: string;
  tytul: string;
  autor_tekst: string | null;
  okladka_url: string | null;
  cena: number | null;
  ofert?: number | null;
};

/**
 * Karta oparta na okladce - do szyn na stronie glownej i do list.
 *
 * SWIADOMIE BEZ: gwiazdek z ocena, plakietki "Premiera" i procentu
 * przeceny. Konkurencja to ma, ale my nie mamy pod tym zadnych danych:
 * ocen nie zbieramy, daty premiery nie ma w zadnym feedzie, a cena
 * katalogowa jest pusta we wszystkich ofertach. Narysowanie tych
 * elementow z niczego to pierwszy krok do serwisu, ktoremu nie da sie
 * wierzyc w cenach - czyli w jedynej rzeczy, ktora tu sprzedajemy.
 */
export function KartaOkladki({ k, szerokosc = 'w-40' }: { k: PozycjaOkladkowa; szerokosc?: string }) {
  return (
    <Link href={`/ksiazka/${k.slug}`} className={`group block shrink-0 ${szerokosc}`}>
      <div
        className="relative mb-3 aspect-[2/3] overflow-hidden"
        style={{ background: 'var(--tlo-panel)' }}
      >
        {k.okladka_url ? (
          /* eslint-disable-next-line @next/next/no-img-element */
          <img
            src={adresOkladki(k.okladka_url) ?? k.okladka_url}
            alt=""
            loading="lazy"
            decoding="async"
            className="h-full w-full object-cover transition-transform duration-200 group-hover:scale-[1.03]"
          />
        ) : null}
      </div>

      {/*
       * Stale wysokosci tytulu i autora, zeby CENY W CALYM RZEDZIE
       * staly na jednej wysokosci. Bez tego tytul zajmujacy jedna
       * linie podnosi swoja cene wyzej niz sasiednie i kolumna kwot
       * przestaje sie czytac jako kolumna - a to jedyna rzecz,
       * po ktora ludzie tu przychodza.
       */}
      <h3 className="display line-clamp-2 min-h-[2.6em] text-[0.9375rem] font-semibold leading-snug group-hover:underline underline-offset-4">
        {k.tytul}
      </h3>
      <p className="mt-0.5 line-clamp-1 min-h-[1.25rem] text-sm" style={{ color: 'var(--tekst-2)' }}>
        {k.autor_tekst ?? ''}
      </p>
      {k.cena !== null && k.cena !== undefined ? (
        <p className="kwota mt-1.5 font-semibold">{zl(k.cena)}</p>
      ) : null}
    </Link>
  );
}
