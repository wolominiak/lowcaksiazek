import type { MetadataRoute } from 'next';

/** Dzieki temu "Dodaj do ekranu glownego" instaluje Lowce jak aplikacje. */
export default function manifest(): MetadataRoute.Manifest {
  return {
    id: '/',
    name: 'Łowca Książek',
    short_name: 'Łowca Książek',
    description: 'Porównaj ceny książek i skanuj kody z okładek.',
    lang: 'pl',
    start_url: '/',
    display: 'standalone',
    background_color: '#ffffff',
    theme_color: '#101828',
    icons: [
      { src: '/skaner/ikona-192.png', sizes: '192x192', type: 'image/png' },
      { src: '/skaner/ikona-512.png', sizes: '512x512', type: 'image/png' },
      { src: '/skaner/ikona-maska-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
    ],
    shortcuts: [{ name: 'Skanuj książkę', url: '/skanuj#aparat' }],
  };
}
