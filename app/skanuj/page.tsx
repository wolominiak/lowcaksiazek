import type { Metadata } from 'next';
import { Skaner } from '@/components/Skaner';

export const metadata: Metadata = {
  title: 'Skaner książek: sprawdź cenę po kodzie kreskowym',
  description:
    'Zeskanuj kod z okładki w księgarni i od razu zobacz, ile ta książka kosztuje w internecie. Działa w przeglądarce telefonu.',
  alternates: { canonical: '/skanuj' },
};

export default function Skanuj() {
  return (
    <div className="mx-auto max-w-xl">
      <h1 className="display-xl text-[2.25rem] font-semibold">Skanuj książkę</h1>
      <p className="mb-6 mt-3 leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
        Zeskanuj kod kreskowy z tyłu okładki. Zobaczysz, ile ta książka kosztuje w innych księgarniach.
      </p>
      <Skaner />
      <p className="mt-10 text-sm leading-relaxed" style={{ color: 'var(--tekst-2)' }}>
        Kod odczytuje Twój telefon. Obraz z aparatu nigdzie nie jest wysyłany.
      </p>
    </div>
  );
}
