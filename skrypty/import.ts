/**
 * IMPORT FEEDU DO KATALOGU
 *
 *   npx tsx skrypty/import.ts --zrodlo=publio --limit=1000
 *   npx tsx skrypty/import.ts --zrodlo=publio --probny
 *
 * Przebieg:
 *   1. pobranie i parsowanie feedu strumieniowo
 *   2. zapis do tabeli przejsciowej import_oferty, partiami
 *   3. scalanie z katalogiem PARTIAMI, w petli, bo jedno wywolanie
 *      przy 84 tysiacach wierszy przekracza limit czasu instrukcji
 *
 * --probny parsuje i liczy, ale NIE zapisuje nic.
 *
 * Wymaga zmiennych: NEXT_PUBLIC_SUPABASE_URL, SUPABASE_KLUCZ_SERWEROWY.
 * Klucz serwerowy omija RLS, wiec nie ma prawa trafic do przegladarki.
 */

import { coWygasic, DNI_BEZ_POTWIERDZENIA, PROG_ZEPSUTEGO } from '../lib/wygaszanie';
import { createClient, type SupabaseClient } from '@supabase/supabase-js';
import { REJESTR, zRekordu, type Oferta } from '../lib/feedy';
import { czytajRekordy } from '../lib/feed-czytnik';
import { toLimitCzasu, toPrzejsciowy, czekaj, zPonawianiem } from '../lib/ponawianie';

const arg = new Map<string, string>();
for (const a of process.argv.slice(2)) {
  const [k, v] = a.replace(/^--/, '').split('=');
  arg.set(k, v ?? '1');
}

const PROBNY = arg.has('probny');
const ZRODLO = arg.get('zrodlo') ?? '';
const LIMIT = Number(arg.get('limit') ?? 0) || Infinity;
const PARTIA = Number(arg.get('partia') ?? 500);
const WYMUS = arg.has('wymus');

function sekundy(od: number): string {
  return ((Date.now() - od) / 1000).toFixed(1) + ' s';
}

/* ---------- blokada scalania ---------- */

/*
 * Uchwyt trzymany na poziomie modulu, bo zwolnic blokade trzeba TAKZE
 * przy wyjsciu z bledem. Bez tego przerwany przebieg zostawialby ja
 * zajeta i kazdy nastepny import czekalby do przeterminowania.
 */
let blokada: { baza: SupabaseClient; wlasciciel: string } | null = null;

async function wyjdz(kod: number): Promise<never> {
  if (blokada) {
    const { baza, wlasciciel } = blokada;
    blokada = null;
    try {
      await baza.rpc('zwolnij_blokade', { p_nazwa: 'scalanie', p_wlasciciel: wlasciciel });
    } catch {
      // Blokada przeterminuje sie sama - to nie powod, zeby ukryc
      // prawdziwy blad, ktory nas tu przyprowadzil.
    }
  }
  process.exit(kod);
}

/* ---------- porcje odporne na limit czasu ---------- */

/** Dolna granica porcji. Nizej nie ma sensu - narzut przewaza prace. */
const PORCJA_MIN = 250;

/** Po tylu porcjach bez przekroczenia limitu probujemy znowu wiekszej. */
const POD_RZAD_BY_ROSNAC = 4;

type WynikPorcji = { zrobione: number; pozostalo: number };

/**
 * PETLA PORCJI, KTORA SAMA DOBIERA WIELKOSC.
 *
 * PostgREST przerywa instrukcje po 8 sekundach i nie da sie tego
 * podniesc z klienta. Porcja, ktora na spokojnej bazie idzie 3 sekundy,
 * w trakcie importu przekracza limit: swiezo zapisane setki tysiecy
 * wierszy, chodzacy autovacuum, zimny cache. Tak padlo przeliczanie
 * po imporcie TaniejKsiazki - 5000 pozycji mierzone potem na spokojnej
 * bazie zajmowalo 3,2 s, czyli caly zapas byl w marginesie bledu.
 *
 * Zgadywanie jednej bezpiecznej wielkosci nie dziala, bo obciazenie
 * bazy jest zmienne. Dlatego porcja zjezdza o pol po kazdym
 * przekroczeniu i wraca w gore, gdy znowu jest luzno.
 *
 * Ponowienie jest bezpieczne: kazde wywolanie to jedna funkcja, czyli
 * jedna transakcja, wiec przekroczenie limitu cofa ja calkowicie.
 * Nic nie zostaje przerobione po polowie.
 */
async function wPorcjach(
  etykieta: string,
  porcjaStart: number,
  odKiedy: number,
  wywolaj: (limit: number) => Promise<{ wynik: WynikPorcji | null; blad: string | null }>,
): Promise<number> {
  let porcja = porcjaStart;
  let razem = 0;
  let obieg = 0;
  let podRzad = 0;
  let czekan = 0;

  for (;;) {
    const { wynik, blad } = await wywolaj(porcja);

    if (blad) {
      if (toPrzejsciowy(blad)) {
        const skrot = blad.replace(/\s+/g, ' ').slice(0, 80);
        console.log(`  ${etykieta}: blad przejsciowy (${skrot}) - ponawiam za 10 s`);
        await czekaj(10_000);
        continue;
      }
      if (toLimitCzasu(blad) && porcja > PORCJA_MIN) {
        porcja = Math.max(PORCJA_MIN, Math.floor(porcja / 2));
        podRzad = 0;
        console.log(`  limit czasu bazy - porcja zmniejszona do ${porcja}, ponawiam`);
        continue;
      }
      /*
       * Najmniejsza porcja tez nie weszla: to nie jej rozmiar, tylko
       * baza zajeta po duzym scalaniu. 25.12.2026 import Empiku padl
       * tak po zapisaniu 988 tys. wierszy. Zwykle wystarcza poczekac.
       */
      if (toLimitCzasu(blad) && czekan < 10) {
        czekan++;
        console.log(`  limit czasu bazy przy najmniejszej porcji - czekam 30 s (${czekan}/10)`);
        await czekaj(30_000);
        continue;
      }
      console.error(`BLAD ${etykieta}:`, blad);
      await wyjdz(1);
    }

    if (!wynik) break;

    czekan = 0;
    razem += wynik.zrobione;
    obieg++;

    if (wynik.zrobione > 0) {
      console.log(
        `  porcja ${String(obieg).padStart(3)}: ${String(wynik.zrobione).padStart(6)}, ` +
        `zostalo ${String(wynik.pozostalo).padStart(7)}  (${sekundy(odKiedy)})`
      );
    }

    if (wynik.pozostalo === 0 || wynik.zrobione === 0) break;

    podRzad++;
    if (podRzad >= POD_RZAD_BY_ROSNAC && porcja < porcjaStart) {
      porcja = Math.min(porcjaStart, Math.floor(porcja * 1.5));
      podRzad = 0;
      console.log(`  luzno - porcja zwiekszona do ${porcja}`);
    }
  }

  return razem;
}

async function main() {
  const f = REJESTR[ZRODLO];
  if (!f) {
    /*
     * Lista kluczy wprost w komunikacie, nie odeslanie do komendy.
     * Import chodzi z zakladki Actions, gdzie nikt nie ma konsoli -
     * "Lista: npx tsx skrypty/feed.ts --lista" bylo rada, ktorej nie
     * da sie wykonac w miejscu, w ktorym blad sie pokazuje.
     */
    console.error(`Nieznane zrodlo: "${ZRODLO}"`);
    console.error('');
    console.error('Dostepne klucze:');
    for (const klucz of Object.keys(REJESTR).sort()) {
      console.error(`  ${klucz.padEnd(26)} ${REJESTR[klucz].sklep}`);
    }

    // Najczestsza pomylka to klucz bez koncowki formatu.
    const bliskie = Object.keys(REJESTR).filter((k) => k.startsWith(ZRODLO));
    if (bliskie.length > 0) {
      console.error('');
      console.error(`Chodzilo moze o: ${bliskie.join(', ')}`);
    }
    process.exit(1);
  }

  const url = process.env.NEXT_PUBLIC_SUPABASE_URL;
  const klucz = process.env.SUPABASE_KLUCZ_SERWEROWY;

  if (!PROBNY && (!url || !klucz)) {
    console.error('Brak NEXT_PUBLIC_SUPABASE_URL albo SUPABASE_KLUCZ_SERWEROWY.');
    console.error('W GitHubie: Settings -> Secrets and variables -> Actions.');
    process.exit(1);
  }

  const baza = PROBNY
    ? null
    : createClient(url!, klucz!, { auth: { persistSession: false } });

  console.log('='.repeat(70));
  console.log(`IMPORT: ${ZRODLO}  (${f.sklep})`);
  console.log(f.url);
  console.log(PROBNY ? 'TRYB PROBNY - nic nie zostanie zapisane' : 'TRYB ZAPISU');
  if (LIMIT !== Infinity) console.log(`Limit rekordow: ${LIMIT}`);
  console.log('='.repeat(70));

  /*
   * KONTROLA SCHEMATU, ZANIM COKOLWIEK POBIERZEMY.
   *
   * Import zapisuje kolumny, ktore dokladamy migracjami. Gdy kod jest
   * wdrozony, a migracja nie, zapis pada na "Could not find the
   * 'gatunek' column of 'import_oferty' in the schema cache" - ale
   * dopiero PO sciagnieciu i sparsowaniu feedu. Przy Empiku to
   * dziesiec minut pracy wyrzuconych na komunikat, ktory dalo sie
   * wypisac w dwie sekundy.
   *
   * Dwie sondy, obie natychmiastowe:
   *   - jeden wiersz z tabeli przejsciowej po wszystkie kolumny,
   *     ktore import zapisuje; PostgREST nazywa brakujaca wprost,
   *   - scal_partia z nieistniejacym zrodlem, czyli zero wierszy -
   *     sprawdza, ze funkcja istnieje i ma te sygnature co kod.
   */
  if (baza) {
    const { error: bladKolumn } = await baza
      .from('import_oferty')
      .select('zrodlo, sklep, isbn, zewn_id, format, cena, cena_katalogowa, url, tytul, autor, okladka, bestseller, rok, wydawnictwo, gatunek')
      .limit(1);

    const { error: bladScalania } = await baza.rpc('scal_partia', {
      p_zrodlo: '__kontrola_schematu__',
      p_limit: 1,
      p_tylko_oferty: true,
    });

    const brak = bladKolumn ?? bladScalania;
    if (brak) {
      console.error();
      console.error('>>> BAZA NIE MA TEGO, CZEGO IMPORT POTRZEBUJE');
      console.error(`>>> ${brak.message}`);
      console.error('>>> Wgraj migracje z supabase/migrations i powtorz.');
      console.error('>>> Nic nie zostalo pobrane ani zmienione.');
      process.exit(4);
    }
  }

  /* ---------- zabezpieczenie przed wyczyszczeniem katalogu ---------- */
  let ofertPrzed = 0;
  if (baza) {
    const { count } = await baza
      .from('oferty')
      .select('id', { count: 'exact', head: true })
      .eq('zrodlo', ZRODLO)
      .eq('dostepna', true);
    ofertPrzed = count ?? 0;
    console.log(`Ofert z tego zrodla w katalogu: ${ofertPrzed}`);

    // Zaczynamy od czystej tabeli przejsciowej, zeby resztki
    // po przerwanym imporcie nie wmieszaly sie w ten przebieg.
    await baza.from('import_oferty').delete().eq('zrodlo', ZRODLO);
  }

  /* ---------- pobranie i parsowanie ---------- */
  const start = Date.now();

  /*
   * LIMIT LICZY CISZE, NIE CALY CZAS POBIERANIA.
   *
   * Bylo AbortSignal.timeout(600_000) na calym zapytaniu, czyli
   * "przerwij po dziesieciu minutach, cokolwiek by sie dzialo".
   * Feed Empika ma 2,3 mln rekordow i kazdy z nich jest po drodze
   * parsowany oraz zapisywany do tabeli przejsciowej - wiec strumien
   * czyta sie tak wolno, jak szybko nadazamy. Gdy baza jest zajeta
   * (choćby drugim importem), dziesiec minut nie wystarcza i przebieg
   * ginie z "The operation was aborted due to timeout", mimo ze nic
   * sie nie zepsulo.
   *
   * Sensowne pytanie brzmi nie "jak dlugo to trwa", tylko "czy serwer
   * jeszcze cokolwiek przysyla". Czujka zeruje sie przy kazdej porcji
   * danych i przerywa dopiero wtedy, gdy przez CISZA_SEKUND nie
   * przyszlo nic.
   */
  const CISZA_SEKUND = Number(arg.get('cisza') ?? 180);
  const sterownik = new AbortController();
  let cisza: ReturnType<typeof setTimeout> | null = null;
  let przerwaneZCiszy = false;

  const odswiezCzujke = () => {
    if (cisza) clearTimeout(cisza);
    cisza = setTimeout(() => {
      przerwaneZCiszy = true;
      sterownik.abort();
    }, CISZA_SEKUND * 1000);
  };
  const zgasCzujke = () => {
    if (cisza) clearTimeout(cisza);
    cisza = null;
  };

  odswiezCzujke();

  let odp: Response;
  try {
    odp = await fetch(f.url, {
      headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
      signal: sterownik.signal,
    });
  } catch (e) {
    zgasCzujke();
    console.error(
      przerwaneZCiszy
        ? `BLAD POBIERANIA: serwer feedu milczal ponad ${CISZA_SEKUND} s`
        : `BLAD POBIERANIA: ${e instanceof Error ? e.message : String(e)}`
    );
    process.exit(1);
  }

  if (!odp.ok || !odp.body) {
    zgasCzujke();
    console.error(`BLAD POBIERANIA: HTTP ${odp.status}`);
    process.exit(1);
  }

  // Kazda porcja danych zeruje czujke.
  const czujka = new TransformStream<Uint8Array, Uint8Array>({
    transform(porcja, kolejka) {
      odswiezCzujke();
      kolejka.enqueue(porcja);
    },
    flush: zgasCzujke,
  });
  const strumien = odp.body.pipeThrough(czujka);

  const stat = { przejrzanych: 0, ofert: 0, po_isbn: 0, po_tytule: 0, bez_ceny: 0, bez_identyfikacji: 0, nie_ksiazka: 0, bestsellerow: 0, z_rokiem: 0, z_wydawca: 0, z_gatunkiem: 0 };
  let bufor: Record<string, unknown>[] = [];
  let zapisanych = 0;

  async function oproznij() {
    if (!baza || bufor.length === 0) return;

    const blad = await zPonawianiem('zapis', 6, async () => {
      const { error } = await baza.from('import_oferty').insert(bufor);
      return error ? error.message : null;
    });

    if (blad) {
      console.error('BLAD ZAPISU DO TABELI PRZEJSCIOWEJ:', blad);
      process.exit(1);
    }
    zapisanych += bufor.length;
    if (zapisanych % 5000 === 0) {
      console.log(`  zapisano ${zapisanych}... (${sekundy(start)})`);
    }
    bufor = [];
  }

  for await (const rekord of czytajRekordy(strumien, f.rekord ?? 'o')) {
    if (stat.przejrzanych >= LIMIT) break;
    stat.przejrzanych++;

    const { oferta, powod } = zRekordu(rekord, f, ZRODLO);
    if (!oferta) {
      if (powod) stat[powod]++;
      continue;
    }

    stat.ofert++;
    if (oferta.sposob === 'isbn') stat.po_isbn++;
    if (oferta.bestseller) stat.bestsellerow++;
    if (oferta.rok !== null) stat.z_rokiem++;
    if (oferta.wydawnictwo) stat.z_wydawca++;
    if (oferta.gatunek) stat.z_gatunkiem++;
    else stat.po_tytule++;

    bufor.push(doWiersza(oferta, ZRODLO));
    if (bufor.length >= PARTIA) await oproznij();
  }
  await oproznij();

  /*
   * Czujka musi zgasnac takze wtedy, gdy przerwalismy czytanie na
   * --limit - wtedy strumien nie dobiega konca i flush sie nie
   * wykona, a wiszacy setTimeout trzymalby proces przy zyciu az do
   * odliczenia ciszy.
   */
  zgasCzujke();

  console.log();
  console.log(`przejrzanych rekordow : ${stat.przejrzanych}`);
  console.log(`ofert poprawnych      : ${stat.ofert}`);
  console.log(`  - po numerze        : ${stat.po_isbn}`);
  console.log(`  - po tytule i autorze: ${stat.po_tytule}`);
  console.log(`odrzucone bez ceny    : ${stat.bez_ceny}`);
  console.log(`odrzucone bez danych  : ${stat.bez_identyfikacji}`);
  console.log(`odrzucone nie-ksiazki : ${stat.nie_ksiazka.toLocaleString("pl-PL")}  (dzial sklepu: muzyka, film, zabawki)`);
  console.log(`oznaczonych bestseller: ${stat.bestsellerow.toLocaleString("pl-PL")}  (oznaczenie ksiegarni w feedzie)`);
  console.log(`z rokiem wydania      : ${stat.z_rokiem.toLocaleString("pl-PL")}`);
  console.log(`z wydawnictwem        : ${stat.z_wydawca.toLocaleString("pl-PL")}`);
  console.log(`z gatunkiem           : ${stat.z_gatunkiem.toLocaleString("pl-PL")}`);
  console.log(`czas pobierania       : ${sekundy(start)}`);

  if (PROBNY) {
    console.log('\nTryb probny - nic nie zapisano.');
    return;
  }

  /* ---------- zabezpieczenie ---------- */
  /*
   * Tylko plik, z ktorego nie zostalo prawie nic. Zwykly niepelny plik
   * scalamy: ceny i nowe ksiazki sa dobre, a o wygaszaniu decyduje
   * coWygasic() po scaleniu.
   */
  if (ofertPrzed > 100 && stat.ofert < ofertPrzed * PROG_ZEPSUTEGO && !WYMUS) {
    console.error();
    console.error('>>> PRZERWANE DLA BEZPIECZENSTWA');
    console.error(`>>> W katalogu bylo ${ofertPrzed} ofert z tego zrodla,`);
    console.error(`>>> a feed przyniosl tylko ${stat.ofert}. To wyglada`);
    console.error('>>> na uciety albo zepsuty plik, a nie na wyprzedaz.');
    console.error('>>> Jesli to jednak prawda, powtorz z --wymus');
    await baza!.from('import_oferty').delete().eq('zrodlo', ZRODLO);
    process.exit(2);
  }

  /* ---------- scalanie PARTIAMI ---------- */
  /*
   * Dlaczego partiami, a nie jednym wywolaniem.
   *
   * Pelne Publio to 84 666 ofert. Jedno wywolanie scalajace przekroczylo
   * limit czasu instrukcji: "canceling statement due to statement
   * timeout". Podnoszenie limitu bylo zla droga - nawet gdyby baza
   * pozwolila liczyc dziesiec minut, zadanie HTTP i tak zostaloby
   * zerwane po drodze. Dzielimy wiec prace na porcje i wolamy je
   * w petli. Wtedy wielkosc feedu przestaje miec znaczenie: 80 tysiecy
   * ofert i dwa miliony przechodza tak samo, tylko dluzej.
   */
  /*
   * BLOKADA NA CZAS SCALANIA.
   *
   * Pobieranie i parsowanie moga isc rownolegle - kazdy przebieg pisze
   * do import_oferty pod wlasnym kluczem zrodla. Scalanie nie moze,
   * z dwoch powodow:
   *
   * 1. scal_nowe_partia zaklada nowe pozycje katalogu. Dwa przebiegi
   *    niosace te sama ksiazke zaloza ja DWA RAZY - jeden pod slugiem
   *    "tytul-autor", drugi "tytul-autor-2". Zaden nie zglosi bledu,
   *    bo funkcja ma obsluge konfliktu slugow i doklada koncowke.
   *    Efekt: jedna ksiazka na dwoch podstronach.
   *
   * 2. przelicz_partie nie filtruje po zrodle. Przebieg A moze
   *    przeliczyc ksiazke, zanim B dopisze do niej oferte, a potem
   *    skasowac ja z kolejki - zostaje nieaktualny licznik.
   */
  const WLASCICIEL = `${ZRODLO}/${process.env.GITHUB_RUN_ID ?? process.pid}`;
  const CZEKANIE_MIN = Number(arg.get('czekaj') ?? 30);
  const koniecCzekania = Date.now() + CZEKANIE_MIN * 60_000;

  for (;;) {
    const { data, error } = await baza!.rpc('zajmij_blokade', {
      p_nazwa: 'scalanie',
      p_wlasciciel: WLASCICIEL,
    });

    if (error) {
      if (toPrzejsciowy(error.message)) {
        console.log('  blokada: blad przejsciowy - ponawiam za 10 s');
        await czekaj(10_000);
        continue;
      }
      console.error('BLAD BLOKADY:', error.message);
      process.exit(1);
    }

    const b = (data ?? [])[0] as { zajeta: boolean; przez: string; od: string } | undefined;
    if (b?.zajeta) {
      blokada = { baza: baza!, wlasciciel: WLASCICIEL };
      break;
    }

    if (Date.now() > koniecCzekania) {
      console.error();
      console.error('>>> NIE DOCZEKALEM SIE BLOKADY SCALANIA');
      console.error(`>>> Scala teraz: ${b?.przez ?? '?'} (od ${b?.od ?? '?'})`);
      console.error('>>> Sparsowane oferty zostaja w tabeli przejsciowej,');
      console.error('>>> wiec powtorzenie importu nie zaczyna od zera.');
      process.exit(3);
    }

    console.log(`  czekam na blokade scalania - zajeta przez ${b?.przez ?? '?'}`);
    await czekaj(15_000);
  }

  console.log('\n--- SCALANIE Z KATALOGIEM ---');
  const startScal = Date.now();

  /*
   * SKLEPY NAJPIERW. Bez tego nie ruszamy dalej.
   *
   * Scalanie laczy oferte ze sklepem przez "join sklepy". Gdy wiersza
   * sklepu brakuje, zlaczenie nie znajduje dopasowania i KAZDA oferta
   * tego feedu wypada po cichu - ksiazki sie tworza, oferty nie,
   * a skrypt konczy sie sukcesem.
   *
   * Tak wlasnie przepadl pierwszy import TaniaKsiazka: 145 749 nowych
   * ksiazek i zero ofert. Krok ten istnial w starym scal_import, ale
   * nie przeszedl do sciezki partiami, ktora go zastapila.
   *
   * Musi byc TU, przed petla: scal_sklepy czyta nazwy sklepow
   * z tabeli przejsciowej, a ta jest oprozniana w trakcie scalania.
   */
  const { data: noweSklepy, error: bladSklepow } = await baza!.rpc('scal_sklepy');
  if (bladSklepow) {
    console.error('BLAD PRZY ZAKLADANIU SKLEPOW:', bladSklepow.message);
    await wyjdz(1);
  }
  console.log(`  sklepy: dopisano ${noweSklepy ?? 0}`);

  // Moment odciecia dla gaszenia ofert, ktorych juz nie ma w feedzie.
  // Musi byc sprzed pierwszej porcji, bo to ona nadaje pole "zebrano".
  const momentStartu = new Date().toISOString();

  const PORCJA = Number(arg.get('porcja') ?? 5000);

  const razemPrzerobione = await wPorcjach('SCALANIA', PORCJA, startScal, async (limit) => {
    const { data, error } = await baza!.rpc('scal_partia', {
      p_zrodlo: ZRODLO,
      p_limit: limit,
      // Feed wzbogacajacy dopina oferty do pozycji, ktore juz sa,
      // i nie zaklada nowych - patrz komentarz przy tylkoOferty.
      p_tylko_oferty: f.tylkoOferty === true,
    });
    if (error) return { wynik: null, blad: error.message };

    const w = (data ?? [])[0] as { przerobione: number; pozostalo: number } | undefined;
    return { wynik: w ? { zrobione: w.przerobione, pozostalo: w.pozostalo } : null, blad: null };
  });

  console.log(`  scalonych wierszy: ${razemPrzerobione}`);

  /* ---------- wygaszenie ofert, ktorych nie ma w feedzie ---------- */
  /*
   * PRZED przeliczaniem pozycji. Wygaszone ksiazki trafiaja do tej samej
   * kolejki, wiec licznik ofert i cena "od" zgadzaja sie od razu.
   */
  console.log('\n--- WYGASZANIE ---');
  const { count: potwierdzone, error: bladPotwierdzonych } = await baza!
    .from('oferty')
    .select('id', { count: 'exact', head: true })
    .eq('zrodlo', ZRODLO)
    .eq('dostepna', true)
    .gte('zebrano', new Date(Date.parse(momentStartu) - 60_000).toISOString());

  // Bez pewnej liczby zachowujemy sie jak przy niepelnym pliku.
  if (bladPotwierdzonych) console.error('  nie policzono potwierdzonych ofert:', bladPotwierdzonych.message);
  const decyzja = coWygasic(
    ofertPrzed,
    bladPotwierdzonych ? 0 : potwierdzone ?? 0,
    new Date(momentStartu),
    WYMUS && !bladPotwierdzonych,
  );

  console.log(`  potwierdzonych: ${potwierdzone ?? '?'} z ${ofertPrzed} (${Math.round(decyzja.udzial * 100)}%)`);
  if (!decyzja.pelny) {
    console.log(
      `::warning::Plik "${ZRODLO}" jest niepelny (${Math.round(decyzja.udzial * 100)}% poprzednich ofert). ` +
      `Ceny odswiezone, wygaszam tylko oferty bez potwierdzenia od ${DNI_BEZ_POTWIERDZENIA} dni.`
    );
  }

  const razemWygaszone = await wPorcjach('WYGASZANIA', 2000, startScal, async (limit) => {
    const { data, error } = await baza!.rpc('wygas_oferty_partia', {
      p_zrodlo: ZRODLO,
      p_od: decyzja.od,
      p_limit: limit,
    });
    if (error) return { wynik: null, blad: error.message };
    const w = (data ?? [])[0] as { wygaszone: number; pozostalo: number } | undefined;
    return { wynik: w ? { zrobione: w.wygaszone, pozostalo: w.pozostalo } : null, blad: null };
  });
  console.log(`  wygaszonych ofert: ${razemWygaszone}`);

  /* ---------- przeliczenie pozycji, tez partiami ---------- */
  console.log('\n--- PRZELICZANIE POZYCJI I HISTORIA CEN ---');

  /*
   * NAJPIERW NAPRAWA PO POPRZEDNIM PRZEBIEGU.
   *
   * Kolejka przeliczen przepadala przy restarcie bazy, bo tabela byla
   * UNLOGGED. Skutek po jednym takim restarcie: 40 315 ksiazek mialo
   * prawdziwe oferty i licznik zero, czyli nie pokazywaly sie nigdzie,
   * a skrypt konczyl sie samym "Database connection error".
   *
   * Tabela jest juz trwala, ale to i tak zostaje: kolejka odtwarzana
   * z faktycznego stanu ofert naprawia KAZDY przerwany przebieg, nie
   * tylko ten jeden przypadek.
   *
   * Idzie oknami po id. Jedno zapytanie na calosc - 212 tys. pozycji
   * kontra 650 tys. ofert - przestalo sie miescic w limicie czasu
   * i wywrocilo import Swiata Ksiazki juz PO scaleniu.
   *
   * Kursor siedzi w domknieciu, zeby ta petla mogla korzystac z tego
   * samego mechanizmu zmniejszania porcji, co pozostale dwie.
   */
  let kursor = 0;
  let doNaprawy = 0;

  await wPorcjach('NAPRAWY KOLEJKI', PORCJA, startScal, async (limit) => {
    const { data, error } = await baza!.rpc('napraw_liczniki_partia', {
      p_od: kursor,
      p_ile: limit,
    });
    if (error) return { wynik: null, blad: error.message };

    const w = (data ?? [])[0] as
      | { przejrzane: number; dopisane: number; pozostalo: number; ostatni: number | null }
      | undefined;

    if (!w || w.ostatni === null) return { wynik: { zrobione: 0, pozostalo: 0 }, blad: null };

    kursor = w.ostatni;
    doNaprawy += w.dopisane;

    /*
     * Zwracam PRZEJRZANE, nie dopisane. Partia, w ktorej wszystkie
     * liczniki sie zgadzaly, dopisuje zero - a zero konczy petle.
     * Reszta katalogu zostalaby niesprawdzona.
     */
    return { wynik: { zrobione: w.przejrzane, pozostalo: w.pozostalo }, blad: null };
  });

  if (doNaprawy > 0) {
    console.log(`  kolejka uzupelniona o ${doNaprawy} pozycji z przerwanych przebiegow`);
  }
  const razemPrzeliczone = await wPorcjach('PRZELICZANIA', PORCJA, startScal, async (limit) => {
    const { data, error } = await baza!.rpc('przelicz_partie', { p_limit: limit });
    if (error) return { wynik: null, blad: error.message };

    const w = (data ?? [])[0] as { przeliczone: number; pozostalo: number } | undefined;
    return { wynik: w ? { zrobione: w.przeliczone, pozostalo: w.pozostalo } : null, blad: null };
  });

  console.log(`  przeliczonych pozycji: ${razemPrzeliczone}`);

  /* ---------- domkniecie ---------- */
  console.log('\n--- DOMKNIECIE ---');
  /*
   * Abonament rozpoznajemy TYLKO w ksiegarni, ktorej plik wlasnie
   * wszedl - w pozostalych ten przebieg niczego nie zmienil. Oznaczenie
   * samych ksiegarni w tabeli sklepy funkcja poprawia dla wszystkich.
   *
   * Wczesniej petla szla po wszystkich ksiegarniach i konczyla import
   * bledem przy pierwszej porazce. 24.12.2026 import Swiata Ksiazki
   * zapisal wszystkie ceny, po czym padl na limicie czasu przy Publio,
   * a liczniki i nowosci zostaly nieodswiezone.
   *
   * Dlatego porazka tutaj to ostrzezenie, nie koniec przebiegu:
   * poprzednie oznaczenia zostaja, a ceny sa juz zapisane. Druga proba
   * po limicie czasu ma sens, bo pierwsza wczytala dane do pamieci bazy.
   */
  const PROB_ABONAMENTU = 3;
  let bladAbonamentu: string | null = null;

  const { data: sklepPliku, error: bladSklepu } = await baza!
    .from('sklepy').select('id').eq('nazwa', f.sklep).maybeSingle();

  if (bladSklepu || !sklepPliku) {
    bladAbonamentu = bladSklepu?.message ?? 'brak ksiegarni w tabeli sklepy';
  } else {
    for (let proba = 1; proba <= PROB_ABONAMENTU; proba++) {
      const { data, error } = await baza!.rpc('scal_plany_sklepu', { p_sklep: sklepPliku.id });

      if (!error) {
        bladAbonamentu = null;
        const w = (data ?? [])[0] as { oznaczonych: number; abonament: boolean } | undefined;
        console.log(`  abonament (${f.sklep}): ${w?.abonament ? 'tak' : 'nie'}, oznaczonych ofert: ${w?.oznaczonych ?? 0}`);
        break;
      }

      bladAbonamentu = error.message.replace(/\s+/g, ' ').slice(0, 200);
      if (!toLimitCzasu(error.message) && !toPrzejsciowy(error.message)) break;
      if (proba < PROB_ABONAMENTU) {
        console.log(`  abonament (${f.sklep}): ${bladAbonamentu.slice(0, 80)} - ponawiam za 5 s`);
        await czekaj(5_000);
      }
    }
  }

  // "::warning::" pokazuje ostrzezenie na stronie przebiegu w GitHubie.
  if (bladAbonamentu) {
    console.log(`::warning::Nie rozpoznano abonamentu (${f.sklep}): ${bladAbonamentu}. Ceny sa zapisane, import idzie dalej.`);
  }

  /*
   * Liczniki strony glownej. Licza sie raz, tutaj, zamiast przy kazdej
   * odslonie: zapytanie szlo 3,8 s przy limicie 8 s i w trakcie importu
   * przekraczalo go, a wtedy strona glowna rysowala "0 tytulow
   * z cenami" i zapamietywala te zera na godzine.
   */
  /*
   * Tuz po scalaniu baza bywa zajeta i pierwsze zapytanie potrafi
   * przekroczyc limit czasu, dlatego do trzech prob. Porazka nie konczy
   * przebiegu: katalog jest juz scalony, zostaja poprzednie liczby.
   */
  for (const [opis, funkcja] of [
    ['liczniki wydawnictw', 'odswiez_liczniki_wydawnictw'],
    ['liczniki gatunkow', 'odswiez_liczniki_kategorii'],
    ['liczniki strony glownej', 'odswiez_liczby_formatow'],
    ['nowosci', 'odswiez_nowosci'],
  ] as const) {
    for (let proba = 1; ; proba++) {
      const { data, error } = await baza!.rpc(funkcja);
      if (!error) {
        console.log(`  ${opis}: ${typeof data === 'object' ? JSON.stringify(data) : data}`);
        break;
      }
      const blad = error.message.replace(/\s+/g, ' ').slice(0, 200);
      if (proba >= 3 || (!toLimitCzasu(error.message) && !toPrzejsciowy(error.message))) {
        console.log(`::warning::Nie odswiezono: ${opis}: ${blad}. Ceny sa zapisane.`);
        break;
      }
      console.log(`  ${opis}: ${blad.slice(0, 80)} - ponawiam za 5 s`);
      await czekaj(5_000);
    }
  }

  console.log(`\nscalanie: ${sekundy(startScal)}, calosc: ${sekundy(start)}`);

  if (blokada) {
    await baza!.rpc('zwolnij_blokade', { p_nazwa: 'scalanie', p_wlasciciel: WLASCICIEL });
    blokada = null;
  }
}

function doWiersza(o: Oferta, zrodlo: string): Record<string, unknown> {
  return {
    zrodlo,
    sklep: o.sklep,
    isbn: o.isbn,
    zewn_id: o.zewnId,
    format: o.format,
    cena: o.cena,
    cena_katalogowa: o.cenaKatalogowa,
    url: o.url,
    tytul: o.tytul,
    autor: o.autor,
    okladka: o.okladka,
    sposob: o.sposob,
    bestseller: o.bestseller,
    rok: o.rok,
    wydawnictwo: o.wydawnictwo,
    gatunek: o.gatunek,
  };
}

main().catch(async (e) => {
  console.error('BLAD:', e instanceof Error ? e.message : String(e));
  // wyjdz() zwalnia blokade scalania, jesli ten przebieg ja trzymal.
  await wyjdz(1);
});
