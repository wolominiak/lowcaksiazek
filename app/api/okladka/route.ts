import { hostDozwolony } from '@/lib/okladki';

/**
 * Posrednik dla okladek z serwerow ksiegarn.
 *
 * Patrz lib/okladki.ts po powody. Tutaj licza sie trzy rzeczy:
 * lista hostow (bez niej to otwarty posrednik), limit czasu (zeby
 * wolny serwer ksiegarni nie trzymal naszej funkcji) i dlugi cache
 * (zeby ten sam plik szedl do zrodla raz, a nie przy kazdej odslonie).
 */
export const revalidate = false;

/** Po tylu sekundach odpuszczamy - wolny serwer nie blokuje funkcji. */
const LIMIT_SEKUND = 8;

/** Rok. Okladka pod danym adresem sie nie zmienia; nowa dostaje nowy adres. */
const CACHE = 'public, max-age=31536000, s-maxage=31536000, immutable';

export async function GET(zadanie: Request) {
  const adres = new URL(zadanie.url).searchParams.get('a') ?? '';

  if (!hostDozwolony(adres)) {
    return new Response('Niedozwolony adres', { status: 400 });
  }

  const stoper = AbortSignal.timeout(LIMIT_SEKUND * 1000);

  try {
    const odp = await fetch(adres, {
      signal: stoper,
      headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
      cache: 'force-cache',
    });

    if (!odp.ok || !odp.body) {
      return new Response('Zrodlo odpowiedzialo ' + odp.status, { status: 502 });
    }

    /*
     * Tylko obrazki. Bez tego sprawdzenia trasa oddawalaby wszystko,
     * co da sie pobrac z tych hostow - czyli bylaby posrednikiem
     * tresci, a nie okladek.
     */
    const typ = odp.headers.get('content-type') ?? '';
    if (!typ.startsWith('image/')) {
      return new Response('To nie jest obrazek', { status: 415 });
    }

    return new Response(odp.body, {
      headers: {
        'Content-Type': typ,
        'Cache-Control': CACHE,
        'X-Content-Type-Options': 'nosniff',
      },
    });
  } catch {
    return new Response('Zrodlo nie odpowiedzialo', { status: 504 });
  }
}
