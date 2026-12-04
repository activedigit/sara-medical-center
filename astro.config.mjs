import { defineConfig } from 'astro/config';
import tailwind from '@astrojs/tailwind';
import sitemap from '@astrojs/sitemap';

export default defineConfig({
  site: 'https://activedigit.github.io',
  base: '/sara-medical-center',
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
