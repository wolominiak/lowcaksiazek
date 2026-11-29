import type { NextConfig } from 'next';

const config: NextConfig = {
  // Stare adresy plikowe z poprzedniej wersji. Byly w indeksie Google,
  // wiec nie moga zwracac 404.
  /*
   * Mapa strony pod adresami, ktore byly w indeksie Google.
   * Nazwa pliku miesza czesc stala ze zmienna, a tego nie da sie
   * zapisac jako segment katalogu w App Routerze - stad przepisanie.
   */
  async rewrites() {
    return [
      { source: '/sitemap.xml', destination: '/api/mapa/index' },
      { source: '/sitemap-strony.xml', destination: '/api/mapa/strony' },
      { source: '/sitemap-ksiazki-:n.xml', destination: '/api/mapa/ksiazki/:n' },
    ];
  },

  async redirects() {
    return [
      { source: '/regulamin.html', destination: '/regulamin', permanent: true },
      { source: '/polityka-prywatnosci.html', destination: '/polityka-prywatnosci', permanent: true },
    ];
  },
};

export default config;
