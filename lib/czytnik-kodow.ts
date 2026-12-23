/**
 * Odczyt kodu EAN-13 z obrazu, w calosci w telefonie czytelnika.
 *
 * Android ma to wbudowane (BarcodeDetector). iPhone nie ma, wiec tam
 * doczytujemy ZXing: 960 KB, tylko gdy ktos naprawde skanuje.
 */
type Zrodlo = HTMLCanvasElement | Blob;
export type Czytnik = (z: Zrodlo) => Promise<string[]>;

type Wykrywacz = { detect(z: ImageBitmapSource): Promise<{ rawValue: string }[]> };
type KlasaWykrywacza = {
  new (o: { formats: string[] }): Wykrywacz;
  getSupportedFormats(): Promise<string[]>;
};

async function wbudowany(): Promise<Czytnik | null> {
  const Klasa = (globalThis as { BarcodeDetector?: KlasaWykrywacza }).BarcodeDetector;
  if (!Klasa) return null;
  try {
    if (!(await Klasa.getSupportedFormats()).includes('ean_13')) return null;
    const w = new Klasa({ formats: ['ean_13'] });
    return async (z) => {
      const obraz = z instanceof Blob ? await createImageBitmap(z) : z;
      return (await w.detect(obraz)).map((k) => k.rawValue);
    };
  } catch {
    return null;
  }
}

async function zxing(): Promise<Czytnik> {
  const { prepareZXingModule, readBarcodes } = await import('zxing-wasm/reader');
  await prepareZXingModule({
    overrides: {
      // Plik z naszego serwera, nie z cudzego CDN. Numer w nazwie musi
      // zgadzac sie z wersja pakietu - pilnuje tego skan:test.
      locateFile: (sciezka: string, przed: string) =>
        sciezka.endsWith('.wasm') ? '/skaner/zxing_reader-3.1.9.wasm' : przed + sciezka,
    },
    fireImmediately: true,
  });
  return async (z) => {
    const wejscie = z instanceof Blob ? z : z.getContext('2d')!.getImageData(0, 0, z.width, z.height);
    const w = await readBarcodes(wejscie, { formats: ['EAN13'], tryHarder: z instanceof Blob, maxNumberOfSymbols: 2 });
    return w.filter((k) => k.isValid).map((k) => k.text);
  };
}

let gotowy: Promise<Czytnik> | null = null;
export function dajCzytnik(): Promise<Czytnik> {
  gotowy ??= wbudowany().then((w) => w ?? zxing()).catch((e) => {
    gotowy = null;
    throw e;
  });
  return gotowy;
}
