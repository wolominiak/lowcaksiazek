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
  cenySprawdzone: string | null;
  /** Ostatnie przejscie do sklepu z tej pozycji. */
  klikniete?: string | null;
};

export function wymagaOdswiezenia(k: {
  cenySprawdzone: string | null;
  klikniete?: string | null;
}): boolean {
  if (!DOCIAGANIE_WLACZONE) return false;
  if (!k.cenySprawdzone) return true;

  const teraz = Date.now();
  const goraca =
    !!k.klikniete &&
    teraz - new Date(k.klikniete).getTime() < GORACE_PRZEZ_DNI * 24 * 3600_000;

  const prog = (goraca ? SWIEZOSC_GORACE_GODZIN : SWIEZOSC_GODZIN) * 3600_000;
  return teraz - new Date(k.cenySprawdzone).getTime() > prog;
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
function uprosc(t: string): string {
  return t
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/\u0142/g, 'l')
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();
}

function nazwiskaSie(a: string, b: string): boolean {
  const slowa = (t: string) => new Set(uprosc(t).split(' ').filter((w) => w.length >= 3));
  const x = slowa(a);
  return [...slowa(b)].some((w) => x.has(w));
}

/**
 * Czy odpowiedz dotyczy TEJ ksiazki.
 *
 * Sprawdzane inaczej w zaleznosci od tego, o co pytalismy - bo API
 * odbija w kopercie to, co samo dostalo:
 *
 *  - pytanie po oid albo numerze: koperta niesie tytul I autora
 *    ZNALEZIONEGO produktu, wiec oba sa dowodem;
 *  - pytanie samym tytulem, BEZ autora: tytul w kopercie jest echem
 *    naszego i nie dowodzi niczego, ale "info" niesie autora produktu
 *    i to on rozstrzyga.
 *
 * Dlatego nigdy nie wysylamy tytulu RAZEM z autorem: wtedy oba pola
 * sa echem i nie zostaje nic do sprawdzenia. Tak wlasnie do
 * "Dziennika z wiezienia" Palikota weszlo 41 ofert "Przemiany" Kafki.
 */
function toSamaKsiazka(
  nasz: DoDociagniecia,
  odp: OdpowiedzBB,
  tytulJestEchem: boolean
): boolean {
  const naszAutor = (nasz.autor ?? '').trim();
  const ichAutor = odp.autor.trim();

  if (tytulJestEchem) {
    // Zostaje sam autor. Bez niego nie ma czego porownac, wiec
    // odrzucamy - lepiej mniej ofert niz oferty cudzej ksiazki.
    if (!naszAutor || !ichAutor) return false;
    return nazwiskaSie(naszAutor, ichAutor);
  }

  const naszTytul = uprosc(nasz.tytul);
  const ichTytul = uprosc(odp.tytul);
  if (!ichTytul || !naszTytul) return false;

  // Jeden tytul bywa skrocona wersja drugiego ("Chlopki" kontra
  // "Chlopki. Opowiesc o naszych babkach"), ale musi to byc poczatek.
  const zgodny =
    ichTytul === naszTytul ||
    ichTytul.startsWith(naszTytul) ||
    naszTytul.startsWith(ichTytul);
  if (!zgodny) return false;

  if (naszAutor && ichAutor && !nazwiskaSie(naszAutor, ichAutor)) return false;
  return true;
}

async function pobierz(k: DoDociagniecia): Promise<OdpowiedzBB | null> {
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
    if (odp.oferty.length === 0) continue;
    if (!toSamaKsiazka(k, odp, tytulJestEchem)) {
      console.warn(
        'Dociaganie odrzucone, ksiazka', k.id, k.tytul,
        '- pytalismy', JSON.stringify(parametry),
        'a wrocilo:', odp.tytul || '(bez tytulu)', '/', odp.autor || '(bez autora)'
      );
      continue;
    }
    return odp;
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
export async function dociagnijOferty(
  k: DoDociagniecia,
  naZadanie = false
): Promise<number> {
  if (!DOCIAGANIE_WLACZONE && !naZadanie) return 0;
  try {
    const odp = await pobierz(k);
    if (!odp) return 0;
    const oferty = odp.oferty;

    const baza = bazaSerwerowa();

    // Przy okazji zapamietujemy numery sklepow. Bez nich nie da sie
    // zbudowac linku wprost z adresu produktu, a to jedyna droga,
    // ktora nie moze poprowadzic do cudzej ksiazki.
    await zapiszNumerySklepow(oferty);

    const { data, error } = await baza.rpc('dopisz_oferty_api', {
      p_ksiazka: k.id,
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
    return Number(data ?? 0);
  } catch (blad) {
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
  oferty: { sklep: string; shopId: number | null }[]
): Promise<number> {
  const znane = oferty
    .filter((o) => o.shopId && o.sklep)
    .map((o) => ({ nazwa: o.sklep, shopId: o.shopId }));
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
