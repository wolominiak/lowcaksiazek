/**
 * TESTY PLIKOW WORKFLOW - bez sieci.
 *
 *   npx tsx skrypty/workflow-test.ts
 *
 * Powod powstania: wpisalem do odswiez-ceny.yml wyrazenie
 * "${{ fromJSON(inputs.minut || '50') + 20 }}" i wypchnalem je.
 * Plik jest POPRAWNYM YAML-em, wiec sprawdzenie skladni go
 * przepuscilo - a GitHub odrzucil caly workflow, bo jego wyrazenia
 * NIE MAJA arytmetyki. Nie ma w nich "+", "-", "*" ani "/".
 *
 * Dokumentacja GitHuba wymienia dozwolone operatory: ( ) [ ] .
 * ! < <= > >= == != && || - i nic wiecej. Ten test pilnuje
 * wlasnie tego, bo zly plik workflow widac dopiero przy probie
 * uruchomienia, czyli wtedy, gdy czegos potrzebujesz.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const KATALOG = '.github/workflows';
let bledow = 0;

function zglos(plik: string, opis: string) {
  bledow++;
  console.log(`[BLAD] ${plik}: ${opis}`);
}

for (const plik of readdirSync(KATALOG).filter((f) => f.endsWith('.yml') || f.endsWith('.yaml'))) {
  const tresc = readFileSync(join(KATALOG, plik), 'utf8');
  let czyste = true;

  for (const m of tresc.matchAll(/\$\{\{([\s\S]*?)\}\}/g)) {
    const wyrazenie = m[1];

    /*
     * Szukamy operatora arytmetycznego POZA tekstem w cudzyslowach -
     * "a-b" w napisie jest w porzadku, a + poza nim nie.
     */
    const bezNapisow = wyrazenie.replace(/'[^']*'/g, "''").replace(/"[^"]*"/g, '""');
    const zly = bezNapisow.match(/[+*]|(?<![\w'"])-(?=\s*\d)|(?<=\d\s)\/(?=\s*\d)/);

    if (zly) {
      zglos(plik, `wyrazenie z arytmetyka "${wyrazenie.trim()}" - GitHub tego nie przyjmie`);
      czyste = false;
    }
  }

  if (czyste) console.log(`[OK]   ${plik}`);
}

console.log('\n' + '='.repeat(58));
console.log(bledow === 0 ? 'WSZYSTKIE PRZESZLY' : `BLEDOW: ${bledow}`);
process.exit(bledow === 0 ? 0 : 1);
