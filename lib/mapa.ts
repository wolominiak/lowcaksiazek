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

export function naglowkiXml() {
  return {
    'Content-Type': 'application/xml; charset=utf-8',
    'Cache-Control': 'public, max-age=3600, s-maxage=86400',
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
