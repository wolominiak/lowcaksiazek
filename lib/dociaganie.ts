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

/** Jak dlugo oferty z API uznajemy za swieze. */
export const SWIEZOSC_GODZIN = 12;

export type DoDociagniecia = {
  id: number;
  isbn: string | null;
  tytul: string;
  autor: string | null;
  bbOid: string | null;
  cenySprawdzone: string | null;
};

export function wymagaOdswiezenia(k: { cenySprawdzone: string | null }): boolean {
  if (!DOCIAGANIE_WLACZONE) return false;
  if (!k.cenySprawdzone) return true;
  const wiek = Date.now() - new Date(k.cenySprawdzone).getTime();
  return wiek > SWIEZOSC_GODZIN * 3600_000;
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
function toSamaKsiazka(nasz: DoDociagniecia, odp: OdpowiedzBB): boolean {
  const uprosc = (t: string) =>
    t.toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/\u0142/g, 'l')
      .replace(/[^a-z0-9]+/g, ' ')
      .trim();

  const naszTytul = uprosc(nasz.tytul);
  const ichTytul = uprosc(odp.tytul);

  // Brak tytulu w odpowiedzi = brak dowodu. Nie przyjmujemy ofert
  // na sama wiare, bo to wlasnie tak wszedl Kafka.
  if (!ichTytul || !naszTytul) return false;

  // Jeden tytul bywa skrocona wersja drugiego ("Chlopki" kontra
  // "Chlopki. Opowiesc o naszych babkach"), ale musi to byc poczatek,
  // a nie przypadkowy fragment w srodku.
  const tytulZgodny =
    ichTytul === naszTytul ||
    ichTytul.startsWith(naszTytul) ||
    naszTytul.startsWith(ichTytul);
  if (!tytulZgodny) return false;

  // Autor, gdy obie strony go podaja: wystarczy wspolne nazwisko.
  const naszAutor = uprosc(nasz.autor ?? '');
  const ichAutor = uprosc(odp.autor);
  if (naszAutor && ichAutor) {
    const slowa = (t: string) => new Set(t.split(' ').filter((w) => w.length >= 3));
    const a = slowa(naszAutor);
    const wspolne = [...slowa(ichAutor)].some((w) => a.has(w));
    if (!wspolne) return false;
  }

  return true;
}

/**
 * Jedno zapytanie, w kolejnosci od najpewniejszej do najmniej pewnej.
 *
 * Uwaga: zadna z nich nie jest pewna sama w sobie. Zapytanie po
 * numerze ISBN tez zwracalo cudzy produkt, wiec KAZDA odpowiedz
 * przechodzi przez toSamaKsiazka().
 */
async function pobierz(k: DoDociagniecia): Promise<OdpowiedzBB | null> {
  /*
   * TYLKO ZAPYTANIA PO IDENTYFIKATORZE. Tytul odpada calkowicie.
   *
   * Przy zapytaniu z parametrem "name" API ODBIJA nasz wlasny tytul
   * w kopercie odpowiedzi - wiec sprawdzenie porownuje nasza nazwe
   * z nasza nazwa i zawsze wypada pozytywnie, a oferty moga byc
   * czyjekolwiek. Tak wlasnie do "Dziennika z wiezienia" Palikota
   * dopisalo sie 41 ofert "Przemiany" Kafki: zapytanie po numerze
   * nie znalazlo nic, kod zszedl na tytul, a koperta potwierdzila
   * sama siebie.
   *
   * Przy zapytaniu po numerze albo po oid koperta niesie tytul
   * ZNALEZIONEGO produktu i jest niezaleznym dowodem - sprawdzone:
   * dla ISBN-u "Chlopek" wrocilo "Chlopki / Joanna Kuciel-Frydryszak".
   *
   * Cena: ksiazki bez numeru ISBN nie dostana ofert z API. Lepiej
   * mniej ofert niz oferty cudzej ksiazki.
   */
  const proby: Record<string, string>[] = [];
  if (k.bbOid) proby.push({ oid: k.bbOid });
  const numer = czystyIsbn(k.isbn);
  if (numer) proby.push({ number: numer });
  if (proby.length === 0) return null;

  for (const parametry of proby) {
    const odp = await zapytajBuyboxPelne(parametry);
    if (odp.oferty.length === 0) continue;
    if (!toSamaKsiazka(k, odp)) {
      console.warn(
        'Dociaganie odrzucone, ksiazka', k.id, k.tytul,
        '- pytalismy', JSON.stringify(parametry),
        'a wrocilo:', odp.tytul || '(koperta bez tytulu)', '/', odp.autor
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
