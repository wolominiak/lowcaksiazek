/**
 * ROZPOZNAWANIE BLEDOW, KTORE ZA CHWILE MINA.
 *
 * Osobny modul, bo korzysta z tego i skrypt importu, i jego testy -
 * a skrypt wykonuje main() przy samym wczytaniu, wiec nie da sie
 * z niego nic zaimportowac bez uruchomienia calego importu.
 */

/**
 * Limit czasu pojedynczej instrukcji w bazie.
 *
 * TO NIE JEST blad przejsciowy i nie wolno go tak traktowac:
 * ponowienie tej samej porcji skonczy sie tak samo. Odpowiedzia jest
 * MNIEJSZA porcja - patrz wPorcjach w skrypcie importu.
 */
export function toLimitCzasu(komunikat: string): boolean {
  return /statement timeout|canceling statement/i.test(komunikat);
}

/**
 * Blad, ktory za chwile moze juz nie wystepowac.
 *
 * Supabase stoi za Cloudflare i przy obciazeniu potrafi oddac STRONE
 * HTML z bledem 520 zamiast odpowiedzi API - czyli blad przychodzi
 * jako dokument, nie jako komunikat bazy. Jedno takie mrugniecie
 * zabijalo caly przebieg: import TaniejKsiazki padl na zapisie do
 * tabeli przejsciowej po tym, jak sparsowal juz pol feedu.
 *
 * Rozpoznajemy po tresci, bo klient oddaje nam goly tekst odpowiedzi.
 */
export function toPrzejsciowy(komunikat: string): boolean {
  return /\b50[0234]\b|\b520\b|fetch failed|ECONNRESET|socket hang up|terminated|Bad Gateway|unknown error/i
    .test(komunikat);
}

export function czekaj(ms: number): Promise<unknown> {
  return new Promise((r) => setTimeout(r, ms));
}

/**
 * Ponawia krok, ktory padl z powodu przejsciowego.
 *
 * Odstepy rosna, bo przyczyna jest zwykle obciazenie bazy - szybkie
 * ponawianie dokladaloby do tego, przed czym uciekamy.
 *
 * Akcja zwraca komunikat bledu albo null. Blad NIEprzejsciowy wraca
 * od razu, bez ani jednej dodatkowej proby: ponawianie "brak wiersza
 * w tabeli sklepy" tylko ukryloby prawdziwa przyczyne.
 */
export async function zPonawianiem(
  etykieta: string,
  prob: number,
  akcja: () => Promise<string | null>,
  loguj: (s: string) => void = console.log
): Promise<string | null> {
  let odstep = 5000;

  for (let i = 1; ; i++) {
    const blad = await akcja();
    if (!blad || !toPrzejsciowy(blad) || i >= prob) return blad;

    const skrot = blad.replace(/\s+/g, ' ').slice(0, 80);
    loguj(`  ${etykieta}: blad przejsciowy (${skrot}) - ponawiam za ${odstep / 1000} s [${i}/${prob - 1}]`);
    await czekaj(odstep);
    odstep = Math.min(odstep * 2, 60_000);
  }
}
