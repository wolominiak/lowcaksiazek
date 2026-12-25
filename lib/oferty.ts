import type { Format } from './supabase';

/**
 * Logika grupowania ofert.
 *
 * Celowo W OSOBNYM module, nie razem z komponentem zakladek.
 * Komponent ma dyrektywe 'use client', a w App Routerze KAZDY eksport
 * z modulu klienckiego staje sie dla serwera odnosnikiem, a nie
 * prawdziwa funkcja. Wywolanie takiej funkcji w komponencie
 * serwerowym konczy sie wyjatkiem dopiero w czasie dzialania -
 * budowanie tego nie wychwyci, bo strona ksiazki renderuje sie
 * na zadanie.
 */

export type OfertaWidok = {
  id: number;
  format: Format;
  cena: number;
  url: string;
  sklep: string;
  logo: string | null;
  abonament: boolean;
  /** Dzien, z ktorego pochodzi cena - tylko gdy jest stara. */
  staraZ: string | null;
};

export type Grupa = {
  format: Format;
  oferty: OfertaWidok[];
  najtansza: number;
};

/**
 * Kolejnosc zakladek - stala, niezalezna od cen.
 *
 * Pierwsza dostepna otwiera sie domyslnie, czyli zwykle papier.
 * Kusi, zeby otwierac te z najnizsza cena, ale wtedy uzytkownik
 * szukajacy ksiazki papierowej trafia na audiobook i musi sie cofac.
 * Kolejnosc stala jest przewidywalna.
 */
export const KOLEJNOSC_FORMATOW: Format[] = ['papier', 'ebook', 'audiobook', 'uzywana'];

export function pogrupuj(oferty: OfertaWidok[]): Grupa[] {
  const grupy: Grupa[] = [];
  for (const format of KOLEJNOSC_FORMATOW) {
    const lista = oferty
      .filter((o) => o.format === format)
      /*
       * Oferty abonamentowe ZAWSZE na koncu, niezaleznie od kwoty.
       *
       * 22,90 zl w Audiotece to miesieczna oplata za dostep do calego
       * katalogu, a nie cena tego tytulu. Postawiona na pierwszym
       * miejscu zabralaby zolte wyroznienie prawdziwej najtanszej
       * ofercie i obiecywala kwote, ktorej za te ksiazke nie da sie
       * zaplacic. Zostaje na liscie, bo dla kogos z abonamentem jest
       * uzyteczna - ale nie udaje najlepszej ceny.
       */
      .sort((a, b) => {
        if (a.abonament !== b.abonament) return a.abonament ? 1 : -1;
        /*
         * Stare ceny pod swiezymi: kwota sprzed miesiaca nie moze
         * zabrac wyroznienia dzisiejszej.
         */
        if (!!a.staraZ !== !!b.staraZ) return a.staraZ ? 1 : -1;
        return a.cena - b.cena;
      });
    if (lista.length === 0) continue;

    /*
     * JEDNA KSIEGARNIA RAZ, z najnizsza cena.
     *
     * Ten sam sklep potrafi miec kilka ofert na ten sam tytul, bo
     * sprzedaje rozne wydania: "Wampir" Reymonta ma w Gandalfie trzy
     * pozycje po 32,35, 41,94 i 42,79 zl. Formalnie to rozne produkty,
     * ale na liscie porownania cen wyglada to na blad, a czytelnika
     * interesuje jedna liczba: ile najmniej zaplaci w tym sklepie.
     *
     * Lista jest juz posortowana - abonamenty na koncu, stare ceny
     * przed nimi, reszta po cenie rosnaco - wiec pierwsza oferta kazdego sklepu jest ta
     * wlasciwa.
     */
    const widziane = new Set<string>();
    const bezPowtorzen = lista.filter((o) => {
      if (widziane.has(o.sklep)) return false;
      widziane.add(o.sklep);
      return true;
    });

    const kupne = bezPowtorzen.filter((o) => !o.abonament);
    const najtansza = (kupne.length > 0 ? kupne : bezPowtorzen)[0].cena;
    grupy.push({ format, oferty: bezPowtorzen, najtansza });
  }
  return grupy;
}
