'use client';

import { useEffect, useRef } from 'react';
import { useRouter } from 'next/navigation';

/**
 * Dociąga oferty zaraz po wyświetleniu strony i odświeża listę,
 * gdy coś dojdzie.
 *
 * ŚWIADOMIE BEZ KOMUNIKATU O ŁADOWANIU. Czytelnik widzi prawdziwe,
 * aktualne ceny od pierwszej sekundy - to nie jest stan przejściowy,
 * który trzeba tłumaczyć. Kręcące się kółko kazałoby czekać na coś,
 * co może w ogóle nie przyjść: przy połowie tytułów API nie zna
 * numeru i lista zostaje taka, jaka była.
 *
 * Gdy nowe oferty dochodzą, lista podmienia się sama po 1-3 sekundach.
 */
export function Odswiezacz({ slug }: { slug: string }) {
  const router = useRouter();
  const juz = useRef(false);

  useEffect(() => {
    // React w trybie ścisłym uruchamia efekty dwa razy; bez tej blokady
    // poszłyby dwa zapytania do API o tę samą książkę.
    if (juz.current) return;
    juz.current = true;

    const przerwij = new AbortController();

    (async () => {
      try {
        const odp = await fetch(`/api/odswiez/${encodeURIComponent(slug)}`, {
          method: 'POST',
          signal: przerwij.signal,
        });
        if (!odp.ok) return;
        const { dopisanych } = (await odp.json()) as { dopisanych: number };
        if (dopisanych > 0) router.refresh();
      } catch {
        // Cisza jest tu właściwa: strona działa i pokazuje prawdziwe
        // ceny. Nieudane dociągnięcie nie jest niczym, o czym czytelnik
        // musi wiedzieć - nocne odświeżanie i tak do tej pozycji wróci.
      }
    })();

    return () => przerwij.abort();
  }, [slug, router]);

  return null;
}
