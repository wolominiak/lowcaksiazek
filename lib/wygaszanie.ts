/**
 * Ktore oferty wygasic po imporcie feedu.
 *
 * Plik ksiegarni bywa niepelny: Gandalf mial 159 tys. rekordow w listopadzie,
 * 12 tys. 22.12.2026 po poludniu i 93 tys. tej samej nocy. Wygaszenie
 * wszystkiego, czego w takim pliku brakuje, skasowaloby dobre oferty.
 */
export const PROG_PELNEGO = 0.8;
/** Ponizej tego udzialu plik uznajemy za zepsuty i nie scalamy go wcale. */
export const PROG_ZEPSUTEGO = 0.05;
/** Oferta nieobecna we wszystkich plikach tak dlugo wygasa zawsze. */
export const DNI_BEZ_POTWIERDZENIA = 45;

export type Decyzja = { pelny: boolean; udzial: number; od: string };

/**
 * @param przed        dostepne oferty tego zrodla przed importem
 * @param potwierdzone ile z ofert zrodla odswiezyl ten przebieg
 * @param start        moment sprzed pierwszej porcji scalania
 */
export function coWygasic(przed: number, potwierdzone: number, start: Date, wymus = false): Decyzja {
  const udzial = przed > 0 ? potwierdzone / przed : 1;
  const pelny = wymus || udzial >= PROG_PELNEGO;
  // Minuta zapasu: "zebrano" nadaje zegar bazy, a start pochodzi z GitHuba.
  const od = pelny
    ? new Date(start.getTime() - 60_000)
    : new Date(start.getTime() - DNI_BEZ_POTWIERDZENIA * 86_400_000);
  return { pelny, udzial, od: od.toISOString() };
}
