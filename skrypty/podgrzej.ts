/*
 * NOCNE ODSWIEZANIE CEN
 *
 *   npm run podgrzej -- --minut=50 --na-sekunde=1.5
 *
 * To jest rola, ktora w starej wersji serwisu pelnil "poziom zerowy".
 * Tamten komentarz mowil wprost: nie chodzilo o swiezosc danych
 * w bazie, tylko o to, zeby cache byl cieply i strona otwierala sie
 * bez czekania 600-2800 ms na odpowiedz partnera.
 *
 * U nas nikt nie czeka, bo dociaganie leci PO odpowiedzi. Ale pierwszy
 * odwiedzajacy widzi wtedy same oferty z feedow, a komplet dostaje
 * dopiero nastepny. Ten przebieg zamyka te luke z wyprzedzeniem.
 *
 * LIMIT TEMPA. Stara wersja zmierzyla przepustowosc API na okolo
 * 1,4 zapytania na sekunde i rozbila sie o to przy puli 4966 pozycji:
 * poziom zerowy odswiezal sie realnie co 48 godzin zamiast co godzine.
 * Dlatego tempo jest tu jawne i domyslnie ostrozne, a przebieg konczy
 * sie po zadanym czasie zamiast gonic cala liste.
 */
import { bazaSerwerowa } from '../lib/supabase';
import { dociagnijOferty, BladApi } from '../lib/dociaganie';

const arg = new Map<string, string>();
for (const a of process.argv.slice(2)) {
  const [k, v] = a.replace(/^--/, '').split('=');
  arg.set(k, v ?? 'tak');
}

const minut = Number(arg.get('minut') ?? 50);
const naSekunde = Number(arg.get('na-sekunde') ?? 1.5);
const probny = arg.has('probny');

const odstepMs = Math.max(50, Math.round(1000 / Math.max(0.1, naSekunde)));
const koniec = Date.now() + minut * 60_000;

function czekaj(ms: number) {
  return new Promise((r) => setTimeout(r, ms));
}

type Pozycja = {
  id: number; slug: string; isbn: string | null; tytul: string;
  autor_tekst: string | null; bb_oid: string | null;
  api_sprawdzone: string | null; klikniete: string | null;
};

async function main() {
  const baza = bazaSerwerowa();

  console.log('ODSWIEZANIE CEN Z API BUY.BOX');
  console.log(`Budzet czasu : ${minut} min`);
  console.log(`Tempo        : ${naSekunde}/s (odstep ${odstepMs} ms)`);
  console.log(probny ? 'TRYB PROBNY - nic nie zapisuje' : 'Zapis wlaczony');
  console.log('-'.repeat(70));

  /*
   * LISTA DOCIAGANA PORCJAMI, NIE RAZ NA POCZATKU.
   *
   * Pierwsza wersja prosila o 5000 pozycji jednym zapytaniem. PostgREST
   * ma ustawiony limit 1000 wierszy na odpowiedz i obciecie nie jest
   * dla niego bledem, wiec przebieg dostawal 1000, wypisywal
   * "Do odswiezenia: 1000" i konczyl sie przed czasem - wygladajac na
   * skonczony. Przy budzecie 50 minut i tempie 1,5/s miejsca jest na
   * ponad cztery razy tyle, czyli tracilismy wiekszosc kazdej nocy.
   * Katalog 201 tys. pozycji przy 1000 na noc to pol roku.
   *
   * Dociaganie kolejnej porcji dziala, bo lista jest liczona na biezaco:
   * odpytana pozycja dostaje api_sprawdzone i wypada z kolejki. Jesli
   * jednak ta sama pozycja wraca (API nie odpowiedzialo w ogole),
   * pilnuje tego zbior widzianych - bez niego przebieg krecilby sie
   * w kolko po tych samych tytulach.
   */
  const PORCJA = 1000;
  const widziane = new Set<number>();

  async function porcja(): Promise<Pozycja[]> {
    const { data, error } = await baza.rpc('kandydaci_do_odswiezenia', { p_ile: PORCJA });
    if (error) {
      console.error('BLAD POBRANIA LISTY:', error.message);
      process.exit(1);
    }
    return ((data ?? []) as Pozycja[]).filter((k) => !widziane.has(k.id));
  }

  let lista = await porcja();
  console.log(`Do odswiezenia w pierwszej porcji: ${lista.length} pozycji\n`);

  if (probny) {
    for (const k of lista.slice(0, 20)) {
      console.log(
        `  ${k.tytul.slice(0, 44).padEnd(46)}` +
        `${k.klikniete ? 'ogladana' : '        '}  ` +
        `${k.api_sprawdzone ? 'pytana ' + k.api_sprawdzone.slice(0, 16) : 'nigdy nie pytana'}`
      );
    }
    return;
  }

  let zrobione = 0;
  let zOfertami = 0;
  let dopisanych = 0;

  /*
   * HAMULEC NA LIMIT ZAPYTAN.
   *
   * API odmawiajace z powodu tempa wyglada tak samo jak ksiazka bez
   * ofert - dopoki nie odroznimy jednego od drugiego. Teraz
   * odrozniamy, wiec liczymy niepowodzenia POD RZAD. Kilka z rzedu
   * znaczy, ze to nie przypadek, tylko my: przebieg konczy sie sam,
   * zamiast przemielic reszte katalogu na sucho.
   *
   * Pozycje, ktore oberwaly, NIE sa oznaczane jako sprawdzone, wiec
   * wracaja do kolejki przy nastepnym przebiegu.
   */
  const POD_RZAD_DO_PRZERWANIA = 8;
  let niepowodzenPodRzad = 0;
  let niepowodzenRazem = 0;
  let przerwaneLimitem = false;
  let porcji = 1;
  let budzetWyczerpany = false;

  /*
   * RÓWNOLEGLOSC, NIE WYZSZE TEMPO.
   *
   * Pomiar z przebiegu 10-minutowego przy --na-sekunde=4: 388 pozycji,
   * czyli 0,65 na sekunde. Ustawienie tempa nie bylo ograniczeniem -
   * byla nim ODPOWIEDZ API. Kazda pozycja to okolo 1,5 sekundy
   * czekania, bo przerwa liczy sie od poczatku zapytania, wiec gdy
   * zapytanie trwa dluzej niz przerwa, nie czekamy w ogole.
   *
   * Podkrecanie --na-sekunde nic by nie dalo, skoro i tak nie
   * nadazamy. Dziala za to kilka zapytan naraz: dziury po czekaniu
   * wypelnia inna pozycja, a laczne tempo pilnuje wspolna brama.
   *
   * UWAGA NA ZNACZENIE --na-sekunde: brama przepuszcza POZYCJE, a nie
   * zapytania. Jedna pozycja to od jednego do trzech zapytan (oid,
   * numer, tytul), wiec faktyczny ruch moze byc do trzech razy
   * wiekszy. Prawdziwym zabezpieczeniem jest hamulec na odmowach
   * ponizej, nie ta liczba.
   */
  const ROWNOLEGLE = Math.max(1, Math.min(Number(arg.get('rownolegle') ?? 6), 32));
  console.log(`Rownolegle   : ${ROWNOLEGLE} pozycji naraz`);

  let nastepnyStart = Date.now();
  async function bramaTempa() {
    const teraz = Date.now();
    const kiedy = Math.max(teraz, nastepnyStart);
    nastepnyStart = kiedy + odstepMs;
    if (kiedy > teraz) await czekaj(kiedy - teraz);
  }

  while (lista.length > 0 && !budzetWyczerpany) {
    const biezaca = lista;
    let nastepny = 0;

    async function robotnik() {
      for (;;) {
        if (budzetWyczerpany) return;

        if (Date.now() > koniec) {
          if (!budzetWyczerpany) console.log('\nBudzet czasu wyczerpany - konczę.');
          budzetWyczerpany = true;
          return;
        }

        const i = nastepny++;
        if (i >= biezaca.length) return;
        const k = biezaca[i];

        widziane.add(k.id);
        await bramaTempa();

        try {
          const ile = await dociagnijOferty(
            {
              id: k.id, isbn: k.isbn, tytul: k.tytul, autor: k.autor_tekst,
              bbOid: k.bb_oid, apiSprawdzone: k.api_sprawdzone, klikniete: k.klikniete,
            },
            true, // przebieg nocny dziala takze przy wylaczonym dociaganiu
            true  // niepowodzenia API maja tu wylecieć, nie zniknac
          );
          niepowodzenPodRzad = 0;
          zrobione++;
          if (ile > 0) { zOfertami++; dopisanych += ile; }

          if (zrobione % 100 === 0) {
            const minutyZostalo = Math.max(0, Math.round((koniec - Date.now()) / 60000));
            console.log(
              `  ${zrobione} odpytanych  z ofertami: ${zOfertami}  ` +
              `dopisanych: ${dopisanych}  zostalo ${minutyZostalo} min`
            );
          }
        } catch (e) {
          if (!(e instanceof BladApi)) throw e;

          niepowodzenPodRzad++;
          niepowodzenRazem++;
          console.log(
            `  API odmowilo (${e.powod}) przy "${k.tytul.slice(0, 40)}" ` +
            `- ${niepowodzenPodRzad} pod rzad`
          );

          if (niepowodzenPodRzad >= POD_RZAD_DO_PRZERWANIA) {
            console.log('');
            console.log(`>>> ${POD_RZAD_DO_PRZERWANIA} ODMOW POD RZAD - KONCZE`);
            console.log('>>> To nie wyglada na przypadek, tylko na limit zapytan.');
            console.log(`>>> Zmniejsz --rownolegle (teraz ${ROWNOLEGLE})`);
            console.log(`>>> albo --na-sekunde (teraz ${naSekunde}) i powtorz.`);
            console.log('>>> Pozycje, ktore oberwaly, nie zostaly oznaczone jako');
            console.log('>>> sprawdzone, wiec wracaja do kolejki.');
            przerwaneLimitem = true;
            budzetWyczerpany = true;
            return;
          }
        }
      }
    }

    await Promise.all(Array.from({ length: ROWNOLEGLE }, () => robotnik()));

    if (budzetWyczerpany) break;

    lista = await porcja();
    if (lista.length > 0) {
      porcji++;
      console.log(`  porcja ${porcji}: ${lista.length} nowych pozycji w kolejce`);
    } else {
      console.log('\nKolejka pusta - caly katalog odswiezony.');
    }
  }

  /*
   * Nocne odswiezenie licznikow strony glownej. Import robi to sam na
   * koncu, ale dociaganie z API tez zmienia liczbe pozycji z cenami -
   * a tego importu nie widzi.
   */
  const { error: bladLiczb } = await baza.rpc('odswiez_liczby_formatow');
  if (bladLiczb) console.error('Liczniki strony glownej: BLAD', bladLiczb.message);

  const { data: ileNowosci, error: bladNowosci } = await baza.rpc('odswiez_nowosci');
  if (bladNowosci) console.error('Nowosci: BLAD', bladNowosci.message);
  else console.log(`Nowosci      : ${ileNowosci}`);

  console.log('-'.repeat(70));
  if (przerwaneLimitem) console.log('PRZERWANE   : limit zapytan API');
  console.log(`Porcji       : ${porcji}`);
  console.log(`Odmow API    : ${niepowodzenRazem}  (nieoznaczone, wroca do kolejki)`);
  const sekundRazem = Math.max(1, (Date.now() - (koniec - minut * 60_000)) / 1000);
  console.log(`Realne tempo : ${(zrobione / sekundRazem).toFixed(2)} pozycji/s` +
              `  (ustawione ${naSekunde}/s przy ${ROWNOLEGLE} naraz)`);
  console.log(`Odpytanych   : ${zrobione}`);
  console.log(`Z ofertami   : ${zOfertami}`);
  console.log(`Dopisanych   : ${dopisanych}`);
  console.log(`Odrzuconych  : ${zrobione - zOfertami} (API nie zna numeru albo zwrocilo cudzy produkt)`);
}

main().catch((e) => {
  console.error('BLAD:', e instanceof Error ? e.message : e);
  process.exit(1);
});
