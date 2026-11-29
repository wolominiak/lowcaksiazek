import type { MetadataRoute } from 'next';

export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: '*',
      allow: '/',
      // /szukaj rozcienczaloby indeks stronami wynikow, /stan to
      // diagnostyka, a ?go= to przekierowania do sklepow - w starej
      // wersji wlasnie one zapychaly raport "wykryte, nie zaindeksowane".
      disallow: ['/szukaj', '/stan', '/*?go='],
    },
    sitemap: 'https://lowcaksiazek.pl/sitemap.xml',
  };
}
