import { baza, brakiKonfiguracji, konfiguracjaOk } from '@/lib/supabase';
import { BUYBOX_ID, BUYBOX_SPACE, zapytajBuyboxPelne } from '@/lib/buybox';
import { SWIEZOSC_GODZIN, SWIEZOSC_GORACE_GODZIN, dociagnijOferty, DOCIAGANIE_WLACZONE, zapiszNumerySklepow } from '@/lib/dociaganie';
import { BAZOWY, NA_PLIK } from '@/lib/mapa';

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
  dodaj('Przestrzen partnerska     : ' + BUYBOX_SPACE);
  dodaj('Dociaganie przy wejsciach : ' +
        (DOCIAGANIE_WLACZONE ? 'WLACZONE' : 'wylaczone (DOCIAGANIE=1 wlacza)'));
  dodaj('Odswiezanie, pozycje ogladane: co ' + SWIEZOSC_GORACE_GODZIN + ' h');
  dodaj('Odswiezanie, reszta katalogu : co ' + SWIEZOSC_GODZIN + ' h');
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
    const proba = await zapytajBuyboxPelne({ number: '9788367674867' }, 12000);
    dodaj('Zapytanie probne (ISBN)   : ' + proba.oferty.length + ' ofert w ' +
          (Date.now() - start) + ' ms');
    dodaj('  API znalazlo tytul      : ' + (proba.tytul || '(brak w odpowiedzi)'));
    dodaj('  API podalo autora       : ' + (proba.autor || '(brak w odpowiedzi)'));
    dodaj('  (pytalismy o ISBN ksiazki "Chlopki" Joanny Kuciel-Frydryszak)');
    if (proba.oferty.length > 0) {
      const zNumerem = proba.oferty.filter((o) => o.shopId).length;
      dodaj('  ofert z numerem sklepu  : ' + zNumerem + ' z ' + proba.oferty.length);
      dodaj('  ksiegarnie              : ' +
            [...new Set(proba.oferty.map((o) => o.sklep))].join(', '));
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
  /*
   * Nauka numerow sklepow: /stan?sklepy=1
   *
   * Numer sklepu sklada sie na link budowany WPROST z adresu produktu -
   * jedyny, ktory nie moze poprowadzic do cudzej ksiazki. Numery
   * przychodza przy okazji kazdej odpowiedzi API, wiec wystarczy
   * zapytac o kilka roznych tytulow, zeby poznac komplet ksiegarn.
   */
  if (new URL(zadanie.url).searchParams.get('sklepy') === '1') {
    const tytuly: Record<string, string>[] = [
      { number: '9788367674867' },
      { name: 'Potop', info: 'Henryk Sienkiewicz' },
      { name: 'Wiedźmin', info: 'Andrzej Sapkowski' },
      { name: 'Lalka', info: 'Bolesław Prus' },
    ];
    const zebrane: { sklep: string; shopId: number | null }[] = [];
    for (const t of tytuly) {
      const o = await zapytajBuyboxPelne(t, 12000);
      zebrane.push(...o.oferty.map((x) => ({ sklep: x.sklep, shopId: x.shopId })));
    }
    const zapisanych = await zapiszNumerySklepow(zebrane);
    const unikalne = new Map(zebrane.filter((z) => z.shopId).map((z) => [z.sklep, z.shopId]));
    dodaj('Nauka numerow sklepow     : poznano ' + unikalne.size + ' ksiegarn, zapis ' + zapisanych);
    for (const [nazwa, id] of [...unikalne].sort()) {
      dodaj('  ' + nazwa.padEnd(24) + ' -> ' + id);
    }
    dodaj();
  }

  const doPobrania = new URL(zadanie.url).searchParams.get('dociagnij');
  if (doPobrania) {
    const { data: ksiazka } = await baza
      .from('ksiazki')
      .select('id, isbn, tytul, autor_tekst, bb_oid, ceny_sprawdzone, api_sprawdzone, ofert')
      .eq('slug', doPobrania)
      .maybeSingle();

    if (!ksiazka) {
      dodaj('Dociaganie na zadanie     : nie ma ksiazki o slugu ' + doPobrania);
    } else {
      const k = ksiazka as {
        id: number; isbn: string | null; tytul: string;
        autor_tekst: string | null; bb_oid: string | null;
        ceny_sprawdzone: string | null; api_sprawdzone: string | null; ofert: number;
      };
      dodaj('Dociaganie na zadanie     : ' + k.tytul);
      dodaj('  ofert przed            : ' + k.ofert);
      const start = Date.now();
      // naZadanie = true: diagnostyka dziala nawet przy wylaczonym
      // dociaganiu, bo sluzy wlasnie do sprawdzania, czy mozna je wlaczyc.
      const dopisanych = await dociagnijOferty({
        id: k.id, isbn: k.isbn, tytul: k.tytul,
        autor: k.autor_tekst, bbOid: k.bb_oid,
        apiSprawdzone: k.api_sprawdzone,
      }, true);
      dodaj('  dopisanych ofert       : ' + dopisanych + ' w ' + (Date.now() - start) + ' ms');
      const { data: po } = await baza
        .from('ksiazki').select('ofert, cena_min').eq('id', k.id).maybeSingle();
      const n = po as { ofert: number; cena_min: number | null } | null;
      dodaj('  ofert po               : ' + (n?.ofert ?? '?'));
      dodaj('  najtaniej po           : ' + (n?.cena_min ?? '?'));
      if (dopisanych === 0) {
        dodaj('  >>> ZERO. Albo API nie zna tego numeru ISBN, albo zwrocilo');
        dodaj('  >>> inny produkt i sprawdzenie go odrzucilo. Powod jest');
        dodaj('  >>> wypisany w dzienniku funkcji w panelu Vercela.');
      }
      dodaj('  (kolejnosc prob: oid, numer ISBN, a na koncu sam tytul');
      dodaj('   BEZ autora - wtedy pole "info" w odpowiedzi niesie autora');
      dodaj('   znalezionego produktu i jest czym sprawdzic wynik)');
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

  /*
   * KONTROLA MAPY STRONY: /stan?mapa=1
   *
   * Search Console podaje jedna liczbe i nie mowi, skad sie wziela.
   * Raz bylo rowne 100 000 przy katalogu 201 103 - okazalo sie, ze
   * Google trzymal w cache stary plik nadrzedny z pieciu czesci.
   * Zeby takich rzeczy nie zgadywac, strona sprawdza sie sama:
   * pobiera swoja mape, kazda czesc po kolei, i liczy adresy
   * w odpowiedzi. Liczba z bazy obok liczby faktycznie podanej -
   * roznica wskazuje, gdzie dokladnie coś gubi adresy.
   */
  if (new URL(zadanie.url).searchParams.get('mapa') === '1') {
    dodaj();
    dodaj('--- KONTROLA MAPY STRONY ---');
    try {
      const { data: czesciBazy } = await baza.rpc('mapa_czesci', { p_na_plik: NA_PLIK });
      const oczekiwane = new Map<number, number>(
        ((czesciBazy ?? []) as { czesc: number; ile: number }[]).map((c) => [c.czesc, c.ile])
      );
      const sumaBazy = [...oczekiwane.values()].reduce((a, b) => a + b, 0);
      dodaj(`Baza: ${oczekiwane.size} czesci, ${sumaBazy} pozycji indeksowalnych`);
      if (oczekiwane.size === 0) {
        dodaj('UWAGA: baza nie zwrocila zadnej czesci. Sprawdz uprawnienie');
        dodaj('       execute na mapa_czesci dla roli anon.');
      }
      dodaj();

      const odp = await fetch(`${BAZOWY}/sitemap.xml`, { cache: 'no-store' });
      const indeks = await odp.text();
      const adresy = [...indeks.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1]);
      dodaj(`Plik nadrzedny: HTTP ${odp.status}, ${adresy.length} plikow`);
      dodaj();
      dodaj('PLIK'.padEnd(34) + 'HTTP'.padEnd(7) + 'ADRESOW'.padEnd(10) + 'Z BAZY'.padEnd(9) + 'kB');
      dodaj('-'.repeat(72));

      let razem = 0;
      for (const adres of adresy) {
        const r = await fetch(adres, { cache: 'no-store' });
        const tekst = await r.text();
        const ile = (tekst.match(/<loc>/g) ?? []).length;
        razem += ile;

        const nr = adres.match(/ksiazki-(\d+)\.xml/);
        const zBazy = nr ? (oczekiwane.get(Number(nr[1])) ?? 0) : null;
        const nazwa = adres.replace(BAZOWY + '/', '');

        dodaj(
          nazwa.padEnd(34) +
          String(r.status).padEnd(7) +
          String(ile).padEnd(10) +
          (zBazy === null ? '-' : String(zBazy)).padEnd(9) +
          (tekst.length / 1024).toFixed(0) +
          (zBazy !== null && zBazy !== ile ? '   <-- ROZNICA' : '')
        );
      }
      dodaj('-'.repeat(72));
      dodaj(`Adresow razem w mapie: ${razem}`);
      dodaj(`Z tego ksiazek wedlug bazy: ${sumaBazy}`);
    } catch (e) {
      dodaj('WYJATEK: ' + (e instanceof Error ? e.message : String(e)));
    }
  } else {
    dodaj();
    dodaj('Kontrola mapy strony      : dopisz ?mapa=1 do adresu');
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
