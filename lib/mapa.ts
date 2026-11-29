/**
 * Wspolne dla map strony.
 *
 * 20 000 adresow na plik, nie 50 000, ktore dopuszcza Google.
 * Mniejsze pliki generuja sie szybciej i mniejsze jest ryzyko,
 * ze odpowiedz zostanie urwana w polowie - a wtedy Google widzi
 * uszkodzony plik i zglasza "nie udalo sie pobrac".
 */
export const NA_PLIK = 20000;

export const BAZOWY = 'https://lowcaksiazek.pl';

/**
 * Naglowki mapy strony.
 *
 * Plik NADRZEDNY musi odswiezac sie szybko, bo to on mowi Google,
 * ILE jest czesci. Przy dobowym cache Google widzial piec plikow
 * (100 000 adresow) jeszcze dlugo po tym, jak katalog urosl do
 * 201 103 pozycji, czyli jedenastu czesci - a brakujace szescdziesiat
 * tysiecy stron po prostu nie istnialo dla wyszukiwarki.
 *
 * Same czesci moga lezec w cache dlugo: ich zawartosc zmienia sie
 * powoli, a jest ich duzo i sa duze.
 */
export function naglowkiXml(sekundy = 86400) {
  return {
    'Content-Type': 'application/xml; charset=utf-8',
    'Cache-Control': `public, max-age=600, s-maxage=${sekundy}`,
  };
}

export function wpis(adres: string, czestosc?: string, waga?: string): string {
  return (
    '  <url><loc>' + BAZOWY + adres + '</loc>' +
    (czestosc ? `<changefreq>${czestosc}</changefreq>` : '') +
    (waga ? `<priority>${waga}</priority>` : '') +
    '</url>\n'
  );
}

/** Znaki, ktore w XML musza byc zakodowane. */
export function xml(tekst: string): string {
  return tekst
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}
