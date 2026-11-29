import type { Metadata } from 'next';
import Link from 'next/link';
import { baza } from '@/lib/supabase';

export const revalidate = 86400;

export const metadata: Metadata = {
  title: 'Autorzy - przeglądaj alfabetycznie',
  description:
    'Spis autorów książek dostępnych w porównywarce. Przeglądaj alfabetycznie ' +
    'albo przejdź wprost do najczęściej wydawanych.',
  alternates: { canonical: '/autorzy' },
};

type Litera = { litera: string; ile: number };
type Autor = { slug: string; nazwa: string; ksiazek: number };

export default async function Autorzy() {
  const [{ data: litery }, { data: plodni }] = await Promise.all([
    baza.rpc('autorzy_litery'),
    baza
      .from('autorzy')
      .select('slug, nazwa, ksiazek')
      .gt('ksiazek', 0)
      .order('ksiazek', { ascending: false })
      .limit(200),
  ]);

  return (
    <div className="py-4">
      <h1 className="tytul text-3xl font-bold">Autorzy</h1>
      <p className="mt-2" style={{ color: 'var(--tekst-slaby)' }}>
        Przeglądaj po pierwszej literze nazwiska albo zacznij od tych,
        których mamy najwięcej.
      </p>

      <div className="mt-6 flex flex-wrap gap-2">
        {((litery ?? []) as Litera[]).map((l) => (
          <Link
            key={l.litera}
            href={`/autorzy/${encodeURIComponent(l.litera.toLowerCase())}`}
            className="rounded-lg border px-3 py-2 text-sm hover:shadow-sm"
            style={{ borderColor: 'var(--ramka)', background: 'var(--karta)' }}
          >
            <span className="font-semibold">{l.litera}</span>{' '}
            <span style={{ color: 'var(--tekst-slaby)' }}>{l.ile}</span>
          </Link>
        ))}
      </div>

      <h2 className="tytul text-xl font-bold mt-10 mb-3">Najwięcej tytułów</h2>
      <ul className="grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
        {((plodni ?? []) as Autor[]).map((a) => (
          <li key={a.slug}>
            <Link href={`/autor/${a.slug}`} className="hover:underline underline-offset-4">
              {a.nazwa}
            </Link>{' '}
            <span className="text-sm" style={{ color: 'var(--tekst-slaby)' }}>
              {a.ksiazek}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}
