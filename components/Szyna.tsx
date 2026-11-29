import Link from 'next/link';
import { SzynaPasek } from './SzynaPasek';

/**
 * Pozioma szyna z okladkami.
 *
 * Przewijanie natywne: na telefonie palec dziala od razu, na myszy
 * shift z kolkiem, z klawiatury strzalki. Do tego dochodza przyciski
 * (SzynaPasek) - pasek przewijania pod rzedem okladek wygladal jak
 * element formularza wpuszczony miedzy tresc, a na stronie glownej
 * bylo go widac trzy razy.
 */
export function Szyna({
  tytul,
  wiecej,
  wiecejPodpis = 'Zobacz wszystkie',
  children,
}: {
  tytul: string;
  wiecej?: string;
  wiecejPodpis?: string;
  children: React.ReactNode;
}) {
  return (
    <section className="mt-12">
      <div
        className="flex items-baseline justify-between gap-4 border-b pb-3"
        style={{ borderColor: 'var(--linia)' }}
      >
        <h2 className="display text-lg font-semibold">{tytul}</h2>
        {wiecej ? (
          <Link
            href={wiecej}
            className="shrink-0 text-sm underline underline-offset-4"
            style={{ color: 'var(--tekst-2)' }}
          >
            {wiecejPodpis}
          </Link>
        ) : null}
      </div>

      {/*
       * Ujemne marginesy i dopelnienie po bokach: szyna siega krawedzi
       * ekranu na telefonie, wiec widac, ze lista idzie dalej, zamiast
       * urywac sie rowno z tekstem.
       */}
      <SzynaPasek>{children}</SzynaPasek>
    </section>
  );
}
