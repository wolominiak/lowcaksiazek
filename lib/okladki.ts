/**
 * OKLADKI PRZEZ WLASNY ADRES.
 *
 * Okladki wisza na serwerach ksiegarn i kazdy odwiedzajacy pobiera je
 * stamtad. To znaczy, ze o szybkosci naszej strony decyduje czyjs
 * serwer, na ktory nie mamy wplywu.
 *
 * Stan katalogu (29.11.2026): cf-tk.statiki.pl 134 207 okladek,
 * publio.pl 66 875, cf-gd.statiki.pl 21. Dwa pierwsze hosty "cf-"
 * stoja za Cloudflare i chodza szybko. Publio serwuje z wlasnego
 * serwera i to jego okladka potrafi wczytywac sie kilkanascie sekund -
 * a to jedna trzecia katalogu.
 *
 * Przepuszczenie ich przez /api/okladka sprawia, ze pierwsze pobranie
 * placi jeden odwiedzajacy, a kazdy nastepny dostaje plik z brzegu
 * sieci Vercela. Przy okazji przestajemy zalezec od tego, czy
 * ksiegarnia kiedys zablokuje podlinkowywanie z obcej domeny.
 *
 * LISTA HOSTOW JEST OBOWIAZKOWA. Trasa, ktora pobiera dowolny adres
 * podany przez odwiedzajacego, jest otwartym posrednikiem - da sie
 * przez nia pukac do adresow wewnetrznych albo przepuszczac cudzy
 * ruch na nasz rachunek.
 */
export const HOSTY_OKLADEK = new Set([
  'cf-tk.statiki.pl',
  'cf-gd.statiki.pl',
  'publio.pl',
  'www.publio.pl',
]);

export function hostDozwolony(adres: string): boolean {
  try {
    const u = new URL(adres);
    return u.protocol === 'https:' && HOSTY_OKLADEK.has(u.hostname);
  } catch {
    return false;
  }
}

/**
 * Adres do wstawienia w <img src>.
 *
 * Host spoza listy wraca BEZ ZMIANY, a nie jako blad. Nowy feed doklada
 * nowy serwer okladek i wtedy jego obrazki po prostu chodza tak jak
 * dotad - wolniej, ale chodza. Lepiej, zeby cos dzialalo gorzej, niz
 * zeby zniknelo, bo ktos zapomnial dopisac host.
 */
export function adresOkladki(adres: string | null | undefined): string | null {
  if (!adres) return null;
  if (!hostDozwolony(adres)) return adres;
  return '/api/okladka?a=' + encodeURIComponent(adres);
}
