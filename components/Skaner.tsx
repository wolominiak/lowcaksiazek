'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useCallback, useEffect, useRef, useState } from 'react';
import { zl } from '@/lib/format';
import { dajCzytnik } from '@/lib/czytnik-kodow';
import { isbn13 } from '@/lib/isbn';
import type { Ksiazeczka, WynikSkanu } from '@/lib/skan';

type Etap = 'start' | 'wlaczam' | 'skanuje' | 'szukam' | 'wynik';
type Wpis = Ksiazeczka & { isbn: string };

const PAMIEC = 'skanowane';
const ILE_PAMIETAC = 12;

function wczytaj(): Wpis[] {
  try {
    const w = JSON.parse(localStorage.getItem(PAMIEC) ?? '[]');
    return Array.isArray(w) ? w.filter((x) => x?.slug && x?.tytul) : [];
  } catch {
    return [];
  }
}
function zapisz(lista: Wpis[]) {
  try {
    localStorage.setItem(PAMIEC, JSON.stringify(lista));
  } catch {}
}

export function Skaner() {
  const router = useRouter();
  const wideo = useRef<HTMLVideoElement>(null);
  const strumien = useRef<MediaStream | null>(null);
  const proba = useRef(0);
  const [etap, ustawEtap] = useState<Etap>('start');
  const [uwaga, ustawUwage] = useState('');
  const [wynik, ustawWynik] = useState<Exclude<WynikSkanu, { stan: 'jest' }> | null>(null);
  const [historia, ustawHistorie] = useState<Wpis[]>([]);
  const [lampa, ustawLampe] = useState<boolean | null>(null);
  const [numer, ustawNumer] = useState('');

  const zgas = useCallback(() => {
    proba.current++;
    strumien.current?.getTracks().forEach((t) => t.stop());
    strumien.current = null;
    ustawLampe(null);
  }, []);

  const zapamietaj = useCallback((k: Ksiazeczka, isbn: string) => {
    const lista = [{ ...k, isbn }, ...wczytaj().filter((x) => x.slug !== k.slug)].slice(0, ILE_PAMIETAC);
    zapisz(lista);
    ustawHistorie(lista);
  }, []);

  const sprawdz = useCallback(async (isbn: string) => {
    zgas();
    ustawEtap('szukam');
    ustawUwage('');
    ustawWynik(null);
    try {
      const odp = await fetch(`/api/skan/${isbn}`);
      if (!odp.ok) throw new Error(String(odp.status));
      const w = (await odp.json()) as WynikSkanu;
      if (w.stan === 'jest') {
        zapamietaj(w.ksiazka, isbn);
        router.push(`/ksiazka/${w.ksiazka.slug}`);
        return;
      }
      if (w.stan === 'inne') zapamietaj(w.wydanie, isbn);
      ustawWynik(w);
      ustawEtap('wynik');
    } catch {
      ustawUwage('Nie udało się sprawdzić ceny. Zobacz, czy masz internet, i spróbuj jeszcze raz.');
      ustawEtap('start');
    }
  }, [router, zapamietaj, zgas]);

  const wlacz = useCallback(async () => {
    zgas();
    const moja = proba.current;
    ustawWynik(null);
    ustawUwage('');
    if (!navigator.mediaDevices?.getUserMedia) {
      ustawUwage('Ta przeglądarka nie daje dostępu do aparatu. Otwórz stronę w Chrome albo Safari, zrób zdjęcie kodu lub wpisz numer.');
      return;
    }
    ustawEtap('wlaczam');
    let s: MediaStream;
    try {
      s = await navigator.mediaDevices.getUserMedia({
        audio: false,
        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
      });
    } catch (e) {
      if (moja !== proba.current) return;
      const nazwa = e instanceof DOMException ? e.name : '';
      ustawUwage(
        nazwa === 'NotAllowedError'
          ? 'Aparat jest zablokowany. Zezwól na niego w ustawieniach strony (ikona przy adresie), zrób zdjęcie kodu albo wpisz numer.'
          : nazwa === 'NotFoundError'
            ? 'Nie widzę aparatu w tym urządzeniu. Wpisz numer spod kodu.'
            : 'Nie udało się włączyć aparatu. Zamknij inne aplikacje, które go używają, albo wpisz numer.'
      );
      ustawEtap('start');
      return;
    }
    if (moja !== proba.current || !wideo.current) {
      s.getTracks().forEach((t) => t.stop());
      return;
    }
    strumien.current = s;
    const w = wideo.current;
    w.srcObject = s;
    await w.play().catch(() => {});
    const tor = s.getVideoTracks()[0];
    if ((tor.getCapabilities?.() as { torch?: boolean } | undefined)?.torch) ustawLampe(false);
    ustawEtap('skanuje');

    let czytaj;
    try {
      czytaj = await dajCzytnik();
    } catch {
      if (moja !== proba.current) return;
      zgas();
      ustawUwage('Nie udało się wczytać skanera. Sprawdź internet albo wpisz numer spod kodu.');
      ustawEtap('start');
      return;
    }

    const plotno = document.createElement('canvas');
    const rys = plotno.getContext('2d', { willReadFrequently: true })!;
    while (moja === proba.current) {
      if (w.videoWidth) {
        // Tylko srodek kadru, czyli to, co czytelnik widzi w ramce.
        const sz = Math.round(w.videoWidth * 0.9);
        const wy = Math.round(w.videoHeight * 0.6);
        const skala = Math.min(1, 1000 / sz);
        plotno.width = Math.round(sz * skala);
        plotno.height = Math.round(wy * skala);
        rys.drawImage(w, (w.videoWidth - sz) / 2, (w.videoHeight - wy) / 2, sz, wy, 0, 0, plotno.width, plotno.height);
        const kody = await czytaj(plotno).catch(() => [] as string[]);
        if (moja !== proba.current) return;
        const isbn = kody.map(isbn13).find(Boolean);
        if (isbn) {
          navigator.vibrate?.(60);
          void sprawdz(isbn);
          return;
        }
        if (kody.length) ustawUwage('To nie jest kod książki. Poszukaj numeru od 978.');
      }
      await new Promise((r) => setTimeout(r, 120));
    }
  }, [sprawdz, zgas]);

  // Z przycisku "Skanuj" aparat rusza od razu; z linku w sieci czeka na klikniecie.
  useEffect(() => {
    ustawHistorie(wczytaj());
    const zAdresu = () => {
      if (location.hash !== '#aparat') return;
      // Bez tego powrot z ksiazki albo drugie klikniecie przycisku nie dzialaloby.
      history.replaceState(history.state, '', location.pathname);
      void wlacz();
    };
    zAdresu();
    window.addEventListener('hashchange', zAdresu);
    const schowana = () => {
      if (document.hidden && strumien.current) {
        zgas();
        ustawEtap('start');
      }
    };
    document.addEventListener('visibilitychange', schowana);
    return () => {
      window.removeEventListener('hashchange', zAdresu);
      document.removeEventListener('visibilitychange', schowana);
      zgas();
    };
  }, [wlacz, zgas]);

  async function zeZdjecia(plik: File | undefined) {
    if (!plik) return;
    zgas();
    ustawEtap('szukam');
    ustawUwage('');
    try {
      const kody = await (await dajCzytnik())(plik);
      const isbn = kody.map(isbn13).find(Boolean);
      if (isbn) return void sprawdz(isbn);
      ustawUwage('Nie widzę kodu na tym zdjęciu. Zrób je z bliska i prosto albo wpisz numer.');
    } catch {
      ustawUwage('Nie udało się odczytać zdjęcia. Wpisz numer spod kodu.');
    }
    ustawEtap('start');
  }

  function zNumeru(e: React.FormEvent) {
    e.preventDefault();
    const isbn = isbn13(numer);
    if (isbn) void sprawdz(isbn);
    else ustawUwage('Ten numer się nie zgadza. ISBN ma 13 cyfr i zaczyna się od 978 lub 979.');
  }

  async function przelaczLampe() {
    const tor = strumien.current?.getVideoTracks()[0];
    try {
      await tor?.applyConstraints({ advanced: [{ torch: !lampa } as MediaTrackConstraintSet] });
      ustawLampe(!lampa);
    } catch {}
  }

  const kamera = etap === 'wlaczam' || etap === 'skanuje';
  const ciemny = { background: 'var(--tekst)', color: 'var(--tlo)' };

  return (
    <div>
      <div className={kamera ? 'relative overflow-hidden bg-black' : 'hidden'}>
        <video ref={wideo} muted playsInline className="block aspect-[4/3] w-full object-cover" />
        <div aria-hidden="true" className="pointer-events-none absolute inset-x-[8%] inset-y-[22%] border-2 border-white/90" />
        <p role="status" className="absolute inset-x-0 bottom-0 bg-black/60 px-4 py-2 text-center text-[0.9375rem] font-medium text-white">
          {etap === 'wlaczam' ? 'Włączam aparat...' : uwaga || 'Zmieść kod kreskowy w ramce'}
        </p>
      </div>

      {kamera ? (
        <div className="mt-3 flex gap-6 text-[0.9375rem]">
          <button type="button" className="min-h-11 underline underline-offset-4" onClick={() => { zgas(); ustawEtap('start'); }}>
            Wyłącz aparat
          </button>
          {lampa !== null ? (
            <button type="button" className="min-h-11 underline underline-offset-4" onClick={przelaczLampe}>
              {lampa ? 'Zgaś lampę' : 'Zapal lampę'}
            </button>
          ) : null}
        </div>
      ) : null}

      {etap === 'szukam' ? <p className="py-10 text-lg">Sprawdzam ceny...</p> : null}

      <p role="status" className={uwaga && !kamera ? 'mt-4 leading-relaxed font-medium' : 'hidden'} style={{ color: 'var(--uwaga)' }}>
        {uwaga}
      </p>

      {etap === 'wynik' && wynik ? <Wynik w={wynik} /> : null}

      {etap === 'start' || etap === 'wynik' ? (
        <button type="button" onClick={wlacz} className="mt-6 min-h-14 w-full px-6 text-lg font-medium sm:w-auto" style={ciemny}>
          {etap === 'wynik' ? 'Skanuj następną' : 'Włącz aparat'}
        </button>
      ) : null}

      <div className="mt-8 border-t pt-6" style={{ borderColor: 'var(--linia)' }}>
        <form onSubmit={zNumeru} className="flex items-stretch border-2" style={{ borderColor: 'var(--tekst)' }}>
          <input
            inputMode="numeric"
            autoComplete="off"
            value={numer}
            onChange={(e) => ustawNumer(e.target.value)}
            placeholder="Numer spod kodu, np. 978..."
            aria-label="Numer ISBN spod kodu kreskowego"
            className="min-w-0 flex-1 bg-transparent px-4 py-3 text-base outline-none"
          />
          <button type="submit" className="shrink-0 px-5 font-medium" style={ciemny}>Sprawdź</button>
        </form>
        <label className="mt-3 inline-flex min-h-11 cursor-pointer items-center underline underline-offset-4">
          Zrób zdjęcie kodu
          <input
            type="file"
            accept="image/*"
            capture="environment"
            className="sr-only"
            onChange={(e) => { void zeZdjecia(e.target.files?.[0]); e.target.value = ''; }}
          />
        </label>
      </div>

      {historia.length ? (
        <section className="mt-10">
          <div className="flex items-baseline justify-between gap-4">
            <h2 className="display text-xl font-semibold">Ostatnio skanowane</h2>
            <button
              type="button"
              className="min-h-11 text-sm underline underline-offset-4"
              style={{ color: 'var(--tekst-2)' }}
              onClick={() => { zapisz([]); ustawHistorie([]); }}
            >
              Wyczyść
            </button>
          </div>
          <ul>
            {historia.map((k) => <li key={k.slug}><Pozycja k={k} /></li>)}
          </ul>
        </section>
      ) : null}
    </div>
  );
}

function Pozycja({ k }: { k: Ksiazeczka }) {
  return (
    <Link href={`/ksiazka/${k.slug}`} className="flex items-baseline justify-between gap-4 border-b py-3" style={{ borderColor: 'var(--linia)' }}>
      <span className="min-w-0">
        <span className="display block font-semibold">{k.tytul}</span>
        {k.autor ? <span className="text-sm" style={{ color: 'var(--tekst-2)' }}>{k.autor}</span> : null}
      </span>
      {k.cena ? <span className="kwota shrink-0 font-semibold">od {zl(k.cena)}</span> : null}
    </Link>
  );
}

function Wynik({ w }: { w: Exclude<WynikSkanu, { stan: 'jest' }> }) {
  const kto = [w.tytul, w.autor].filter(Boolean).join(', ');
  return (
    <div className="mt-6">
      <h2 className="display text-2xl font-semibold">{w.tytul ?? 'Nie znam tej książki'}</h2>
      {w.autor ? <p style={{ color: 'var(--tekst-2)' }}>{w.autor}</p> : null}
      {w.stan === 'inne' ? (
        <>
          <p className="mt-3 leading-relaxed">Tego wydania nie ma w księgarniach internetowych. Jest inne:</p>
          <Pozycja k={w.wydanie} />
        </>
      ) : (
        <p className="mt-3 leading-relaxed">
          {w.tytul ? 'Żadna z księgarń nie ma teraz tej książki. ' : 'Tego numeru nie ma w katalogu. '}
          <Link href={kto ? `/szukaj?q=${encodeURIComponent(w.tytul!)}` : '/szukaj'} className="underline underline-offset-4">
            Poszukaj po tytule
          </Link>
        </p>
      )}
    </div>
  );
}
