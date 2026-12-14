import { defineConfig } from 'astro/config';
import tailwind from '@astrojs/tailwind';
import sitemap from '@astrojs/sitemap';

// Live at the root of saramedical.co.il. The old GitHub Pages copy is built with SITE_URL=https://activedigit.github.io
// and BASE_PATH=/sara-medical-center (public/manifest.webmanifest and robots.txt assume the root deployment).
const site = process.env.SITE_URL || 'https://saramedical.co.il';
const base = process.env.BASE_PATH || '/';

export default defineConfig({
  site,
  base,
  trailingSlash: 'ignore',
  integrations: [
    tailwind({ applyBaseStyles: false }),
    sitemap({
      i18n: {
        defaultLocale: 'ar',
        locales: { ar: 'ar-IL', he: 'he-IL', en: 'en-US' },
      },
    }),
  ],
  i18n: {
    defaultLocale: 'ar',
    locales: ['ar', 'he', 'en'],
    routing: {
      prefixDefaultLocale: true,
      redirectToDefaultLocale: true,
    },
  },
  image: {
    domains: [],
  },
  build: {
    inlineStylesheets: 'auto',
  },
  vite: {
    css: {
      preprocessorOptions: {},
    },
    build: {
      // The lazily loaded 3D body explorer chunk (three.js) is ~520 kB before gzip.
      chunkSizeWarningLimit: 600,
    },
  },
});
