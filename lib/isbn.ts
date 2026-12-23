/** Male litery bez ogonkow, wszystko poza a-z0-9 zamienione na spacje. */
export function norm(t: string): string {
  return t
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/ł/g, 'l')
    .replace(/ß/g, 'ss')
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();
}

/** Poprawny ISBN-13 same cyfry albo null. Sprawdza cyfre kontrolna. */
export function isbn13(t: string): string | null {
  const c = t.replace(/[\s-]/g, '');
  if (!/^97[89]\d{10}$/.test(c)) return null;
  const suma = [...c].reduce((a, z, i) => a + Number(z) * (i % 2 ? 3 : 1), 0);
  return suma % 10 === 0 ? c : null;
}

const ZBIOROWI = /zbiorow|redakcj|opracowanie|^red$|^brak|nieznany|anonim/;

/** Osoby z pola autora. "Praca zbiorowa" nie jest osoba. */
export function osoby(autor: string | null): string[] {
  return (autor ?? '')
    .split(/[,;/]| i (?=\p{Lu})/u)
    .map((a) => a.trim())
    .filter((a) => {
      const n = norm(a);
      return n.includes(' ') && n.length > 4 && !ZBIOROWI.test(n);
    });
}

/** "Mróz Remigiusz" i "Remigiusz Mróz" daja ten sam klucz. */
export const kluczOsoby = (a: string) => norm(a).split(' ').sort().join(' ');

