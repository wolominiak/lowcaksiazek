'use client';

import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Przewijana czesc szyny, ze strzalkami zamiast paska.
 *
 * Pasek przewijania pod rzedem okladek dzialal, ale wygladal jak
 * element formularza wpuszczony miedzy tresc - i na stronie glownej
 * bylo go widac trzy razy. Strzalki mowia to samo ("lista idzie
 * dalej"), tylko ciszej.
 *
 * Przewijanie natywne ZOSTAJE: palec na telefonie, shift z kolkiem
 * myszy i klawiatura dzialaja jak dotad. Strzalki sa dodatkiem dla
 * myszy, nie jedyna droga - dlatego sam pasek chowamy stylem, a nie
 * blokujemy przewijania.
 */
export function SzynaPasek({ children }: { children: React.ReactNode }) {
  const szyna = useRef<HTMLDivElement>(null);
  const [wLewo, ustawWLewo] = useState(false);
  const [wPrawo, ustawWPrawo] = useState(false);

  const zmierz = useCallback(() => {
    const el = szyna.current;
    if (!el) return;
    // Jeden piksel zapasu: przegladarki potrafia zwrocic ulamkowe
    // szerokosci i strzalka migalaby na samym koncu listy.
    ustawWLewo(el.scrollLeft > 1);
    ustawWPrawo(el.scrollLeft + el.clientWidth < el.scrollWidth - 1);
  }, []);

  useEffect(() => {
    zmierz();
    const el = szyna.current;
    if (!el) return;

    el.addEventListener('scroll', zmierz, { passive: true });
    window.addEventListener('resize', zmierz);

    // Okladki dochodza po zaladowaniu obrazkow, wiec szerokosc
    // zawartosci zmienia sie juz po pierwszym pomiarze.
    const obserwator = new ResizeObserver(zmierz);
    obserwator.observe(el);

    return () => {
      el.removeEventListener('scroll', zmierz);
      window.removeEventListener('resize', zmierz);
      obserwator.disconnect();
    };
  }, [zmierz]);

  function przesun(kierunek: -1 | 1) {
    const el = szyna.current;
    if (!el) return;

    const mniejRuchu =
      typeof window !== 'undefined' &&
      window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    el.scrollBy({
      left: kierunek * el.clientWidth * 0.8,
      behavior: mniejRuchu ? 'auto' : 'smooth',
    });
  }

  return (
    <div className="relative">
      <div
        ref={szyna}
        className="bez-paska -mx-5 overflow-x-auto overflow-y-hidden px-5 pt-5"
      >
        <div className="flex gap-5 pb-2">{children}</div>
      </div>

      {([-1, 1] as const).map((kierunek) => {
        const widoczna = kierunek === -1 ? wLewo : wPrawo;
        return (
          <button
            key={kierunek}
            type="button"
            onClick={() => przesun(kierunek)}
            aria-label={kierunek === -1 ? 'Przewiń w lewo' : 'Przewiń w prawo'}
            /*
             * Poza zasiegiem klawiatury i czytnikow, gdy nie ma czego
             * przewijac - przycisk, ktory nic nie robi, jest gorszy
             * niz jego brak.
             */
            tabIndex={widoczna ? 0 : -1}
            aria-hidden={!widoczna}
            className={
              'absolute top-1/2 hidden h-9 w-9 -translate-y-1/2 items-center justify-center ' +
              'rounded-full border transition-opacity sm:flex ' +
              (kierunek === -1 ? 'left-0' : 'right-0') +
              (widoczna ? ' opacity-100' : ' pointer-events-none opacity-0')
            }
            style={{
              borderColor: 'var(--linia)',
              background: 'var(--tlo)',
              color: 'var(--tekst)',
              /*
               * Cien ma tu zadanie, nie jest ozdoba: przycisk plywa
               * NAD okladkami i bez odsuniecia zlewa sie z obrazkiem,
               * na ktorym akurat stoi.
               */
              boxShadow: '0 1px 6px rgba(16, 24, 40, 0.18)',
            }}
          >
            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
              <path
                d={kierunek === -1 ? 'M10 3 L5 8 L10 13' : 'M6 3 L11 8 L6 13'}
                fill="none"
                stroke="currentColor"
                strokeWidth="1.75"
                strokeLinecap="round"
                strokeLinejoin="round"
              />
            </svg>
          </button>
        );
      })}
    </div>
  );
}
