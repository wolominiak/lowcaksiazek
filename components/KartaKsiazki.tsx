import Link from 'next/link';
import type { Ksiazka } from '@/lib/supabase';
import { PODPISY_FORMATOW, zlotowki } from '@/lib/format';

export function KartaKsiazki({ k }: { k: Ksiazka }) {
  return (
    <Link
      href={`/ksiazka/${k.slug}`}
      className="group flex gap-4 rounded-xl border p-4 transition-shadow hover:shadow-md"
      style={{ borderColor: 'var(--ramka)', background: 'var(--karta)' }}
    >
      <div
        className="h-28 w-20 shrink-0 overflow-hidden rounded"
        style={{ background: 'var(--color-papier-ciemny)' }}
      >
        {k.okladka_url ? (
          /* eslint-disable-next-line @next/next/no-img-element */
          <img
            src={k.okladka_url}
            alt=""
            className="h-full w-full object-cover"
            loading="lazy"
          />
        ) : null}
      </div>

      <div className="min-w-0 flex-1">
        <h3 className="tytul text-lg leading-snug group-hover:underline underline-offset-4">
          {k.tytul}
        </h3>
        {k.podtytul ? (
          <p className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
            {k.podtytul}
          </p>
        ) : null}
        {k.autor_tekst ? (
          <p className="mt-1 text-sm" style={{ color: 'var(--tekst-slaby)' }}>
            {k.autor_tekst}
          </p>
        ) : null}

        <div className="mt-2 flex flex-wrap items-baseline gap-x-3 gap-y-1">
          {k.cena_min !== null ? (
            <span className="text-lg font-semibold" style={{ color: 'var(--color-zielen)' }}>
              od {zlotowki(k.cena_min)}
            </span>
          ) : null}
          {k.ofert > 0 ? (
            <span className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
              {k.ofert} {k.ofert === 1 ? 'oferta' : 'ofert'}
            </span>
          ) : null}
        </div>

        {k.formaty?.length ? (
          <div className="mt-2 flex flex-wrap gap-1.5">
            {k.formaty.map((f) => (
              <span
                key={f}
                className="rounded px-2 py-0.5 text-xs"
                style={{ background: 'var(--color-papier-ciemny)', color: 'var(--color-atrament)' }}
              >
                {PODPISY_FORMATOW[f]}
              </span>
            ))}
          </div>
        ) : null}
      </div>
    </Link>
  );
}
