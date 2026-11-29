'use client';

import { useState } from 'react';
import type { Format } from '@/lib/supabase';
import { PODPISY_FORMATOW, zl, odmianaOfert } from '@/lib/format';

export type OfertaWidok = {
  id: number;
  format: Format;
  cena: number;
  url: string;
  sklep: string;
  logo: string | null;
  abonament: boolean;
};

export type Grupa = {
  format: Format;
  oferty: OfertaWidok[];
  najtansza: number;
};

/**
 * Kolejnosc zakladek - stala, niezalezna od cen.
 *
 * Pierwsza dostepna otwiera sie domyslnie, czyli zwykle papier.
 * Kusi, zeby otwierac te z najnizsza cena, ale wtedy uzytkownik
 * szukajacy ksiazki papierowej trafia na audiobook i musi sie cofac.
 * Kolejnosc stala jest przewidywalna.
 */
const KOLEJNOSC: Format[] = ['papier', 'ebook', 'audiobook', 'uzywana'];

export function pogrupuj(oferty: OfertaWidok[]): Grupa[] {
  const grupy: Grupa[] = [];
  for (const format of KOLEJNOSC) {
    const lista = oferty
      .filter((o) => o.format === format)
      .sort((a, b) => a.cena - b.cena);
    if (lista.length === 0) continue;
    grupy.push({ format, oferty: lista, najtansza: lista[0].cena });
  }
  return grupy;
}

export function ZakladkiOfert({ grupy }: { grupy: Grupa[] }) {
  const [czynna, ustawCzynna] = useState<Format>(grupy[0]?.format ?? 'papier');

  if (grupy.length === 0) return null;

  return (
    <section className="mt-8">
      <div
        role="tablist"
        aria-label="Formaty"
        className="flex flex-wrap gap-2 border-b pb-px"
        style={{ borderColor: 'var(--ramka)' }}
      >
        {grupy.map((g) => {
          const wybrana = g.format === czynna;
          return (
            <button
              key={g.format}
              type="button"
              role="tab"
              id={`zakladka-${g.format}`}
              aria-selected={wybrana}
              aria-controls={`panel-${g.format}`}
              onClick={() => ustawCzynna(g.format)}
              className="rounded-t-lg px-4 py-3 text-left transition-colors"
              style={{
                background: wybrana ? 'var(--karta)' : 'transparent',
                borderBottom: wybrana
                  ? '2px solid var(--color-akcent)'
                  : '2px solid transparent',
                color: wybrana ? 'var(--tekst)' : 'var(--tekst-slaby)',
              }}
            >
              <span className="block font-medium">{PODPISY_FORMATOW[g.format]}</span>
              <span className="block text-xs">
                {g.oferty.length} {odmianaOfert(g.oferty.length)} &middot; od {zl(g.najtansza)}
              </span>
            </button>
          );
        })}
      </div>

      {/*
        Wszystkie panele sa w HTML, nieczynne tylko ukryte atrybutem
        hidden. Dzieki temu wyszukiwarki widza komplet ofert, a nie
        wylacznie te z pierwszej zakladki.
      */}
      {grupy.map((g) => (
        <div
          key={g.format}
          role="tabpanel"
          id={`panel-${g.format}`}
          aria-labelledby={`zakladka-${g.format}`}
          hidden={g.format !== czynna}
          className="pt-5"
        >
          <h2 className="tytul text-lg font-bold mb-3">
            {PODPISY_FORMATOW[g.format]} - {g.oferty.length}{' '}
            {odmianaOfert(g.oferty.length)}
          </h2>

          <ul className="space-y-2">
            {g.oferty.map((o, i) => (
              <li key={o.id}>
                <a
                  href={o.url}
                  target="_blank"
                  rel="nofollow sponsored noopener"
                  className="flex items-center justify-between gap-4 rounded-lg border p-3 transition-shadow hover:shadow-md"
                  style={{
                    borderColor: i === 0 ? 'var(--color-zielen)' : 'var(--ramka)',
                    background: 'var(--karta)',
                  }}
                >
                  <span className="flex min-w-0 items-center gap-3">
                    {o.logo ? (
                      /* eslint-disable-next-line @next/next/no-img-element */
                      <img
                        src={o.logo}
                        alt=""
                        width={24}
                        height={24}
                        loading="lazy"
                        decoding="async"
                        className="h-6 w-6 shrink-0 rounded object-contain"
                      />
                    ) : (
                      <span
                        aria-hidden="true"
                        className="flex h-6 w-6 shrink-0 items-center justify-center rounded text-xs font-bold"
                        style={{ background: 'var(--color-papier-ciemny)', color: 'var(--color-atrament)' }}
                      >
                        {(o.sklep[0] ?? '?').toUpperCase()}
                      </span>
                    )}
                    <span className="truncate font-medium">{o.sklep}</span>
                    {i === 0 ? (
                      <span
                        className="shrink-0 rounded px-2 py-0.5 text-xs font-medium text-white"
                        style={{ background: 'var(--color-zielen)' }}
                      >
                        najtaniej
                      </span>
                    ) : null}
                  </span>

                  <span className="shrink-0 text-right">
                    <span className="block font-semibold">{zl(o.cena)}</span>
                    {o.abonament ? (
                      <span className="block text-xs" style={{ color: 'var(--tekst-slaby)' }}>
                        cena abonamentu
                      </span>
                    ) : null}
                  </span>
                </a>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </section>
  );
}
