/**
 * Swiezosc cen. Osobny modul bez dostepu do bazy, bo korzysta z niego
 * takze komponent dzialajacy w przegladarce.
 */
export const SWIEZOSC_GORACE_GODZIN = 2;
export const SWIEZOSC_GODZIN = 24;
/** Po tylu dniach bez przejscia do sklepu pozycja przestaje byc "goraca". */
const GORACE_PRZEZ_DNI = 7;
const GODZINA = 3600_000;

/**
 * Czy pora zapytac API o te ksiazke.
 *
 * Liczy sie czas ostatniego ZAPYTANIA DO API, nie ostatniego
 * przeliczenia licznikow. ceny_sprawdzone ustawia kazdy import
 * i kazde scalenie, wiec na niej caly katalog wygladal na swiezo
 * sprawdzony i dociaganie nie ruszalo przez dobe - mimo ze do API
 * nikt nie zadzwonil. "Walka psow" miala przez to 2 oferty po 5,99
 * przy pieciu w widzecie BUY.BOX, z najtansza za 4,79.
 */
export function pora(apiSprawdzone: string | null, klikniete?: string | null, teraz = Date.now()): boolean {
  if (!apiSprawdzone) return true;
  const goraca = !!klikniete && teraz - Date.parse(klikniete) < GORACE_PRZEZ_DNI * 24 * GODZINA;
  const prog = (goraca ? SWIEZOSC_GORACE_GODZIN : SWIEZOSC_GODZIN) * GODZINA;
  return teraz - Date.parse(apiSprawdzone) > prog;
}

/** Cenniki ksiegarn przychodza raz w tygodniu, dzien zapasu na nocny import. */
const STARA = 8 * 24 * GODZINA;
export const staraCena = (zebrano: string, teraz = Date.now()) => teraz - Date.parse(zebrano) > STARA;

/** "29 listopada" */
export const dzien = (d: string) =>
  new Date(d).toLocaleDateString('pl-PL', { day: 'numeric', month: 'long', timeZone: 'Europe/Warsaw' });

/** Gdy w danym formacie sa swieze ceny, stare nie licza sie do "Najtaniej". */
export function bezStarych<T extends { format: string; zebrano: string; sklepy: { abonament: boolean } | null }>(
  oferty: T[], teraz = Date.now()
): T[] {
  const swieza = (o: T) => !staraCena(o.zebrano, teraz);
  const formaty = new Set(oferty.filter((o) => swieza(o) && !o.sklepy?.abonament).map((o) => o.format));
  return oferty.filter((o) => swieza(o) || !formaty.has(o.format));
}
