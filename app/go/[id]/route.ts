import { baza } from '@/lib/supabase';
import { linkPartnerski, celDozwolony, linkZAdresu } from '@/lib/buybox';

/**
 * PRZEJSCIE DO SKLEPU: /go/{id oferty}
 *
 * Zaden link na stronie nie prowadzi wprost do ksiegarni. Powody,
 * po kolei, bo kazdy z nich kosztowal kiedys pieniadze albo zaufanie:
 *
 * 1. PROWIZJA. Adresy z feedow prowadza wprost do sklepu i nie placa
 *    ani grosza. Prowizje naliczaja wylacznie linki z BUY.BOX, a te
 *    powstaja dopiero w chwili zapytania. Dlatego budujemy je przy
 *    kliknieciu, a nie przy imporcie.
 *
 * 2. BEZPIECZENSTWO. Przekierowujemy WYLACZNIE na buybox.click.
 *    Bez tego sprawdzenia adres stalby sie otwartym przekierowaniem,
 *    ktorego kazdy moglby uzyc do podszywania sie pod te domene.
 *
 * 3. ROBOTY NIE IDA DO PARTNERA. Linki maja nofollow, ale czesc robotow
 *    to ignoruje, a kazde ich przejscie liczy sie u partnera jako
 *    klikniecie. Przy 131 kliknieciach dziennie i zerowej sprzedazy
 *    wyglada to jak proba naduzycia, a nie jak ruch.
 */

export const dynamic = 'force-dynamic';

const ROBOTY =
  /bot|crawl|spider|slurp|facebookexternalhit|embedly|quora|pinterest|vkshare|whatsapp|telegram|preview|scrapy|curl|wget|python-requests|headless/i;

export async function GET(
  zadanie: Request,
  kontekst: { params: Promise<{ id: string }> }
) {
  const { id } = await kontekst.params;
  const nrOferty = Number(id);

  if (!Number.isInteger(nrOferty) || nrOferty <= 0) {
    return Response.redirect(new URL('/', zadanie.url), 302);
  }

  const przegladarka = zadanie.headers.get('user-agent') ?? '';
  if (ROBOTY.test(przegladarka)) {
    // Robot dostaje tresc, nie przekierowanie. Czlowiek tego nie zobaczy.
    return new Response(
      'Odnosnik prowadzi do oferty ksiegarni. Przejscie dziala tylko dla osob.',
      {
        status: 200,
        headers: {
          'Content-Type': 'text/plain; charset=utf-8',
          'X-Robots-Tag': 'noindex, nofollow',
          'Cache-Control': 'no-store',
        },
      }
    );
  }

  const { data, error } = await baza
    .from('oferty')
    .select('id, url, format, zrodlo, ksiazki(tytul, autor_tekst, bb_oid), sklepy(nazwa, bb_shop_id)')
    .eq('id', nrOferty)
    .maybeSingle();

  if (error || !data) {
    return Response.redirect(new URL('/', zadanie.url), 302);
  }

  const o = data as unknown as {
    url: string;
    format: string;
    zrodlo: string | null;
    ksiazki: { tytul: string; autor_tekst: string | null; bb_oid: string | null } | null;
    sklepy: { nazwa: string; bb_shop_id: number | null } | null;
  };

  /*
   * DROGA PEWNA: adres produktu z feedu owiniety w przekierowanie
   * BUY.BOX. Zaden tekst nie jest tu dopasowywany, wiec link nie ma
   * jak trafic w cudza ksiazke.
   *
   * Dopasowanie po tytule, uzywane dotad, dalo realny blad: oferta
   * Gandalfa przy "To co sie w duszy chowa" prowadzila do innego
   * tytulu, mimo ze cena z feedu byla poprawna. Przy "Dzienniku
   * z wiezienia" Palikota API zwrocilo komplet ofert "Przemiany"
   * Kafki - nawet na zapytanie po numerze ISBN.
   */
  /*
   * Oferta z API ma w polu url GOTOWY link partnerski - idzie wprost.
   * Oferta z feedu ma adres produktu w sklepie i to ten adres owijamy.
   * Pomylenie tych dwóch przypadkow dalo link w linku i blad 422.
   */
  const zApi = o.zrodlo === 'buybox' ? o.url : null;

  const zAdresu =
    !zApi && o.sklepy?.bb_shop_id && o.url
      ? linkZAdresu(o.url, o.sklepy.bb_shop_id)
      : null;

  // Dopasowanie po tytule tylko wtedy, gdy drogi pewnej nie ma -
  // czyli gdy nie znamy jeszcze numeru sklepu albo brakuje adresu.
  const link = zApi ?? zAdresu ?? await linkPartnerski(
    o.ksiazki?.tytul ?? '',
    o.ksiazki?.autor_tekst ?? '',
    o.sklepy?.nazwa ?? '',
    o.format,
    o.ksiazki?.bb_oid ?? undefined
  );

  /*
   * Gdy BUY.BOX nie zna tego tytulu albo nie ma go u tego sklepu,
   * kierujemy na zwykly adres z feedu. Uzytkownik trafia tam, gdzie
   * chcial - bez prowizji, ale to lepsze niz komunikat o bledzie.
   */
  const cel = link && celDozwolony(link) ? link : o.url;

  if (!cel) {
    return Response.redirect(new URL('/', zadanie.url), 302);
  }

  /*
   * LICZNIK PRZEJSC.
   *
   * To jedyna miara popularnosci, ktora ten serwis ma na wlasnosc.
   * Liczba ofert nia NIE jest: najwiecej wydan maja lektury w domenie
   * publicznej, bo wydac je moze kazdy - ranking po liczbie ofert
   * zawsze wypchnie Kordiana nad ksiazke, ktora ludzie kupuja.
   *
   * Zapisujemy sam licznik na ksiazke i dzien. Bez adresu IP, bez
   * identyfikatora sesji, bez naglowkow - nie ma tu danych osobowych,
   * wiec nie ma czego wyciec ani czego usuwac na zadanie.
   *
   * Roboty odsialismy wyzej, wiec do licznika trafiaja ludzie.
   *
   * Blad zapisu NIE moze zatrzymac przekierowania: statystyka jest
   * wazna, ale prowizja i trafienie uzytkownika do sklepu wazniejsze.
   */
  try {
    await baza.rpc('zapisz_klikniecie', { p_oferta: nrOferty });
  } catch (blad) {
    console.error('Licznik przejsc, oferta', nrOferty, '-', blad);
  }

  return new Response(null, {
    // 302, nie 301: cel moze sie zmienic, a 301 zostaje w pamieci przegladarki.
    status: 302,
    headers: {
      Location: cel,
      'Cache-Control': 'no-store',
      /*
       * "origin" zamiast "no-referrer": partner i sklep zobacza samo
       * lowcaksiazek.pl, bez pelnego adresu z tytulem ksiazki. Ruch
       * calkiem bez referera bywa traktowany przez sieci afiliacyjne
       * jako podejrzany, a tytul i tak zostaje prywatny.
       */
      'Referrer-Policy': 'origin',
      'X-Robots-Tag': 'noindex, nofollow',
    },
  });
}
