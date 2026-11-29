import { zapytajBuybox, type OfertaBB } from './buybox';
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
async function pobierz(k: DoDociagniecia): Promise<OfertaBB[]> {
  if (k.bbOid) {
    const p = await zapytajBuybox({ oid: k.bbOid, name: '', info: '' });
    if (p.length > 0) return p;
  }

  const numer = czystyIsbn(k.isbn);
  if (numer) {
    const p = await zapytajBuybox({ number: numer });
    if (p.length > 0) return p;
  }

  // Bez numeru i bez autora nie pytamy wcale - to prosta droga
  // do przypiecia cudzych ofert do naszej ksiazki.
  if (!k.autor || !k.tytul) return [];
  return zapytajBuybox({ name: k.tytul, info: k.autor });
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
    const oferty = await pobierz(k);
    if (oferty.length === 0) return 0;

    const baza = bazaSerwerowa();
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
