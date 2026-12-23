/** Ikona kodu kreskowego. Zwykly <a>, bo #aparat ma uruchomic aparat od razu. */
function Kod() {
  return (
    <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
      <path d="M3 8V4h4M17 4h4v4M21 16v4h-4M7 20H3v-4M7.5 8v8M11 8v8M13.5 8v8M16.5 8v8" />
    </svg>
  );
}

/** Tylko tam, gdzie ekran jest dotykowy: na komputerze nikt nie skanuje okladki. */
export function PrzyciskSkanera({ maly = false }: { maly?: boolean }) {
  return maly ? (
    <a href="/skanuj#aparat" aria-label="Skanuj kod z okładki" className="hidden w-12 shrink-0 place-items-center pointer-coarse:grid">
      <Kod />
    </a>
  ) : (
    <a
      href="/skanuj#aparat"
      className="mt-3 hidden min-h-14 items-center justify-center gap-3 border-2 px-5 text-lg font-medium pointer-coarse:flex"
      style={{ borderColor: 'var(--tekst)' }}
    >
      <Kod />
      Skanuj książkę
    </a>
  );
}
