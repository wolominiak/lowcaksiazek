/**
 * KLIENT BUY.BOX
 *
 * Identyfikator wydawcy: 21555
 * Adres: https://buybox.click/{ID}/buybox.json?name=...&info=...
 *
 * NAJWAZNIEJSZA RZECZ: kluczem kazdego wpisu w odpowiedzi JEST LINK
 * PARTNERSKI. To jedyne zrodlo linkow, na ktorych serwis zarabia.
 * Adresy z feedow prowadza wprost do sklepu i nie generuja prowizji,
 * wiec nie moga trafic do przegladarki uzytkownika.
 *
 * Drugie: pole "name" w odpowiedzi to ECHO naszego zapytania, nie tytul
 * znalezionej ksiazki. Walidacja po tytule zawsze wypada pozytywnie
 * i jest bezuzyteczna - patrz dokumentacja/buybox.md.
 */

/*
 * UWAGA NA ?? ZAMIAST ||
 *
 * Operator ?? cofa sie do wartosci domyslnej tylko przy null
 * i undefined. PUSTY NAPIS nie jest ani jednym, ani drugim - wiec
 * przechodzi dalej. A pusty napis jest dokladnie tym, co ustawia
 * GitHub Actions, gdy sekret o danej nazwie nie istnieje.
 *
 * Skutek byl taki, ze adres zapytania wychodzil
 * "buybox.click//buybox.json" i API milczalo, a skrypt sugerowal
 * zly tytul albo odrzucone zapytanie. Z || tego sie nie da zrobic.
 */
export const BUYBOX_ID = process.env.BUYBOX_ID || '21555';

export type OfertaBB = {
  sklep: string;
  /** Identyfikator sklepu w BUY.BOX - potrzebny do zbudowania linku z adresu. */
  shopId: number | null;
  cena: number;
  /** Link partnerski - to on zarabia. */
  url: string;
  id: string;
  format: string;
  logo: string;
  /**
   * Niepusty przedrostek ceny ("od") oznacza oferte abonamentowa.
   * To sygnal od samego partnera, pewniejszy niz nasza statystyka.
   */
  przedrostek: string;
  abonament: boolean;
};

function liczba(wartosc: unknown): number | null {
  if (typeof wartosc === 'number') return wartosc;
  if (typeof wartosc === 'string') {
    const n = parseFloat(wartosc.replace(/\s/g, '').replace(',', '.'));
    return Number.isFinite(n) ? n : null;
  }
  return null;
}

function formatZOdpowiedzi(row: Record<string, unknown>): string {
  const tekst = `${row.type ?? ''} ${row.format ?? ''} ${row.name ?? ''}`.toLowerCase();
  if (tekst.includes('audiobook') || tekst.includes('mp3')) return 'audiobook';
  if (tekst.includes('ebook') || tekst.includes('epub')) return 'ebook';
  if (tekst.includes('uzywan') || tekst.includes('allegro')) return 'uzywana';
  return 'papier';
}

export type OdpowiedzBB = {
  oferty: OfertaBB[];
  /** Przestrzen partnerska podana przez samo API (pole spaceId). */
  space: string;
  /** Tytul produktu, ktory API faktycznie znalazlo. */
  tytul: string;
  /** Autor produktu. */
  autor: string;
  okladka: string;
  /**
   * Powod NIEPOWODZENIA zapytania - puste, gdy API odpowiedzialo.
   *
   * Pusta lista ofert przy pustym bledzie znaczy "API zna produkt,
   * ale nikt go nie ma". Pusta lista z wypelnionym bledem znaczy
   * "nie wiemy nic" - i wtedy NIE WOLNO oznaczac pozycji jako
   * sprawdzonej, bo zablokowalibysmy ja na dobe za cudzy problem.
   */
  blad?: string;
  /** Kod HTTP, gdy serwer odpowiedzial. 429 to limit zapytan. */
  kod?: number;
};

/**
 * Pelna odpowiedz, razem z koperta.
 *
 * Pola "name" i "info" na poziomie odpowiedzi opisuja ZNALEZIONY
 * PRODUKT - i to jedyny sposob, zeby sprawdzic, co wlasciwie wrocilo.
 * Bez tego sprawdzenia do "Dziennika z wiezienia" Palikota dopisalo
 * sie 41 ofert "Przemiany" Kafki, przy zapytaniu po numerze ISBN.
 */
/**
 * Zapytanie do API.
 *
 * ROZROZNIENIE, KTOREGO TU DOTAD NIE BYLO: "API odpowiedzialo, ze nie
 * ma ofert" to zupelnie co innego niz "API nie odpowiedzialo". Obie
 * sytuacje zwracaly pusty wynik, wiec odmowa z powodu limitu zapytan
 * wygladala identycznie jak brak ofert - a wywolujacy oznaczal
 * pozycje jako sprawdzona i szedl dalej.
 *
 * Przy podkrecaniu tempa to byloby katastrofalne: przemielilibysmy
 * katalog, nie dopisali ani jednej oferty i oznaczyli wszystko jako
 * odpytane, bez jednego bledu w logu.
 */
export async function zapytajBuyboxPelne(
  parametry: Record<string, string>,
  limitMs = 8000
): Promise<OdpowiedzBB> {
  const puste: OdpowiedzBB = { oferty: [], tytul: '', autor: '', okladka: '', space: '' };
  const nieudane = (powod: string, kod = 0): OdpowiedzBB => ({ ...puste, blad: powod, kod });
  const pytanie = new URLSearchParams(parametry);
  const adres = `https://buybox.click/${encodeURIComponent(BUYBOX_ID)}/buybox.json?${pytanie}`;

  let odp: Response;
  try {
    odp = await fetch(adres, {
      signal: AbortSignal.timeout(limitMs),
      headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
      cache: 'no-store',
    });
  } catch (e) {
    return nieudane(e instanceof Error ? e.message : 'brak polaczenia');
  }
  if (!odp.ok) return nieudane(`HTTP ${odp.status}`, odp.status);

  let dane: unknown;
  try {
    dane = await odp.json();
  } catch {
    return nieudane('odpowiedz nie jest JSON-em');
  }

  const k = dane as {
    status?: boolean;
    data?: Record<string, unknown>;
    name?: unknown;
    info?: unknown;
    image?: unknown;
    spaceId?: unknown;
  };
  if (k?.status === false || !k?.data) return puste;

  return {
    oferty: zOdpowiedzi(k.data),
    tytul: String(k.name ?? '').trim(),
    autor: String(k.info ?? '').trim(),
    okladka: String(k.image ?? '').trim(),
    // API samo podaje przestrzen partnerska - lepsze zrodlo niz stala
    // w kodzie, bo gdy sie zmieni, linki nie przestana dzialac po cichu.
    space: String(k.spaceId ?? '').trim(),
  };
}

function zOdpowiedzi(data: Record<string, unknown>): OfertaBB[] {
  const oferty: OfertaBB[] = [];
  for (const [link, surowy] of Object.entries(data)) {
    if (!link.startsWith('http') || typeof surowy !== 'object' || surowy === null) continue;
    const row = surowy as Record<string, unknown>;
    const cena = liczba(row.price);
    const sklep = String(row.name ?? '').trim();
    if (cena === null || cena <= 0 || sklep === '') continue;
    const przedrostek = String(row.pricePrefix ?? '').trim();
    oferty.push({
      sklep,
      shopId: typeof row.shopId === 'number' ? row.shopId : Number(row.shopId) || null,
      cena: Math.round(cena * 100) / 100,
      url: link,
      id: String(row.id ?? ''),
      format: formatZOdpowiedzi(row),
      logo: String(row.logo ?? row.icon ?? ''),
      przedrostek,
      abonament: przedrostek !== '',
    });
  }
  return oferty;
}

export async function zapytajBuybox(
  parametry: Record<string, string>,
  limitMs = 8000
): Promise<OfertaBB[]> {
  const pytanie = new URLSearchParams(parametry);
  const adres = `https://buybox.click/${encodeURIComponent(BUYBOX_ID)}/buybox.json?${pytanie}`;

  let odp: Response;
  try {
    odp = await fetch(adres, {
      signal: AbortSignal.timeout(limitMs),
      headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
      cache: 'no-store',
    });
  } catch {
    return [];
  }

  if (!odp.ok) return [];

  let dane: unknown;
  try {
    dane = await odp.json();
  } catch {
    return [];
  }

  const korzen = dane as { status?: boolean; data?: Record<string, unknown> };
  if (korzen?.status === false || !korzen?.data) return [];

  const oferty: OfertaBB[] = [];

  for (const [link, surowy] of Object.entries(korzen.data)) {
    if (!link.startsWith('http') || typeof surowy !== 'object' || surowy === null) continue;
    const row = surowy as Record<string, unknown>;

    const cena = liczba(row.price);
    const sklep = String(row.name ?? '').trim();
    if (cena === null || cena <= 0 || sklep === '') continue;

    const przedrostek = String(row.pricePrefix ?? '').trim();

    oferty.push({
      sklep,
      shopId: typeof row.shopId === 'number' ? row.shopId : Number(row.shopId) || null,
      cena: Math.round(cena * 100) / 100,
      url: link,
      id: String(row.id ?? ''),
      format: formatZOdpowiedzi(row),
      logo: String(row.logo ?? row.icon ?? ''),
      przedrostek,
      abonament: przedrostek !== '',
    });
  }

  return oferty;
}

/**
 * Klucz porownawczy nazwy sklepu.
 *
 * W feedach mamy "swiatksiazki.pl", "Woblink.com", "audioteka.com",
 * a BUY.BOX zwraca wlasne zapisy tych samych sklepow. Porownujemy po
 * postaci uproszczonej: male litery, bez koncowki domenowej i bez
 * znakow niealfanumerycznych. "Swiat Ksiazki" i "swiatksiazki.pl"
 * sprowadzaja sie do "swiatksiazki".
 */
export function kluczSklepu(nazwa: string): string {
  return (nazwa ?? '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/ł/g, 'l')
    .replace(/\.(pl|com\.pl|com|eu|net)$/u, '')
    .replace(/[^a-z0-9]/g, '');
}

/**
 * Przestrzen partnerska. Widoczna w gotowych linkach jako abpid=10172.
 */
export const BUYBOX_SPACE = process.env.BUYBOX_SPACE || '10172';

/**
 * LINK PARTNERSKI ZBUDOWANY WPROST Z ADRESU PRODUKTU.
 *
 * To jest sposob wlasciwy i jedyny pewny: bierzemy adres, ktory
 * ksiegarnia podala w swoim feedzie, i owijamy go w przekierowanie
 * BUY.BOX. Nie ma tu zadnego dopasowywania po tytule, wiec nie ma
 * jak trafic w cudza ksiazke.
 *
 * Dopasowanie tekstowe kosztowalo nas realny blad: oferta Gandalfa
 * przy "To co sie w duszy chowa" prowadzila do zupelnie innego tytulu,
 * mimo ze cena pochodzila z feedu i byla poprawna.
 */
export function linkZAdresu(adresProduktu: string, shopId: number | string): string | null {
  if (!adresProduktu || !/^https?:\/\//i.test(adresProduktu)) return null;

  /*
   * NIGDY nie owijamy linku, ktory juz jest linkiem partnerskim.
   *
   * Oferty z API maja w polu url gotowe przekierowanie
   * go.buybox.click/bbclick_..., a oferty z feedu prawdziwy adres
   * produktu w sklepie. Potraktowanie obu tak samo dalo adres
   * linkclick_10172_32?&url=https://go.buybox.click/bbclick_... -
   * czyli link w linku, na ktory BUY.BOX odpowiada bledem 422.
   */
  try {
    if (/(^|\.)buybox\.click$/i.test(new URL(adresProduktu).hostname)) return null;
  } catch {
    return null;
  }
  const sklep = String(shopId).replace(/[^0-9]/g, '');
  if (!sklep) return null;

  // Feedy dopisuja wlasne oznaczenia zrodla - usuwamy je, zeby nie
  // nadpisaly oznaczenia partnerskiego.
  const czysty = adresProduktu.replace(/[?&]from=google/gi, '');

  return (
    'https://go.buybox.click/linkclick_' +
    encodeURIComponent(BUYBOX_SPACE) +
    '_' + encodeURIComponent(sklep) +
    '?&url=' + encodeURIComponent(czysty)
  );
}

/**
 * Link partnerski dla konkretnej oferty.
 *
 * Ceny mamy z feedow, ale linki musza isc przez BUY.BOX - inaczej nie ma
 * prowizji. Pytamy wiec o tytul i autora dopiero w chwili klikniecia
 * i wybieramy z odpowiedzi oferte tego samego sklepu i formatu.
 */
export async function linkPartnerski(
  tytul: string,
  autor: string,
  sklep: string,
  format: string,
  oid?: string
): Promise<string | null> {
  if (!tytul.trim() && !oid) return null;

  // Numer produktu, gdy go znamy - wtedy partner zwraca wszystkie oferty
  // tego samego produktu, bez dopasowywania po tekscie.
  let oferty: OfertaBB[] = [];
  if (oid) {
    oferty = await zapytajBuybox({ oid });
  }
  if (oferty.length === 0 && tytul.trim()) {
    const parametry: Record<string, string> = { name: tytul.trim() };
    if (autor.trim()) parametry.info = autor.trim();
    oferty = await zapytajBuybox(parametry);
  }
  if (oferty.length === 0) return null;

  const szukany = kluczSklepu(sklep);

  // Najpierw ten sam sklep ORAZ ten sam format - najwierniejsze trafienie.
  const dokladne = oferty.find((o) => kluczSklepu(o.sklep) === szukany && o.format === format);
  if (dokladne) return dokladne.url;

  // Potem sam sklep, bez wzgledu na format: lepiej trafic do wlasciwej
  // ksiegarni w innym wydaniu niz nie trafic wcale.
  const sklepowe = oferty.find((o) => kluczSklepu(o.sklep) === szukany);
  return sklepowe ? sklepowe.url : null;
}

/**
 * Czy adres wolno podac jako cel przekierowania.
 *
 * WYLACZNIE buybox.click. Bez tego sprawdzenia nasz adres stalby sie
 * otwartym przekierowaniem, ktorego kazdy moglby uzyc do podszywania
 * sie pod ta domene w phishingu.
 */
export function celDozwolony(adres: string): boolean {
  try {
    const u = new URL(adres);
    return u.protocol === 'https:' && /(^|\.)buybox\.click$/i.test(u.hostname);
  } catch {
    return false;
  }
}
