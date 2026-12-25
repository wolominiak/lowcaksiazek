'use client';

import { useState } from 'react';
import type { Format } from '@/lib/supabase';
import type { Grupa } from '@/lib/oferty';
import { PODPISY_FORMATOW, zl, odmianaOfert } from '@/lib/format';

export function ZakladkiOfert({ grupy }: { grupy: Grupa[] }) {
  const [czynna, ustawCzynna] = useState<Format>(grupy[0]?.format ?? 'papier');

  if (grupy.length === 0) return null;

  return (
    <section className="mt-10">
      {/*
       * Zakladki jako plaska szyna, bez teczek i bez cieni. Czynna
       * zakladka jest podkreslona grubo i ciemno - roznica jest
       * widoczna takze wtedy, gdy ktos nie rozpoznaje kolorow.
       */}
      <div
        role="tablist"
        aria-label="Formaty"
        /*
         * overflow-y-hidden jest tu KONIECZNE. Przy samym overflow-x
         * przegladarka podnosi overflow-y z "visible" do "auto" -
         * i przy zakladkach, ktore wystaja o te -1px marginesu,
         * pokazywala pionowy suwak obok dwoch pozycji.
         */
        className="bez-paska flex gap-7 overflow-x-auto overflow-y-hidden border-b"
        style={{ borderColor: 'var(--linia)' }}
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
              className="shrink-0 pb-3 text-left"
              style={{
                borderBottom: wybrana ? '3px solid var(--tekst)' : '3px solid transparent',
                marginBottom: '-1px',
                color: wybrana ? 'var(--tekst)' : 'var(--tekst-2)',
              }}
            >
              <span className="block font-semibold">{PODPISY_FORMATOW[g.format]}</span>
              <span className="kwota mt-0.5 block text-sm">
                od {zl(g.najtansza)}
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
      {grupy.map((g) => {
        // Przy jednej ofercie w formacie slowo "najtaniej" nic nie
        // znaczy - nie ma z czym porownac. Wyroznienie pojawia sie
        // tylko tam, gdzie faktycznie jest wybor.
        const jestWybor = g.oferty.length > 1;

        return (
          <div
            key={g.format}
            role="tabpanel"
            id={`panel-${g.format}`}
            aria-labelledby={`zakladka-${g.format}`}
            hidden={g.format !== czynna}
            className="pt-2"
          >
            <h2 className="sr-only">
              {PODPISY_FORMATOW[g.format]} - {g.oferty.length}{' '}
              {odmianaOfert(g.oferty.length)}
            </h2>

            <ul>
              {g.oferty.map((o, i) => {
                const najtansza = jestWybor && i === 0;
                return (
                  <li key={o.id} className="border-b" style={{ borderColor: 'var(--linia)' }}>
                    <a
                      /*
                       * Przez wlasna domene, NIGDY wprost do sklepu:
                       * prowizje naliczaja tylko linki partnerskie
                       * z BUY.BOX, budowane w chwili klikniecia.
                       */
                      href={`/go/${o.id}`}
                      target="_blank"
                      rel="nofollow sponsored noopener"
                      className="group flex items-center gap-4 py-4 transition-colors hover:bg-[var(--tlo-panel)]"
                    >
                      {o.logo ? (
                        /* eslint-disable-next-line @next/next/no-img-element */
                        <img
                          src={o.logo}
                          alt=""
                          width={28}
                          height={28}
                          loading="lazy"
                          decoding="async"
                          className="h-7 w-7 shrink-0 object-contain"
                        />
                      ) : (
                        <span
                          aria-hidden="true"
                          className="display flex h-7 w-7 shrink-0 items-center justify-center text-sm font-semibold"
                          style={{ background: 'var(--tlo-panel)' }}
                        >
                          {(o.sklep[0] ?? '?').toUpperCase()}
                        </span>
                      )}

                      <span className="min-w-0 flex-1">
                        <span className="block truncate font-medium group-hover:underline underline-offset-4">
                          {o.sklep}
                        </span>
                        {o.abonament ? (
                          <span className="block text-sm" style={{ color: 'var(--tekst-2)' }}>
                            w ramach abonamentu
                          </span>
                        ) : null}
                        {o.staraZ ? (
                          <span className="block text-sm" style={{ color: 'var(--tekst-2)' }}>
                            cena z {o.staraZ}
                          </span>
                        ) : null}
                      </span>

                      {/*
                       * Jedyne miejsce w serwisie z zoltym tlem.
                       * Gdyby zolty pojawial sie gdziekolwiek indziej,
                       * przestalby znaczyc "tutaj najtaniej".
                       */}
                      <span className="shrink-0 text-right">
                        <span
                          className={`kwota inline-block text-xl font-semibold leading-tight ${
                            najtansza ? 'naklejka px-2 py-0.5' : ''
                          }`}
                        >
                          {zl(o.cena)}
                        </span>
                        {najtansza ? (
                          <span className="mt-1 block text-xs" style={{ color: 'var(--tekst-2)' }}>
                            najtaniej
                          </span>
                        ) : null}
                      </span>
                    </a>
                  </li>
                );
              })}
            </ul>
          </div>
        );
      })}
    </section>
  );
}
