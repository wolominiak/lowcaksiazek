import { isbn13 } from '@/lib/isbn';
import { znajdzPoKodzie } from '@/lib/skan';

export async function GET(_: Request, { params }: { params: Promise<{ ean: string }> }) {
  const isbn = isbn13((await params).ean);
  if (!isbn) return Response.json({ blad: 'zly numer' }, { status: 400 });
  try {
    return Response.json(await znajdzPoKodzie(isbn), {
      headers: { 'Cache-Control': 'public, max-age=300, s-maxage=3600', 'X-Robots-Tag': 'noindex' },
    });
  } catch (e) {
    console.error('Skaner,', isbn, '-', e);
    return Response.json({ blad: 'baza' }, { status: 503 });
  }
}
