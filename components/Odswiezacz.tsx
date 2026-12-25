'use client';

import { useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { pora } from '@/lib/swiezosc';

/** Tyle zyje strona w pamieci Vercela (revalidate) plus minuta zapasu. */
const WAZNOSC = 61 * 60_000;

/**
 * Pilnuje, zeby czytelnik zobaczyl aktualne ceny, a nie zapamietana strone.
 *
 * Decyzja zapada w przegladarce, nie przy rysowaniu strony: Vercel oddaje
 * pierwszemu gosciowi stara wersje, chocby sprzed tygodnia, a nowa rysuje
 * dopiero w tle.
 *
 *  - ceny dawno niesprawdzane: prosimy o nie ksiegarnie i podmieniamy liste,
 *  - ceny w bazie swieze, ale strona stara: tylko podmieniamy liste.
 *
 * SWIADOMIE BEZ KOMUNIKATU O LADOWANIU: przy polowie tytulow API nie zna
 * numeru i lista zostaje taka, jaka byla.
 */
export function Odswiezacz({ slug, sprawdzone, klikniete, narysowano, wlaczone }: {
  slug: string;
  sprawdzone: string | null;
  klikniete: string | null;
  narysowano: number;
  wlaczone: boolean;
}) {
  const router = useRouter();

  useEffect(() => {
    let koniec = false;
    const zegary: ReturnType<typeof setTimeout>[] = [];
    const podmien = () => {
      if (koniec) return;
      // Vercel potrzebuje chwili, zeby zapomniec stara strone. Drugi raz na wszelki wypadek.
      for (const ms of [1200, 5000]) zegary.push(setTimeout(() => router.refresh(), ms));
    };

    (async () => {
      let dopisanych = 0;
      if (wlaczone && pora(sprawdzone, klikniete)) {
        try {
          const odp = await fetch(`/api/odswiez/${encodeURIComponent(slug)}`, { method: 'POST' });
          if (odp.ok) ({ dopisanych } = (await odp.json()) as { dopisanych: number });
        } catch {
          // Strona dziala dalej, a nocne odswiezanie i tak do tej pozycji wroci.
        }
      }
      if (dopisanych > 0 || Date.now() - narysowano > WAZNOSC) podmien();
    })();

    return () => {
      koniec = true;
      zegary.forEach(clearTimeout);
    };
    // Tylko raz na wejscie na ksiazke: podmiana listy zmienia pozostale
    // wartosci i bez tego uruchamialaby odswiezanie od nowa.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [slug]);

  return null;
}
