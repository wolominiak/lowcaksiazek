import Link from 'next/link';
import type { Ksiazka } from '@/lib/supabase';
import { PODPISY_FORMATOW, zl, odmianaOfert } from '@/lib/format';
import { adresOkladki } from '@/lib/okladki';

/**
 * Pozycja na liscie.
 *
 * Swiadomie RZAD, nie kafelek. Listy w tym serwisie czyta sie po to,
 * zeby porownac ceny - a ceny porownuje sie w kolumnie, jedna pod
 * druga. W siatce identycznych kafelkow kwota ladowalaby za kazdym
 * razem w innym miejscu i trzeba by jej szukac wzrokiem.
 */
export function KartaKsiazki({ k }: { k: Ksiazka }) {
  return (
    <Link
      href={`/ksiazka/${k.slug}`}
      className="group flex items-start gap-4 border-b py-5 transition-colors"
      style={{ borderColor: 'var(--linia)' }}
    >
      <div
        className="h-24 w-16 shrink-0 overflow-hidden"
        style={{ background: 'var(--tlo-panel)' }}
      >
        {k.okladka_url ? (
          /* eslint-disable-next-line @next/next/no-img-element */
          <img
            src={adresOkladki(k.okladka_url) ?? k.okladka_url}
            alt=""
            className="h-full w-full object-cover"
            loading="lazy"
            decoding="async"
          />
        ) : null}
      </div>

      <div className="min-w-0 flex-1">
        <h3 className="display text-[1.0625rem] font-semibold leading-snug group-hover:underline underline-offset-4 decoration-2">
          {k.tytul}
        </h3>
        {k.autor_tekst ? (
          <p className="mt-0.5 text-sm" style={{ color: 'var(--tekst-2)' }}>
            {k.autor_tekst}
          </p>
        ) : null}

        {k.formaty?.length ? (
          <p className="mt-2 text-sm" style={{ color: 'var(--tekst-2)' }}>
            {k.formaty.map((f) => PODPISY_FORMATOW[f]).join(', ')}
          </p>
        ) : null}
      </div>

      {/*
       * Kolumna cen. Stala szerokosc i wyrownanie do prawej, zeby
       * kwoty na calej liscie staly jedna pod druga.
       */}
      {k.cena_min !== null ? (
        <div className="w-24 shrink-0 text-right">
          <span className="kwota block text-lg font-semibold leading-none">
            {zl(k.cena_min)}
          </span>
          <span className="mt-1 block text-xs" style={{ color: 'var(--tekst-2)' }}>
            {k.ofert > 1 ? `${k.ofert} ${odmianaOfert(k.ofert)}` : 'jedna oferta'}
          </span>
        </div>
      ) : null}
    </Link>
  );
}
