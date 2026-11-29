/*
 * ROZPOZNANIE STRUKTURY NIEZNANEGO FEEDU
 *
 *   npm run feed:struktura -- --adres="https://..."
 *
 * Po co osobne narzedzie: rejestr feedow wymaga mapowania pol, a zeby
 * je napisac, trzeba najpierw zobaczyc, jak feed wyglada. Dotad kazdy
 * nowy feed wymagal zgadywania albo recznego ogladania pliku o 150 MB.
 *
 * Pobiera TYLKO poczatek pliku (domyslnie 2 MB) i przerywa polaczenie.
 * Rozpoznaje XML, JSON i CSV, podaje nazwe rekordu, liste pol
 * z przykladami oraz ile procent rekordow dane pole wypelnia -
 * to ostatnie decyduje, czy pole nadaje sie na identyfikator.
 */

const arg = new Map<string, string>();
for (const a of process.argv.slice(2)) {
  const [k, v] = a.replace(/^--/, '').split('=');
  arg.set(k, v ?? 'tak');
}

const adres = arg.get('adres') ?? '';
const ileBajtow = Number(arg.get('bajty') ?? 2_000_000);
const ileRekordow = Number(arg.get('rekordy') ?? 3);

if (!adres) {
  console.error('Podaj --adres="https://..."');
  process.exit(2);
}

/** Kodowanie z deklaracji XML - nie wszystkie feedy sa w UTF-8. */
function rozpoznajKodowanie(bajty: Uint8Array): string {
  const poczatek = new TextDecoder('latin1').decode(bajty.slice(0, 300));
  const m = poczatek.match(/encoding\s*=\s*["']([\w-]+)["']/i);
  if (!m) return 'utf-8';
  try {
    new TextDecoder(m[1].toLowerCase());
    return m[1].toLowerCase();
  } catch {
    return 'utf-8';
  }
}

function skroc(s: string, ile = 72): string {
  const t = s.replace(/\s+/g, ' ').trim();
  return t.length > ile ? t.slice(0, ile - 1) + '…' : t;
}

async function poczatekPliku(): Promise<{ tekst: string; bajtow: number; typ: string }> {
  const sterownik = new AbortController();
  const odp = await fetch(adres, {
    signal: sterownik.signal,
    headers: { 'User-Agent': 'LowcaKsiazek/2.0 (+https://lowcaksiazek.pl)' },
  });

  if (!odp.ok) {
    throw new Error(`serwer odpowiedzial ${odp.status} ${odp.statusText}`);
  }
  console.log('Typ zawartosci:', odp.headers.get('content-type') ?? '(nie podano)');
  const dlugosc = odp.headers.get('content-length');
  if (dlugosc) {
    console.log('Rozmiar pliku  :', (Number(dlugosc) / 1_048_576).toFixed(1), 'MB');
  }
  if (!odp.body) throw new Error('pusta odpowiedz');

  const kawalki: Uint8Array[] = [];
  let razem = 0;
  for await (const kawalek of odp.body as unknown as AsyncIterable<Uint8Array>) {
    kawalki.push(kawalek);
    razem += kawalek.length;
    if (razem >= ileBajtow) break;
  }
  // Nie pobieramy reszty - interesuje nas sam ksztalt.
  sterownik.abort();

  const bajty = new Uint8Array(razem);
  let poz = 0;
  for (const k of kawalki) {
    bajty.set(k, poz);
    poz += k.length;
  }

  const kodowanie = rozpoznajKodowanie(bajty);
  const tekst = new TextDecoder(kodowanie).decode(bajty);
  console.log('Kodowanie      :', kodowanie);

  const pierwszy = tekst.trimStart()[0] ?? '';
  const typ = pierwszy === '<' ? 'xml' : pierwszy === '{' || pierwszy === '[' ? 'json' : 'csv';
  return { tekst, bajtow: razem, typ };
}

/**
 * Rekord to BEZPOSREDNIE DZIECKO elementu glownego.
 *
 * Pierwsza wersja brala znacznik wystepujacy najczesciej i mylila sie
 * w obu sprawdzonych feedach: w Swiecie Ksiazki wskazala "a" (czyli
 * pole <a name="ISBN">), a w feedzie Empika "imgs". Oba sa czeste
 * wlasnie dlatego, ze siedza WEWNATRZ rekordu.
 *
 * Liczenie zagnieżdzenia nie zgaduje: schodzimy przez znaczniki,
 * pilnujemy glebokosci i bierzemy pierwszy element na poziomie 1.
 */
function zgadnijRekord(tekst: string): string | null {
  const znaczniki = /<(\/?)([A-Za-z_][\w.-]*)([^>]*?)(\/?)>/g;
  let glebokosc = -1;
  let m: RegExpExecArray | null;

  while ((m = znaczniki.exec(tekst)) !== null) {
    const zamykajacy = m[1] === '/';
    const nazwa = m[2];
    const samozamykajacy = m[4] === '/';

    if (zamykajacy) {
      glebokosc--;
      continue;
    }
    if (samozamykajacy) continue;

    glebokosc++;
    // 0 to element glowny (np. "offers"), 1 to rekord.
    if (glebokosc === 1) return nazwa;
  }
  return null;
}

function opiszXml(tekst: string) {
  const korzen = tekst.match(/<([A-Za-z_][\w.-]*)[\s>]/);
  console.log('Element glowny :', korzen ? korzen[1] : '(nie rozpoznano)');

  const nazwaRekordu = arg.get('rekord') ?? zgadnijRekord(tekst);
  if (!nazwaRekordu) {
    console.log('Nie rozpoznalem elementu rekordu. Podaj --rekord=NAZWA.');
    return;
  }
  console.log('Element rekordu:', nazwaRekordu);

  const bloki = [...tekst.matchAll(
    new RegExp(`<${nazwaRekordu}[\\s>][\\s\\S]*?</${nazwaRekordu}>`, 'g')
  )].map((m) => m[0]);

  console.log('Rekordow w probce:', bloki.length);
  console.log('');

  // Pokrycie pol: ile procent rekordow w ogole je wypelnia. Pole
  // obecne w 40% rekordow nie nadaje sie na identyfikator, nawet
  // jesli w pierwszym rekordzie wyglada obiecujaco.
  const pokrycie = new Map<string, { ile: number; przyklad: string }>();
  for (const blok of bloki) {
    const widziane = new Set<string>();
    for (const m of blok.matchAll(/<([A-Za-z_][\w.-]*)([^>]*)>([\s\S]*?)<\/\1>/g)) {
      const nazwa = m[1];
      const tresc = m[3].replace(/<!\[CDATA\[([\s\S]*?)\]\]>/g, '$1').trim();
      if (nazwa === nazwaRekordu || widziane.has(nazwa)) continue;
      widziane.add(nazwa);
      const w = pokrycie.get(nazwa);
      if (w) w.ile++;
      else pokrycie.set(nazwa, { ile: 1, przyklad: tresc });
    }
    // Atrybuty w stylu <attribute name="ISBN">wartosc</attribute>
    for (const m of blok.matchAll(/<(\w+)\s+name=["']([^"']+)["'][^>]*>([\s\S]*?)<\/\1>/g)) {
      const nazwa = `${m[1]}[${m[2]}]`;
      const tresc = m[3].replace(/<!\[CDATA\[([\s\S]*?)\]\]>/g, '$1').trim();
      if (widziane.has(nazwa)) continue;
      widziane.add(nazwa);
      const w = pokrycie.get(nazwa);
      if (w) w.ile++;
      else pokrycie.set(nazwa, { ile: 1, przyklad: tresc });
    }
  }

  console.log('POLA'.padEnd(34) + 'POKRYCIE'.padEnd(10) + 'PRZYKLAD');
  console.log('-'.repeat(118));
  for (const [nazwa, w] of [...pokrycie.entries()].sort((a, b) => b[1].ile - a[1].ile)) {
    const proc = Math.round((w.ile / Math.max(1, bloki.length)) * 100);
    console.log(nazwa.padEnd(34) + `${proc}%`.padEnd(10) + skroc(w.przyklad));
  }

  console.log('');
  console.log(`PIERWSZE ${ileRekordow} REKORDOW W CALOSCI`);
  console.log('-'.repeat(118));
  for (const blok of bloki.slice(0, ileRekordow)) {
    console.log(blok.length > 3000 ? blok.slice(0, 3000) + '\n…(obciete)' : blok);
    console.log('-'.repeat(118));
  }
}

/**
 * Szukanie slowa w calej probce.
 *
 * Tabela pokrycia pokazuje tylko to, co wystepuje w rozpoznanych
 * rekordach. Jesli atrybut siedzi przy co setnym produkcie - jak
 * oznaczenie bestsellera - moze go nie byc w probce ani razu, a wtedy
 * "nie ma takiego pola" i "nie ma go w pierwszych 2 MB" wygladaja
 * identycznie. To rozstrzyga ktore.
 */
function poszukaj(tekst: string, czego: string) {
  const igla = czego.toLowerCase();
  const male = tekst.toLowerCase();
  const trafienia: string[] = [];
  let od = 0;

  for (;;) {
    const i = male.indexOf(igla, od);
    if (i < 0 || trafienia.length >= 8) break;
    trafienia.push(tekst.slice(Math.max(0, i - 90), i + igla.length + 90));
    od = i + igla.length;
  }

  console.log('');
  console.log(`SZUKANIE "${czego}" W CALEJ PROBCE`);
  console.log('-'.repeat(118));
  if (trafienia.length === 0) {
    console.log('ani razu - w tej probce tego slowa nie ma');
    console.log('(zwieksz --bajty, jesli atrybut moze siedziec przy nielicznych produktach)');
    return;
  }
  console.log(`trafien: ${trafienia.length}${trafienia.length >= 8 ? '+ (pokazuje pierwsze 8)' : ''}`);
  for (const t of trafienia) {
    console.log('  …' + t.replace(/\s+/g, ' ').trim() + '…');
  }
}

function opiszInne(tekst: string, typ: string) {
  console.log('Format         :', typ.toUpperCase());
  console.log('');
  console.log('POCZATEK PLIKU');
  console.log('-'.repeat(118));
  console.log(tekst.slice(0, 4000));
}

async function main() {
  console.log('STRUKTURA FEEDU');
  console.log('Adres          :', adres);
  console.log('-'.repeat(118));

  const { tekst, bajtow, typ } = await poczatekPliku();
  console.log('Pobrano        :', (bajtow / 1024).toFixed(0), 'kB poczatku pliku');
  console.log('');

  if (typ === 'xml') {
    // Deklaracja, komentarze i sekcje DOCTYPE zaburzylyby liczenie
    // glebokosci, wiec usuwamy je przed analiza.
    const czysty = tekst
      .replace(/<\?[\s\S]*?\?>/g, '')
      .replace(/<!--[\s\S]*?-->/g, '')
      .replace(/<!DOCTYPE[\s\S]*?>/gi, '');
    opiszXml(czysty);
  }
  else opiszInne(tekst, typ);

  const czego = arg.get('szukaj');
  if (czego) poszukaj(tekst, czego);
}

main().catch((e) => {
  console.error('BLAD:', e instanceof Error ? e.message : e);
  process.exit(1);
});
