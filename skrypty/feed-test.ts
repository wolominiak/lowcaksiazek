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
    klucz: 'swiatksiazki-bb-ksiazka',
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
    /*
     * Oznaczenie bestsellera. Po imporcie TaniejKsiazki wyszlo zero
     * oznaczen w calym katalogu, wiec trzeba bylo rozdzielic dwie
     * mozliwosci: albo parser tego nie czyta, albo feed tego nie podaje.
     * Ten test odpowiada za pierwsza.
     */
    nazwa: 'TaniaKsiazka: atrybut Bestseller czytany z kontenera <attrs>',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/10" price="29.99">
            <name>Chłopki</name>
            <attrs>
              <a name="EAN">9788324160846</a>
              <a name="Autor">Joanna Kuciel-Frydryszak</a>
              <a name="Bestseller">1</a>
            </attrs>
          </o></offers>`,
    oczekiwane: { bestseller: true, autor: 'Joanna Kuciel-Frydryszak' },
  },
  {
    nazwa: 'TaniaKsiazka: Rok_wydania i Wydawnictwo z kontenera <attrs>',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/12" price="17.51">
            <name>Zatraceni w bluszczu</name>
            <attrs>
              <a name="EAN">9788324150465</a>
              <a name="Autor">J. Lerman</a>
              <a name="Wydawnictwo">Amber</a>
              <a name="Rok_wydania">2014</a>
            </attrs>
          </o></offers>`,
    oczekiwane: { rok: 2014, wydawnictwo: 'Amber' },
  },
  {
    /*
     * Feedy wstawiaja w to pole rozne rzeczy. Rok 0 na stronie
     * ksiazki wyglada gorzej niz brak roku.
     */
    nazwa: 'Rok poza zakresem jest odrzucany, nie zapisywany',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/13" price="17.51">
            <name>Zle dane</name>
            <attrs>
              <a name="EAN">9788324150472</a>
              <a name="Autor">A B</a>
              <a name="Rok_wydania">0</a>
            </attrs>
          </o></offers>`,
    oczekiwane: { rok: null },
  },
  {
    nazwa: 'Feed bez roku zostaje bez roku',
    klucz: 'publio',
    xml: `<products><product>
            <title>Bez roku</title>
            <authors>A B</authors>
            <isbn>9788324150489</isbn>
            <price>19.99</price>
            <url>https://publio.pl/x</url>
          </product></products>`,
    oczekiwane: { rok: null },
  },
  {
    /*
     * A tu NIE WOLNO odrzucic: "sport" i "gry" sa normalnymi tematami
     * ksiazek, choc stoja na liscie dzialow nieksiazkowych. Dlatego
     * lista dla glebszych czlonow jest osobna i wasza.
     */
    nazwa: 'Ksiazka o sporcie NIE jest odrzucana',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/90" price="39.99">
            <cat><![CDATA[Książki / Sport / Piłka nożna]]></cat>
            <name>Historia futbolu</name>
            <attrs><a name="EAN">9788324199990</a><a name="Autor">A B</a></attrs>
          </o></offers>`,
    oczekiwane: { gatunek: 'Sport' },
  },
  {
    nazwa: 'Gatunek: pierwszy czlon po ogolnym "Ksiazki" (ukosnik)',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/20" price="19.99">
            <cat><![CDATA[Książki / Literatura obyczajowa / Erotyczna]]></cat>
            <name>Powiesc</name>
            <attrs><a name="EAN">9788324160860</a><a name="Autor">A B</a></attrs>
          </o></offers>`,
    oczekiwane: { gatunek: 'Literatura obyczajowa' },
  },
  {
    nazwa: 'Gatunek: ten sam mechanizm przy strzalce Empiku',
    klucz: 'empik',
    xml: `<offers><o url="https://empik.com/p/21" price="29.99 PLN">
            <cat><![CDATA[Książki > Sztuka > Malarstwo]]></cat>
            <name>Kossakowie</name>
            <attrs><a name="EAN">9788304028166</a></attrs>
          </o></offers>`,
    oczekiwane: { gatunek: 'Sztuka' },
  },
  {
    /*
     * "Ksiazki obcojezyczne" NIE jest czlonem ogolnym - to juz
     * gatunek. Odrzucamy tylko czlony dokladnie ogolne.
     */
    nazwa: 'Gatunek: "Ksiazki obcojezyczne" zostaje, bo to nie dzial',
    klucz: 'swiatksiazki-bb-ksiazka',
    xml: `<offers><o url="https://swiatksiazki.pl/p/22" price="57.500000">
            <cat>Książki obcojęzyczne / ukraińskie</cat>
            <name>Szepty zmarlych</name>
            <attrs><a name="ISBN">9786171504981</a></attrs>
          </o></offers>`,
    oczekiwane: { gatunek: 'Książki obcojęzyczne' },
  },
  {
    nazwa: 'Gatunek: mala litera na poczatku jest podnoszona',
    klucz: 'swiatksiazki-bb-ksiazka',
    xml: `<offers><o url="https://swiatksiazki.pl/p/23" price="29.29">
            <cat>Książki / poradniki</cat>
            <name>Poradnik</name>
            <attrs><a name="ISBN">9786171504998</a></attrs>
          </o></offers>`,
    oczekiwane: { gatunek: 'Poradniki' },
  },
  {
    nazwa: 'Gatunek: brak kategorii to brak gatunku, nie zgadywanie',
    klucz: 'publio',
    xml: `<products><product>
            <title>Bez kategorii</title>
            <authors>A B</authors>
            <isbn>9788324160877</isbn>
            <price>19.99</price>
            <url>https://publio.pl/x</url>
          </product></products>`,
    oczekiwane: { gatunek: '' },
  },
  {
    nazwa: 'TaniaKsiazka: brak atrybutu Bestseller to nie bestseller',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/11" price="29.99">
            <name>Zwykla ksiazka</name>
            <attrs><a name="EAN">9788324160853</a><a name="Autor">A B</a></attrs>
          </o></offers>`,
    oczekiwane: { bestseller: false },
  },
  {
    nazwa: 'EAN zamiast ISBN - feedy ze statiki.pl gubily tak 30-46% rekordow',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="https://taniaksiazka.pl/p/9" price="22.00">
            <name>Rekord tylko z EAN-em</name>
            <attrs><a name="EAN">9788324150465</a><a name="Autor">A B</a></attrs>
          </o></offers>`,
    oczekiwane: { isbn: '9788324150465', autor: 'A B' },
  },
  {
    nazwa: 'Woblink: gdy brak <authors>, autor jest w <a name="Autor">',
    klucz: 'woblink-ksiazka',
    xml: `<offers><o url="u" price="60.40">
            <name>Kucharze dyktatorów</name>
            <attr><a name="ISBN">9788396823977</a></attr>
            <a name="Autor">Witold Szabłowski</a>
          </o></offers>`,
    oczekiwane: { autor: 'Witold Szabłowski', isbn: '9788396823977' },
  },
  {
    nazwa: 'Encje podwojnie zakodowane: &amp;amp; i &amp;#8211;',
    klucz: 'ebookpoint-ksiazka',
    xml: `<offers><o url="u" price="44.94">
            <name>Norwegia. trek&amp;amp;travel &amp;amp;#8211; przewodnik</name>
            <attrs><a name="ISBN">9788328932463</a><a name="Autor">S&amp;amp;#322;awomir Adamczak</a></attrs>
          </o></offers>`,
    oczekiwane: {
      tytul: 'Norwegia. trek&travel - przewodnik',
      autor: 'Sławomir Adamczak',
    },
  },
  {
    nazwa: 'Dopisek (e-book) na koncu tytulu jest usuwany',
    klucz: 'swiatksiazki-bb-ebook',
    xml: `<offers><o url="u" price="18.00">
            <name>Berek (e-book)</name>
            <attrs><a name="ISBN">9788360000748</a></attrs>
          </o></offers>`,
    oczekiwane: { tytul: 'Berek' },
  },
  {
    nazwa: 'Nawias w srodku tytulu zostaje - to numer tomu albo seria',
    klucz: 'swiatksiazki-bb-ebook',
    xml: `<offers><o url="u" price="18.00">
            <name>Opowiastki familijne (1) i dalszy ciag</name>
            <attrs><a name="ISBN">9788375695502</a></attrs>
          </o></offers>`,
    oczekiwane: { tytul: 'Opowiastki familijne (1) i dalszy ciag' },
  },
  {
    nazwa: 'Audioteka: pusty atrybut ISBN, ale tytul i autor sa - laczymy po nich',
    klucz: 'audioteka',
    xml: `<offers><o id="dzienniki-gwiazdowe" url="https://audioteka.com/pl/a/x" price="22.90" ISBN="">
            <name>Dzienniki gwiazdowe</name>
            <attrs><a name="Autor">Stanisław Lem</a><a name="Lektor">Ktoś</a></attrs>
          </o></offers>`,
    oczekiwane: {
      isbn: '',
      sposob: 'tytul_autor',
      zewnId: 'dzienniki-gwiazdowe',
      tytul: 'Dzienniki gwiazdowe',
      autor: 'Stanisław Lem',
      format: 'audiobook',
    },
  },
  {
    nazwa: 'Empik: dzial Ebooki to ebook, choc nazwa zbiorcza ma "Audiobooki"',
    klucz: 'empik',
    xml: `<offers><o url="https://www.empik.com/cos-x,p1,ebooki-i-mp3-p?mpShopId=0" price="19.99 PLN">
            <cat><![CDATA[Audiobooki i Ebooki > Ebooki > Fantastyka, horror]]></cat>
            <name>Coś</name>
            <attrs><a name="EAN">9788380626980</a></attrs>
          </o></offers>`,
    oczekiwane: { format: 'ebook' },
  },
  {
    nazwa: 'Empik: dzial Audiobooki to audiobook',
    klucz: 'empik',
    xml: `<offers><o url="https://www.empik.com/cos-x,p2,ebooki-i-mp3-p?mpShopId=0" price="19.99 PLN">
            <cat><![CDATA[Audiobooki i Ebooki > Audiobooki > Fantastyka, horror]]></cat>
            <name>Coś</name>
            <attrs><a name="EAN">9788380626980</a></attrs>
          </o></offers>`,
    oczekiwane: { format: 'audiobook' },
  },
  {
    nazwa: 'Empik: sam link z "ebook-epub" wystarcza',
    klucz: 'empik',
    xml: `<offers><o url="https://www.empik.com/cos-ebook-epub-x,p3,ebooki-i-mp3-p?mpShopId=0" price="19.99 PLN">
            <cat><![CDATA[Audiobooki i Ebooki]]></cat>
            <name>Coś</name>
            <attrs><a name="EAN">9788380626980</a></attrs>
          </o></offers>`,
    oczekiwane: { format: 'ebook' },
  },
  {
    nazwa: 'Empik: papier zostaje papierem',
    klucz: 'empik',
    xml: `<offers><o url="https://www.empik.com/cos-x,p4,ksiazka-p?mpShopId=0" price="19.99 PLN">
            <cat><![CDATA[Książki > Fantastyka, horror]]></cat>
            <name>Coś</name>
            <attrs><a name="EAN">9788380626980</a></attrs>
          </o></offers>`,
    oczekiwane: { format: 'papier' },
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
  {
    /*
     * ISBN-10 MUSI przejsc przez brame numeru. Pierwsza wersja reguly
     * sprawdzala prefiks ("97[89]|83|84") i wywalilaby kazdy ISBN-10
     * zaczynajacy sie inaczej - angielski od "0", francuski od "2".
     * Dlatego decyduje dlugosc razem z prefiksem, a nie sam prefiks.
     */
    nazwa: 'dadada: ISBN-10 przechodzi brame numeru',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/8" price="24.90">
            <name>Lalka</name>
            <cat>Beletrystyka</cat>
            <attrs><a name="ISBN">8324160841</a><a name="Autor">Bolesław Prus</a></attrs>
          </o></offers>`,
    oczekiwane: { isbn: '8324160841', tytul: 'Lalka' },
  },
  {
    /*
     * Audiobook na plycie ma EAN i to jest poprawne - plyta to
     * wydawnictwo fonograficzne. Brama numeru musi go przepuscic,
     * inaczej z katalogu wypada "Latarnik" Sienkiewicza i 44 inne
     * prawdziwe nagrania.
     */
    nazwa: 'dadada: audiobook z EAN-em przechodzi (plyta nie ma ISBN-u)',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/13" price="29.90">
            <name>Latarnik audiobook</name>
            <cat>Audiobooki</cat>
            <attrs><a name="EAN">5907465148160</a><a name="Autor">Henryk Sienkiewicz</a></attrs>
          </o></offers>`,
    oczekiwane: { format: 'audiobook' },
  },
  {
    /*
     * Feedy gubia i dubluja cyfry w ISBN-ie. Prefiks 978 jest
     * wiarygodny sam, bo GS1 trzyma go wylacznie dla ksiazek -
     * dlatego dlugosc go nie dotyczy.
     */
    nazwa: 'dadada: ISBN z literowka (12 cyfr od 978) przechodzi',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/14" price="34.90">
            <name>Turlututu, gdzie jesteś? TW</name>
            <cat>Dla dzieci i młodzieży</cat>
            <attrs><a name="ISBN">978836965199</a><a name="Autor">Hervé Tullet</a></attrs>
          </o></offers>`,
    oczekiwane: { isbn: '978836965199' },
  },
  {
    nazwa: 'dadada: ISBN-10 angielski (od zera) tez przechodzi',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/9" price="59.00">
            <name>A Practical Grammar of English</name>
            <cat>Nauka języków obcych</cat>
            <attrs><a name="ISBN">0071662448</a><a name="Autor">John Smith</a></attrs>
          </o></offers>`,
    oczekiwane: { isbn: '0071662448' },
  },
  {
    /*
     * Brama numeru jest WLACZANA per feed. Sklepy z porzadnymi
     * kategoriami nie moga jej dostac rykoszetem, bo maja w katalogu
     * ksiazki bez ISBN-u - rozpoznawane po tytule i autorze.
     */
    nazwa: 'taniaksiazka: brak bramy numeru, EAN przechodzi',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="u" price="30"><name>Coś bez ISBN-u</name>
            <cat><![CDATA[Książki / Literatura piękna]]></cat>
            <attrs><a name="ISBN">5905214979027</a><a name="Autor">Jan Kowalski</a></attrs>
          </o></offers>`,
    oczekiwane: { tytul: 'Coś bez ISBN-u' },
  },
];

type Odrzucenie = { nazwa: string; klucz: keyof typeof REJESTR; xml: string; powod: string };

const ODRZUCENIA: Odrzucenie[] = [
  {
    /*
     * Zabawka pod dzialem ksiazkowym. Przed poprawka toKsiazka
     * konczyla sprawdzanie na pierwszym czlonie "Ksiazki" i wpuszczala
     * do katalogu "Pchacz kucyk", "Metalowa petla motoryczna"
     * i "Tablet LCD do rysowania" - staly potem w zakladce Nowosci.
     */
    nazwa: 'Zabawka w dziale ksiazkowym - odrzucona mimo "Ksiazki" na poczatku',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/pchacz-kucyk,p1176424" price="22.93">
            <cat><![CDATA[Książki / Dla dzieci / Zabawki drewniane]]></cat>
            <name>Pchacz kucyk</name>
            <attrs><a name="EAN">5901234567890</a><a name="Autor">brak</a></attrs>
          </o></offers>`,
    powod: 'nie_ksiazka',
  },
  {
    /*
     * DLACZEGO TO JEST NAJWAZNIEJSZY TEST W TYM PLIKU.
     *
     * dadada ma kategorie PLASKIE - jednoczlonowe "Beletrystyka",
     * "Zabawki", "Dla dzieci i mlodziezy" - wiec zadna poprawka
     * w toKsiazka tego nie zlapie. Kolorowanka welwetowa, pociag
     * drewniany i recznik kuchenny mialy dzial KSIAZKOWY i staly
     * w zakladce Nowosci. 2 058 takich pozycji.
     *
     * Odroznia je numer: EAN zamiast ISBN-u.
     */
    nazwa: 'dadada: towar w dziale ksiazkowym - odrzucony po numerze (EAN)',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/10" price="18.99">
            <name>Kolorowanka Welwetowa 47x35 Kocur</name>
            <cat>Dla dzieci i młodzieży</cat>
            <attrs><a name="EAN">5901234567890</a><a name="Autor">brak</a></attrs>
          </o></offers>`,
    powod: 'nie_ksiazka',
  },
  {
    nazwa: 'dadada: trzynascie cyfr nie od 978/979 to EAN, nie ISBN',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/11" price="12.50">
            <name>Kredki ołówkowe 24 szt. CRAYOLA</name>
            <cat>Lektury i pomoce szkolne</cat>
            <attrs><a name="EAN">0071662446109</a><a name="Autor">brak</a></attrs>
          </o></offers>`,
    powod: 'nie_ksiazka',
  },
  {
    nazwa: 'dadada: bez zadnego numeru - odrzucone (Gry planszowe, Puzzle)',
    klucz: 'dadada',
    xml: `<offers><o url="https://dadada.pl/p/12" price="49.99">
            <name>Puzzle 1000 Uroczy zakątek TREFL</name>
            <cat>Dla dzieci i młodzieży</cat>
            <attrs><a name="Autor">TREFL</a></attrs>
          </o></offers>`,
    powod: 'nie_ksiazka',
  },
  {
    nazwa: 'Bez numeru, bez tytulu i bez autora - odrzucone',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="u" price="10"><attrs></attrs></o></offers>`,
    powod: 'bez_identyfikacji',
  },
  {
    nazwa: 'Bez numeru i bez autora, sam tytul - odrzucone (blad Ciern/Zarski)',
    klucz: 'taniaksiazka',
    xml: `<offers><o url="u" price="10"><name>Cierń</name>
            <attrs></attrs></o></offers>`,
    powod: 'bez_identyfikacji',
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
    powod: 'bez_identyfikacji',
  },
];

/**
 * Test kodowania. Ebookpoint podaje ISO-8859-2 i bez rozpoznania
 * deklaracji kazdy polski znak zamienial sie w znak zastepczy.
 */
async function testKodowania(): Promise<void> {
  const { czytajRekordy } = await import('../lib/feed-czytnik');

  const xml =
    `<?xml version="1.0" encoding="ISO-8859-2"?>` +
    `<offers><o url="u" price="3.49"><name>Pięć pestek pomarańczy</name>` +
    `<attrs><a name="ISBN">9788328879690</a><a name="Autor">Jerzy Warszyński</a></attrs>` +
    `</o></offers>`;

  // Kodujemy tresc faktycznie w ISO-8859-2, tak jak robi to Ebookpoint.
  const bajty = Buffer.from(
    xml.replace(/[ąćęłńóśźżĄĆĘŁŃÓŚŹŻ]/g, (z) => {
      const mapa: Record<string, number> = {
        ą: 0xb1, ć: 0xe6, ę: 0xea, ł: 0xb3, ń: 0xf1,
        ó: 0xf3, ś: 0xb6, ź: 0xbc, ż: 0xbf,
        Ą: 0xa1, Ć: 0xc6, Ę: 0xca, Ł: 0xa3, Ń: 0xd1,
        Ó: 0xd3, Ś: 0xa6, Ź: 0xac, Ż: 0xaf,
      };
      return String.fromCharCode(mapa[z]);
    }),
    'latin1'
  );

  async function* jeden() {
    yield new Uint8Array(bajty);
  }

  const rekordy: unknown[] = [];
  for await (const r of czytajRekordy(jeden(), 'o')) rekordy.push(r);

  const { zRekordu } = await import('../lib/feedy');
  const { oferta } = zRekordu(rekordy[0] as never, REJESTR['ebookpoint-ebook'], 'ebookpoint-ebook');

  const ok = oferta?.tytul === 'Pięć pestek pomarańczy'
    && oferta?.autor === 'Jerzy Warszyński';
  if (!ok) {
    bledow++;
    console.log(`[BLAD] Kodowanie ISO-8859-2`);
    console.log(`     tytul: ${JSON.stringify(oferta?.tytul)}`);
    console.log(`     autor: ${JSON.stringify(oferta?.autor)}`);
  } else {
    console.log('[OK]   Kodowanie ISO-8859-2 odczytane poprawnie');
  }
}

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

  console.log();
  await testKodowania();

  console.log('\n' + '='.repeat(62));
  console.log(bledow === 0 ? 'WSZYSTKIE PRZESZLY' : `BLEDOW: ${bledow}`);
  process.exit(bledow === 0 ? 0 : 1);
}

main();
