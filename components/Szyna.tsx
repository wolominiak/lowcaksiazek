import Link from 'next/link';

/**
 * Pozioma szyna z okladkami.
 *
 * Przewijanie natywne, bez JavaScriptu i bez strzalek: na telefonie
 * palec dziala od razu, a na myszy dziala shift i kolko. Strzalki
 * wymagalyby komponentu klienckiego i stanu - dla samego przesuniecia
 * listy to za duzo.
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
      <div className="-mx-5 overflow-x-auto px-5 pt-5 [scrollbar-width:thin]">
        <div className="flex gap-5 pb-2">{children}</div>
      </div>
    </section>
  );
}
