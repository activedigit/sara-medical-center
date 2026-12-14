/**
 * Tailwind config of the store theme: the site's design tokens (REPO/tailwind.config.mjs) with the theme's own
 * templates and scripts as content. Build (from the repository root or anywhere):
 *
 *   node_modules/.bin/tailwindcss -c shop/wp-content/themes/sara-shop/tailwind.config.mjs \
 *     -i shop/wp-content/themes/sara-shop/src/theme.css -o shop/wp-content/themes/sara-shop/assets/css/theme.css --minify
 */
import site from '../../../../tailwind.config.mjs';

/** @type {import('tailwindcss').Config} */
export default {
  ...site,
  content: {
    relative: true,
    files: [
      './*.php',
      './inc/**/*.php',
      './template-parts/**/*.php',
      './woocommerce/**/*.php',
      './assets/js/**/*.js',
    ],
  },
};
