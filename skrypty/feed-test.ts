/**
 * TESTY PARSERA FEEDOW - bez sieci.
 *
 * Kazda probka odwzorowuje uklad potwierdzony na prawdziwym rekordzie
 * danego sklepu i opisany w dokumentacja/buybox.md oraz w komentarzach
 * starej wersji. Uruchom po kazdej zmianie w lib/feedy.ts:
 *
 *   npx tsx skrypty/feed-test.ts
 */

import { REJESTR, zRekordu } from '../lib/feedy';
import { rekordyZTekstu } from '../lib/feed-czytnik';

type Przypadek = {
  nazwa: string;
  klucz: keyof typeof REJESTR;
  xml: string;
  oczekiwane: Record<string, unknown>;
};

const PRZYPADKI: Przypadek[] = [
  {
    nazwa: 'Woblink ads4books: autor w <a name> luzem w <o>, kontener <attr>',
    klucz: 'woblink-ebook',
    xml: `<offers><o url="https://woblink.com/ksiazka/1" price="29,90" price_base="39.90">
            <name>Chłopki</name>
            <cat>Literatura</cat>
            <imgs><main url="https://woblink.com/ok.jpg"/></imgs>
            <attr><a name="ISBN">9788366520-20</a></attr>
            <a name="Autor">Joanna Kuciel-Frydryszak</a>
          </o></offers>`,
    oczekiwane: {
      isbn: '978836652020',
      tytul: 'Chłopki',
      autor: 'Joanna Kuciel-Frydryszak',
      cena: 29.9,
      cenaKatalogowa: 39.9,
      format: 'ebook',
      okladka: 'https://woblink.com/ok.jpg',
    },
  },
  {
    nazwa: 'Woblink generic: autorzy w zagniezdzonym <authors>',
    klucz: 'woblink-ksiazka',
    xml: `<offers><o url="https://woblink.com/k/2" price="45.00">
            <name>Cierń</name>
            <attr><a name="ISBN">9788399999999</a></attr>
            <authors><author>Przemysław Żarski</author><author>Ktoś Drugi</author></authors>
          </o></offers>`,
    oczekiwane: { isbn: '9788399999999', autor: 'Przemysław Żarski', format: 'papier', cena: 45 },
  },
  {
    nazwa: 'TaniaKsiazka: kontener <attrs>, format auto po Oprawie',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/3" price="33,99">
            <name>Siedem sióstr</name>
            <cat>Książki / Literatura piękna</cat>
            <attrs>
              <a name="ISBN">978-83-8032-000-1</a>
              <a name="Autor">Lucinda Riley</a>
              <a name="Oprawa">miękka</a>
            </attrs>
          </o></offers>`,
    oczekiwane: { isbn: '9788380320001', autor: 'Lucinda Riley', format: 'papier', cena: 33.99 },
  },
  {
    nazwa: 'Swiat Ksiazki: brak autora, cena 33.500000, dopisek w tytule',
    klucz: 'swiatksiazki-ksiazka',
    xml: `<offers><o url="https://swiatksiazki.pl/p/4" price="33.500000">
            <name>Kairos | Odbiór w księgarni za 0 zł lub wysyłka od 8,99 zł</name>
            <attrs><a name="ISBN">9788381439992</a><a name="Producent">Świat Książki</a></attrs>
          </o></offers>`,
    oczekiwane: { isbn: '9788381439992', tytul: 'Kairos', autor: '', cena: 33.5, format: 'papier' },
  },
  {
    nazwa: 'Audioteka: ISBN jako ATRYBUT <o>, nie jako pole',
    klucz: 'audioteka',
    xml: `<offers><o url="https://audioteka.com/pl/a/5" price="14.99" ISBN="9788326800000">
            <name>Monotowns</name>
            <attrs><a name="Autor">Zupagrafika</a><a name="Lektor">Ktoś</a></attrs>
          </o></offers>`,
    oczekiwane: { isbn: '9788326800000', autor: 'Zupagrafika', format: 'audiobook', cena: 14.99 },
  },
  {
    nazwa: 'Publio: inny standard, rekord <product>, wszystko w znacznikach',
    klucz: 'publio',
    xml: `<products><product>
            <title>Brama nad Bugiem</title>
            <authors>Ronald Szafraniec</authors>
            <isbns>9788312345678, 9788312345679</isbns>
            <price>7.10</price>
            <productUrl>https://publio.pl/p/6</productUrl>
            <imageUrl>https://publio.pl/ok.jpg</imageUrl>
            <formats>mp3</formats>
          </product></products>`,
    oczekiwane: {
      isbn: '9788312345678',
      tytul: 'Brama nad Bugiem',
      autor: 'Ronald Szafraniec',
      cena: 7.1,
      format: 'audiobook',
      okladka: 'https://publio.pl/ok.jpg',
    },
  },
  {
    nazwa: 'Format auto: mp3 wygrywa z kategoria zawierajaca "ebook"',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/7" price="19.99">
            <name>Coś</name>
            <cat>Ebooki i audiobooki</cat>
            <attrs><a name="ISBN">9788300000001</a><a name="Autor">X Y</a><a name="Format">MP3</a></attrs>
          </o></offers>`,
    oczekiwane: { format: 'audiobook' },
  },
];

type Odrzucenie = { nazwa: string; klucz: keyof typeof REJESTR; xml: string; powod: string };

const ODRZUCENIA: Odrzucenie[] = [
  {
    nazwa: 'Rekord bez ISBN jest pomijany',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="u" price="10"><name>Bez numeru</name>
            <attrs><a name="Autor">A B</a></attrs></o></offers>`,
    powod: 'bez_isbn',
  },
  {
    nazwa: 'Rekord z cena zero jest pomijany',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="u" price="0"><name>Darmowa</name>
            <attrs><a name="ISBN">9788300000002</a></attrs></o></offers>`,
    powod: 'bez_ceny',
  },
  {
    nazwa: 'ISBN krotszy niz 10 znakow jest odrzucany',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="u" price="10"><name>Zly numer</name>
            <attrs><a name="ISBN">12345</a></attrs></o></offers>`,
    powod: 'bez_isbn',
  },
];

let bledow = 0;

function sprawdz(nazwa: string, mam: unknown, oczekiwane: unknown, pole: string) {
  const zgoda = JSON.stringify(mam) === JSON.stringify(oczekiwane);
  if (!zgoda) {
    bledow++;
    console.log(`     ${pole}: BLAD  mam ${JSON.stringify(mam)}, oczekiwane ${JSON.stringify(oczekiwane)}`);
  }
  return zgoda;
}

async function main() {
  console.log('TESTY PARSERA FEEDOW\n' + '='.repeat(62) + '\n');

  for (const p of PRZYPADKI) {
    const f = REJESTR[p.klucz];
    const rekordy = await rekordyZTekstu(p.xml, f.rekord ?? 'o');

    if (rekordy.length !== 1) {
      bledow++;
      console.log(`[BLAD] ${p.nazwa}\n     odczytano ${rekordy.length} rekordow zamiast 1`);
      continue;
    }

    const { oferta, powod } = zRekordu(rekordy[0], f, String(p.klucz));
    if (!oferta) {
      bledow++;
      console.log(`[BLAD] ${p.nazwa}\n     rekord odrzucony: ${powod}`);
      continue;
    }

    const przed = bledow;
    for (const [pole, wartosc] of Object.entries(p.oczekiwane)) {
      sprawdz(p.nazwa, (oferta as Record<string, unknown>)[pole], wartosc, pole);
    }
    console.log(`${bledow === przed ? '[OK]  ' : '[BLAD]'} ${p.nazwa}`);
  }

  console.log();
  for (const p of ODRZUCENIA) {
    const f = REJESTR[p.klucz];
    const rekordy = await rekordyZTekstu(p.xml, f.rekord ?? 'o');
    const { oferta, powod } = zRekordu(rekordy[0], f, String(p.klucz));
    const ok = oferta === null && powod === p.powod;
    if (!ok) bledow++;
    console.log(`${ok ? '[OK]  ' : '[BLAD]'} ${p.nazwa}` + (ok ? '' : `  (dostalem: ${powod ?? 'oferte'})`));
  }

  console.log('\n' + '='.repeat(62));
  console.log(bledow === 0 ? 'WSZYSTKIE PRZESZLY' : `BLEDOW: ${bledow}`);
  process.exit(bledow === 0 ? 0 : 1);
}

main();
