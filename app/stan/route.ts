import { baza, brakiKonfiguracji, konfiguracjaOk } from '@/lib/supabase';
import { BUYBOX_ID, zapytajBuybox } from '@/lib/buybox';
import { SWIEZOSC_GODZIN, dociagnijOferty, DOCIAGANIE_WLACZONE } from '@/lib/dociaganie';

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

  /*
   * DOCIAGANIE OFERT Z API.
   *
   * Osobna sekcja, bo ta czesc potrafi zawiesc po cichu: dociaganie
   * dziala PO wyslaniu odpowiedzi, wiec jego blad nie psuje strony
   * i nikt go nie zauwaza. Brakujacy klucz serwerowy objawia sie
   * tylko tym, ze liczba ofert nigdy nie rosnie.
   */
  dodaj('--- DOCIAGANIE OFERT Z BUY.BOX ---');
  dodaj('Identyfikator wydawcy     : ' + (BUYBOX_ID || 'BRAK'));
  dodaj('Dociaganie przy wejsciach : ' +
        (DOCIAGANIE_WLACZONE ? 'WLACZONE' : 'wylaczone (DOCIAGANIE=1 wlacza)'));
  dodaj('Odswiezanie co            : ' + SWIEZOSC_GODZIN + ' h');
  const kluczSerwerowy = !!process.env.SUPABASE_KLUCZ_SERWEROWY;
  dodaj('Klucz serwerowy do zapisu : ' + (kluczSerwerowy ? 'jest' : 'BRAK'));
  if (!kluczSerwerowy) {
    dodaj('>>> BEZ TEGO KLUCZA DOCIAGANIE NIE ZAPISZE NICZEGO.');
    dodaj('>>> Oferty z API nie moga isc kluczem publicznym - blokuje je RLS.');
    dodaj('>>> Vercel: Settings -> Environment Variables -> SUPABASE_KLUCZ_SERWEROWY');
    dodaj('>>> (Supabase: Settings -> API -> service_role). NIGDY z przedrostkiem');
    dodaj('>>> NEXT_PUBLIC_, bo wtedy trafi do przegladarki uzytkownika.');
  }

  // Zapytanie na zywo tylko na zadanie: /stan?buybox=1
  if (new URL(zadanie.url).searchParams.get('buybox') === '1') {
    const start = Date.now();
    const proba = await zapytajBuybox({ number: '9788367674867' }, 12000);
    dodaj('Zapytanie probne (ISBN)   : ' + proba.length + ' ofert w ' +
          (Date.now() - start) + ' ms');
    if (proba.length > 0) {
      const sklepy = [...new Set(proba.map((o) => o.sklep))];
      dodaj('Ksiegarnie w odpowiedzi   : ' + sklepy.join(', '));
    } else {
      dodaj('>>> API nic nie zwrocilo. Sprawdz identyfikator wydawcy powyzej.');
    }
  } else {
    dodaj('Zapytanie probne          : dopisz ?buybox=1 do adresu');
  }

  /*
   * Dociagniecie na zadanie: /stan?dociagnij=SLUG
   *
   * Na stronie ksiazki dociaganie leci PO odpowiedzi i tylko wtedy,
   * gdy strona faktycznie sie renderuje - przy wlaczonym cache moze
   * sie nie uruchomic ani razu. Tutaj uruchamiamy je wprost i widzimy
   * wynik, zamiast zgadywac, dlaczego ofert nie przybywa.
   */
  const doPobrania = new URL(zadanie.url).searchParams.get('dociagnij');
  if (doPobrania) {
    const { data: ksiazka } = await baza
      .from('ksiazki')
      .select('id, isbn, tytul, autor_tekst, bb_oid, ceny_sprawdzone, ofert')
      .eq('slug', doPobrania)
      .maybeSingle();

    if (!ksiazka) {
      dodaj('Dociaganie na zadanie     : nie ma ksiazki o slugu ' + doPobrania);
    } else {
      const k = ksiazka as {
        id: number; isbn: string | null; tytul: string;
        autor_tekst: string | null; bb_oid: string | null;
        ceny_sprawdzone: string | null; ofert: number;
      };
      dodaj('Dociaganie na zadanie     : ' + k.tytul);
      dodaj('  ofert przed            : ' + k.ofert);
      const start = Date.now();
      // naZadanie = true: diagnostyka dziala nawet przy wylaczonym
      // dociaganiu, bo sluzy wlasnie do sprawdzania, czy mozna je wlaczyc.
      const dopisanych = await dociagnijOferty({
        id: k.id, isbn: k.isbn, tytul: k.tytul,
        autor: k.autor_tekst, bbOid: k.bb_oid,
        cenySprawdzone: k.ceny_sprawdzone,
      }, true);
      dodaj('  dopisanych ofert       : ' + dopisanych + ' w ' + (Date.now() - start) + ' ms');
      const { data: po } = await baza
        .from('ksiazki').select('ofert, cena_min').eq('id', k.id).maybeSingle();
      const n = po as { ofert: number; cena_min: number | null } | null;
      dodaj('  ofert po               : ' + (n?.ofert ?? '?'));
      dodaj('  najtaniej po           : ' + (n?.cena_min ?? '?'));
      if (dopisanych === 0) {
        dodaj('  >>> ZERO. Zajrzyj do dziennika funkcji w panelu Vercela -');
        dodaj('  >>> blad zapisu jest tam wypisany z trescia.');
      }
    }
  } else {
    dodaj('Dociaganie na zadanie     : dopisz ?dociagnij=SLUG-KSIAZKI');
  }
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
