import { zapytajBuyboxPelne, type OdpowiedzBB } from './buybox';
import { bazaSerwerowa } from './supabase';

/**
 * DOCIAGANIE OFERT Z API BUY.BOX
 *
 * Po co, skoro mamy feedy: feed daje ceny tylko tych ksiegarn, ktore
 * publikuja pliki produktowe. API zwraca oferty WSZYSTKICH ksiegarn
 * partnera. Stara wersja serwisu chodzila wylacznie na API i pokazywala
 * 41 ofert tam, gdzie my z dwoch feedow mamy 4 - a to jest dokladnie
 * ta liczba, ktora widac w wyniku Google i ktora decyduje o kliknieciu.
 *
 * DLACZEGO NIE HURTEM. Jedno zapytanie przypada na jedna ksiazke.
 * Przy 201 tysiacach pozycji i pieciu zapytaniach na sekunde pelny
 * przebieg trwa jedenascie godzin. Stara wersja rozwiazywala to
 * systemem poziomow i odswiezala okolo 2500 najgoretszych tytulow,
 * reszta katalogu chodzila na nieswiezych cenach.
 *
 * My robimy to inaczej: dociagamy wtedy, gdy ktos faktycznie patrzy.
 * Strona renderuje sie natychmiast z bazy, a odswiezenie leci PO
 * odpowiedzi. Ksiazki, ktorych nikt nie oglada, nie kosztuja nic.
 */

/**
 * WYLACZNIK AWARYJNY.
 *
 * Wlaczone dociaganie dopisalo do "Dziennika z wiezienia" Palikota
 * 41 ofert "Przemiany" Kafki po 3,30 zl - przy zapytaniu po NUMERZE
 * ISBN, czyli ta sciezka, ktora miala byc pewna. Potwierdzone
 * klinieciem: link prowadzil do Kafki.
 *
 * Falszywa cena na porownywarce cen jest gorsza niz brak ceny, wiec
 * dociaganie stoi, dopoki nie bedzie potrafilo sprawdzic, CO wrocilo.
 * Wlaczenie: zmienna srodowiskowa DOCIAGANIE=1 - swiadomie wymaga
 * decyzji, a nie samego wdrozenia.
 */
export const DOCIAGANIE_WLACZONE = process.env.DOCIAGANIE === '1';

/*
 * POZIOMY SWIEZOSCI.
 *
 * Stara wersja serwisu miala to samo, zapisane jako tier_dni:
 * pozycja, ktora ktos ogladal, odswiezala sie co godzine, a reszta
 * katalogu co tydzien albo co miesiac. Sens jest prosty: cena,
 * na ktora nikt nie patrzy, moze poczekac, a cena na stronie,
 * do ktorej ludzie klikaja, nie moze byc nieaktualna.
 *
 * My mamy lepszy sygnal niz tamta wersja. Ona zgadywala po roku
 * wydania i liczbie wejsc z wlasnego licznika odslon; my wiemy,
 * z ktorej pozycji ktos naprawde PRZESZEDL DO SKLEPU - czyli byl
 * gotow kupic. To najmocniejszy dowod zainteresowania, jaki ten
 * serwis moze miec.
 */
export const SWIEZOSC_GORACE_GODZIN = 2;
export const SWIEZOSC_GODZIN = 24;
/** Po tylu dniach bez przejscia pozycja przestaje byc "goraca". */
const GORACE_PRZEZ_DNI = 7;

export type DoDociagniecia = {
  id: number;
  isbn: string | null;
  tytul: string;
  autor: string | null;
  bbOid: string | null;
  /** Kiedy ostatnio PYTALISMY API o te pozycje. */
  apiSprawdzone: string | null;
  /** Ostatnie przejscie do sklepu z tej pozycji. */
  klikniete?: string | null;
};

export function wymagaOdswiezenia(k: {
  apiSprawdzone: string | null;
  klikniete?: string | null;
}): boolean {
  if (!DOCIAGANIE_WLACZONE) return false;

  /*
   * Liczy sie czas ostatniego ZAPYTANIA DO API, nie ostatniego
   * przeliczenia licznikow. ceny_sprawdzone ustawia kazdy import
   * i kazde scalenie, wiec na niej caly katalog wygladal na swiezo
   * sprawdzony i dociaganie nie ruszalo przez dobe - mimo ze do API
   * nikt nie zadzwonil. "Walka psow" miala przez to 2 oferty po 5,99
   * przy pieciu w widzecie BUY.BOX, z najtansza za 4,79.
   */
  if (!k.apiSprawdzone) return true;

  const teraz = Date.now();
  const goraca =
    !!k.klikniete &&
    teraz - new Date(k.klikniete).getTime() < GORACE_PRZEZ_DNI * 24 * 3600_000;

  const prog = (goraca ? SWIEZOSC_GORACE_GODZIN : SWIEZOSC_GODZIN) * 3600_000;
  return teraz - new Date(k.apiSprawdzone).getTime() > prog;
}

/** ISBN w postaci, ktorej oczekuje API: same cyfry i ewentualne X. */
function czystyIsbn(isbn: string | null): string | null {
  if (!isbn) return null;
  const s = isbn.replace(/[^0-9Xx]/g, '').toUpperCase();
  return s.length === 13 || s.length === 10 ? s : null;
}

/**
 * Jedno zapytanie, w kolejnosci od najpewniejszej do najmniej pewnej.
 *
 * 1. oid - wskazuje konkretny produkt, uzywany tam, gdzie API mylilo
 *    pozycje i trzeba bylo je przypiac recznie.
 * 2. number - ISBN. Identyfikuje konkretne WYDANIE, wiec pomylki
 *    znikaja u zrodla. Stara wersja nauczyla sie tego na bledzie,
 *    w ktorym "Siedem siostr" Lucindy Riley dostawalo oferty
 *    "Kuracji witamina D3" Jeffa Bowlesa.
 * 3. tytul i autor - TYLKO gdy nie ma numeru. Dopasowanie tekstowe
 *    potrafi trafic w zupelnie inna ksiazke, wiec bez autora nawet
 *    nie probujemy.
 */
/**
 * Czy odpowiedz dotyczy TEJ ksiazki.
 *
 * Koperta odpowiedzi niesie tytul i autora znalezionego produktu
 * i jest to jedyny sposob, zeby to sprawdzic. Bez tego do "Dziennika
 * z wiezienia" Palikota dopisalo sie 41 ofert "Przemiany" Kafki -
 * przy zapytaniu po numerze ISBN, czyli ta sciezka, ktora miala byc
 * pewna. Falszywa cena na porownywarce cen podwaza jedyna rzecz,
 * dla ktorej ktokolwiek tu wchodzi.
 */
/*
 * SPRAWDZANIE ODPOWIEDZI SIEDZI W BAZIE, nie tutaj.
 *
 * Mialem tu wlasne porownanie autorow napisane obok istniejacego
 * public.autor_pasuje() - i nie znalo ono reguly z punktu 2
 * dokumentacji: jedna strona konkretna, druga zbiorowa to ROZNE
 * ksiazki, a nie brak danych. Moja wersja laczyla po wspolnym slowie,
 * wiec "Praca zbiorowa" pasowala do wszystkiego.
 *
 * Teraz odpowiedz ocenia public.odpowiedz_pasuje(), wywolywana przez
 * dopisz_oferty_api PRZED zapisem - jedna implementacja, ustawiona
 * tak, ze nie da sie jej ominac inna droga.
 */

type Wynik = { odp: OdpowiedzBB; tytulJestEchem: boolean };

async function pobierz(k: DoDociagniecia): Promise<Wynik | null> {
  /*
   * Trzy proby, od najpewniejszej. Kazda ma wlasny sposob sprawdzenia,
   * bo kazda inaczej wypelnia koperte odpowiedzi.
   */
  const proby: { parametry: Record<string, string>; tytulJestEchem: boolean }[] = [];

  if (k.bbOid) {
    proby.push({ parametry: { oid: k.bbOid }, tytulJestEchem: false });
  }

  const numer = czystyIsbn(k.isbn);
  if (numer) {
    proby.push({ parametry: { number: numer }, tytulJestEchem: false });
  }

  /*
   * Szukanie tytulem - tak dzialala stara wersja serwisu i tak widac
   * zapytania w panelu partnera. Roznica jest jedna, ale zasadnicza:
   * NIE podajemy autora. Dzieki temu pole "info" w odpowiedzi niesie
   * autora ZNALEZIONEGO produktu zamiast odbijac naszego - i jest
   * czym sprawdzic, czy to ta sama ksiazka.
   */
  if (k.tytul && (k.autor ?? '').trim()) {
    proby.push({ parametry: { name: k.tytul }, tytulJestEchem: true });
  }

  if (proby.length === 0) return null;

  for (const { parametry, tytulJestEchem } of proby) {
    const odp = await zapytajBuyboxPelne(parametry);

    /*
     * API NIE ODPOWIEDZIALO - to nie jest "brak ofert".
     *
     * Przerywamy od razu, zamiast probowac kolejnych wariantow:
     * skoro serwer odmawia, nastepne pytanie tez odmowi, a kazda
     * proba to dodatkowe obciazenie dokladnie wtedy, gdy nie nalezy
     * go dokladac. Wywolujacy rozpozna to po polu blad i NIE oznaczy
     * pozycji jako sprawdzonej.
     */
    if (odp.blad) return { odp, tytulJestEchem };

    if (odp.oferty.length === 0) continue;
    // Oceny dokonuje baza przy zapisie - tutaj tylko oddajemy koperte
    // razem z informacja, czy tytul w niej jest echem naszego pytania.
    return { odp, tytulJestEchem };
  }
  return null;
}

/**
 * Dociaga oferty i dopisuje je do katalogu.
 *
 * Nie rzuca wyjatkiem: to praca w tle po wyslaniu odpowiedzi, wiec
 * blad ma trafic do dziennika, a nie wywrocic zadanie uzytkownika.
 *
 * Wszystkie dopisane oferty maja zrodlo = 'buybox'. Gdyby dopasowanie
 * okazalo sie zle, calosc cofa jedno polecenie w bazie, nie ruszajac
 * ofert z feedow.
 */
/** Niepowodzenie zapytania do API - odrozniane od braku ofert. */
export class BladApi extends Error {
  constructor(public readonly powod: string, public readonly kod: number) {
    super(powod);
    this.name = 'BladApi';
  }
}

export async function dociagnijOferty(
  k: DoDociagniecia,
  naZadanie = false,
  /*
   * Czy niepowodzenie API ma wyleciec na zewnatrz.
   *
   * Strona ksiazki ma je przelknac - czytelnik nie powinien zobaczyc
   * bledu dlatego, ze partner akurat nie odpowiada. Przebieg nocny
   * MUSI je zobaczyc: po liczbie niepowodzen poznaje, ze przekroczyl
   * limit zapytan, i ma sie wtedy zatrzymac, a nie mielic katalog na
   * sucho.
   */
  rzucajBledyApi = false
): Promise<number> {
  if (!DOCIAGANIE_WLACZONE && !naZadanie) return 0;
  try {
    const wynik = await pobierz(k);
    if (!wynik) return 0;
    const { odp, tytulJestEchem } = wynik;

    /*
     * Niepowodzenie zapytania konczy sie TUTAJ, bez zapisu.
     * Oznaczenie api_sprawdzone wylaczyloby te pozycje z kolejki na
     * dobe za cudzy problem, a przy limicie zapytan wylaczyloby caly
     * katalog w jednym przebiegu.
     */
    if (odp.blad) {
      throw new BladApi(odp.blad, odp.kod ?? 0);
    }

    const oferty = odp.oferty;

    const baza = bazaSerwerowa();

    // Przy okazji zapamietujemy numery sklepow. Bez nich nie da sie
    // zbudowac linku wprost z adresu produktu, a to jedyna droga,
    // ktora nie moze poprowadzic do cudzej ksiazki.
    await zapiszNumerySklepow(oferty);

    /*
     * Uzupelnienie brakujacego autora.
     *
     * Feedy Empika i Swiata Ksiazki nie podaja autora wcale, a bez
     * niego pozycja nie ma odnosnika do autora, nie trafia na jego
     * strone i nie da sie jej bezpiecznie scalic z innym wydaniem.
     * Koperta odpowiedzi niesie autora produktu, wiec bierzemy go
     * przy okazji - ale TYLKO gdy pole jest puste; autora z feedu
     * nie nadpisujemy, bo feed podaje go za wydawca.
     */
    if (odp.autor) {
      const { error: bladAutora } = await baza.rpc('uzupelnij_autora', {
        p_ksiazka: k.id,
        p_autor: odp.autor,
      });
      if (bladAutora) {
        console.error('Uzupelnienie autora, ksiazka', k.id, '-', bladAutora.message);
      }
    }

    const { data, error } = await baza.rpc('dopisz_oferty_api', {
      p_ksiazka: k.id,
      p_tytul: odp.tytul,
      p_autor: odp.autor,
      p_tytul_echo: tytulJestEchem,
      p_oferty: oferty.map((o) => ({
        sklep: o.sklep,
        cena: o.cena,
        url: o.url,
        id: o.id,
        format: o.format,
        abonament: o.abonament,
      })),
    });

    if (error) {
      console.error('Dociaganie ofert, ksiazka', k.id, '-', error.message);
      return 0;
    }
    const ile = Number(data ?? 0);
    if (ile === 0) {
      console.warn(
        'Dociaganie bez skutku, ksiazka', k.id, k.tytul,
        '- koperta:', odp.tytul || '(bez tytulu)', '/', odp.autor || '(bez autora)',
        tytulJestEchem ? '(tytul byl echem)' : ''
      );
    }
    return ile;
  } catch (blad) {
    if (rzucajBledyApi && blad instanceof BladApi) throw blad;
    console.error('Dociaganie ofert, ksiazka', k.id, '-', blad);
    return 0;
  }
}

/**
 * Zapamietanie numerow sklepow z odpowiedzi API.
 *
 * shopId sklada sie na adres linkclick, ktorym owijamy adres produktu
 * z feedu. Numery przychodza przy okazji kazdej odpowiedzi, wiec
 * zbieramy je mimochodem, zamiast utrzymywac osobna liste.
 */
export async function zapiszNumerySklepow(
  oferty: { sklep: string; shopId: number | null; logo?: string }[]
): Promise<number> {
  const znane = oferty
    .filter((o) => o.shopId && o.sklep)
    .map((o) => ({ nazwa: o.sklep, shopId: o.shopId, logo: o.logo || null }));
  if (znane.length === 0) return 0;

  try {
    const { data, error } = await bazaSerwerowa().rpc('zapisz_sklepy_bb', {
      p_sklepy: znane,
    });
    if (error) {
      console.error('Zapis numerow sklepow:', error.message);
      return 0;
    }
    return Number(data ?? 0);
  } catch (blad) {
    console.error('Zapis numerow sklepow:', blad);
    return 0;
  }
}
