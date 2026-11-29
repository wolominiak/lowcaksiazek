import { baza, brakiKonfiguracji, konfiguracjaOk } from '@/lib/supabase';

/**
 * Strona diagnostyczna: lowcaksiazek.pl/stan
 *
 * Odpowiada na jedno pytanie - czy aplikacja widzi konfiguracje
 * i czy dociera do bazy. Nie pokazuje wartosci kluczy, tylko ich
 * obecnosc i poczatek, zeby dalo sie odroznic klucz publiczny
 * od serwerowego bez ujawniania zadnego z nich.
 */
export const dynamic = 'force-dynamic';

function poczatek(wartosc: string | undefined, ile = 12): string {
  if (!wartosc) return 'BRAK';
  return wartosc.slice(0, ile) + '... (' + wartosc.length + ' znaków)';
}

export async function GET(zadanie: Request) {
  /*
   * Ochrona endpointu.
   *
   * Gdy STAN_KLUCZ jest ustawiony, adres musi go podac: /stan?k=...
   * Gdy nie jest - endpoint dziala, ale mowi o tym wprost. Wolalem
   * narzedzie dzialajace z ostrzezeniem niz zamkniete akurat wtedy,
   * gdy jest potrzebne, czyli przy zepsutym wdrozeniu.
   */
  const oczekiwany = process.env.STAN_KLUCZ;
  const podany = new URL(zadanie.url).searchParams.get('k');

  if (oczekiwany && podany !== oczekiwany) {
    return new Response('Nie znaleziono', {
      status: 404,
      headers: { 'Content-Type': 'text/plain; charset=utf-8' },
    });
  }

  const linie: string[] = [];
  const dodaj = (s = '') => linie.push(s);

  dodaj('STAN APLIKACJI - ' + new Date().toISOString());
  dodaj('='.repeat(62));
  dodaj();

  if (!process.env.STAN_KLUCZ) {
    dodaj('UWAGA: ta strona jest otwarta dla wszystkich.');
    dodaj('Ustaw zmienna STAN_KLUCZ, a bedzie wymagac /stan?k=...');
    dodaj();
  }

  dodaj('--- SRODOWISKO ---');
  dodaj('Node                 : ' + process.version);
  dodaj('NODE_ENV             : ' + (process.env.NODE_ENV ?? 'brak'));
  dodaj('VERCEL_ENV           : ' + (process.env.VERCEL_ENV ?? 'brak (poza Vercelem)'));
  dodaj('VERCEL_GIT_COMMIT_SHA: ' + (process.env.VERCEL_GIT_COMMIT_SHA ?? 'brak'));
  dodaj();

  dodaj('--- KONFIGURACJA ---');
  dodaj('NEXT_PUBLIC_SUPABASE_URL  : ' + poczatek(process.env.NEXT_PUBLIC_SUPABASE_URL, 40));
  dodaj('NEXT_PUBLIC_SUPABASE_KLUCZ: ' + poczatek(process.env.NEXT_PUBLIC_SUPABASE_KLUCZ));
  dodaj('SUPABASE_KLUCZ_SERWEROWY  : ' + poczatek(process.env.SUPABASE_KLUCZ_SERWEROWY));
  dodaj();

  if (!konfiguracjaOk) {
    dodaj('>>> BRAKUJE: ' + brakiKonfiguracji.join(', '));
    dodaj('>>> To jest przyczyna. W panelu Vercela: Settings -> Environment');
    dodaj('>>> Variables. Zaznacz WSZYSTKIE trzy srodowiska: Production,');
    dodaj('>>> Preview i Development, a potem przebuduj wdrozenie.');
    dodaj();
  }

  dodaj('--- POLACZENIE Z BAZA ---');
  const start = Date.now();
  try {
    const { data, error } = await baza
      .from('ksiazki')
      .select('slug', { count: 'exact', head: false })
      .limit(1);

    const czas = Date.now() - start;
    if (error) {
      dodaj('ODPOWIEDZ : BLAD po ' + czas + ' ms');
      dodaj('Komunikat : ' + error.message);
      if (error.hint) dodaj('Podpowiedz: ' + error.hint);
      if (error.code) dodaj('Kod       : ' + error.code);
    } else {
      dodaj('ODPOWIEDZ : OK po ' + czas + ' ms');
      dodaj('Wierszy   : ' + (data?.length ?? 0));
      dodaj('Przyklad  : ' + (data?.[0]?.slug ?? 'katalog pusty'));
    }
  } catch (e) {
    dodaj('ODPOWIEDZ : WYJATEK po ' + (Date.now() - start) + ' ms');
    dodaj('Tresc     : ' + (e instanceof Error ? e.message : String(e)));
  }

  dodaj();
  dodaj('--- WYSZUKIWARKA ---');
  try {
    const { error } = await baza.rpc('szukaj_ksiazki', { fraza: 'chlopki', ile: 1 });
    dodaj(error ? 'BLAD: ' + error.message : 'OK');
  } catch (e) {
    dodaj('WYJATEK: ' + (e instanceof Error ? e.message : String(e)));
  }

  return new Response(linie.join('\n'), {
    status: konfiguracjaOk ? 200 : 500,
    headers: {
      'Content-Type': 'text/plain; charset=utf-8',
      'Cache-Control': 'no-store',
      'X-Robots-Tag': 'noindex',
    },
  });
}
