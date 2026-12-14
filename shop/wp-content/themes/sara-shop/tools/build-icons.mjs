#!/usr/bin/env node
/**
 * Extracts every icon the theme uses from the installed iconify sets and writes:
 *
 * - assets/icons/icons.php  PHP array read by sara_icon() (inc/icons.php):
 *     'icons'      => icon name ('ph:phone-bold') => array( 'viewBox' => ..., 'body' => SVG inner markup )
 *     'categories' => product category slug => icon name, from the seed catalog (fallback for the term meta sara_icon)
 * - src/icons.css           CSS custom properties with SVG data URIs, for icons drawn from CSS (notices, select
 *                           caret, star ratings, cart remove button, gallery zoom, empty states, password toggle),
 *                           compiled into assets/css/theme.css.
 *
 * Which icons: every quoted 'ph:...' or 'healthicons:...' name found in the theme's PHP files, every category icon of
 * shop/seed/content/catalog.json, the fallback icon, and the CSS icons listed below. A missing name stops the build.
 *
 * Run from anywhere: node tools/build-icons.mjs
 * Packages come from the repository's node_modules (@iconify/utils, @iconify-json/ph, @iconify-json/healthicons),
 * resolved by walking up from this folder. Nothing is downloaded and no path is drawn by hand.
 */
import { existsSync, mkdirSync, readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const THEME = join(dirname(fileURLToPath(import.meta.url)), '..');
const CATALOG = join(THEME, '../../../seed/content/catalog.json');
const require = createRequire(import.meta.url);
const { getIconData, iconToSVG, replaceIDs } = require('@iconify/utils');

const SETS = {
  ph: require('@iconify-json/ph/icons.json'),
  healthicons: require('@iconify-json/healthicons/icons.json'),
};
const VERSIONS = Object.keys(SETS)
  .map((prefix) => `@iconify-json/${prefix} ${require(`@iconify-json/${prefix}/package.json`).version}`)
  .join(', ');

/** Shown when a category has neither a usable term meta icon nor a catalog icon. */
const FALLBACK = 'ph:package';

/**
 * Icons drawn from CSS. Key = custom property suffix (--sara-icon-KEY). A color bakes the color into the SVG
 * (for background-image); without one the icon is used as a mask and takes the element's background color.
 */
const CSS_ICONS = {
  info: { icon: 'ph:info-bold' },
  success: { icon: 'ph:check-circle-bold' },
  error: { icon: 'ph:warning-circle-bold' },
  check: { icon: 'ph:check-bold' },
  close: { icon: 'ph:x-bold' },
  'star-fill': { icon: 'ph:star-fill' },
  'star-line': { icon: 'ph:star-bold' },
  'caret-down': { icon: 'ph:caret-down-bold', color: '#1A2E5A' },
  search: { icon: 'ph:magnifying-glass-bold' },
  bag: { icon: 'ph:handbag-simple-bold' },
  package: { icon: 'ph:package' },
  eye: { icon: 'ph:eye-bold' },
  'eye-slash': { icon: 'ph:eye-slash-bold' },
};

const NAME = /['"]((?:ph|healthicons):[a-z0-9]+(?:-[a-z0-9]+)*)['"]/g;

function phpFiles(dir) {
  const out = [];
  for (const entry of readdirSync(dir)) {
    if (entry === 'node_modules' || entry.startsWith('.')) continue;
    const full = join(dir, entry);
    const rel = relative(THEME, full).replace(/\\/g, '/');
    if (rel === 'assets/icons/icons.php') continue; // our own output
    if (statSync(full).isDirectory()) out.push(...phpFiles(full));
    else if (entry.endsWith('.php')) out.push(full);
  }
  return out;
}

function extract(name) {
  const [prefix, icon] = name.split(':');
  const set = SETS[prefix];
  const data = set ? getIconData(set, icon) : null;
  if (!data) throw new Error(`Unknown icon "${name}" (not in ${VERSIONS})`);
  const { attributes, body } = iconToSVG(data);
  const id = name.replace(/[^a-z0-9]+/g, '-');
  return { viewBox: attributes.viewBox, body: body.includes('id=') ? replaceIDs(body, `${id}-`) : body };
}

const phpString = (value) => `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;

// 1. Names used in the theme's PHP.
const used = new Map(); // name -> first file
for (const file of phpFiles(THEME)) {
  const text = readFileSync(file, 'utf8');
  for (const match of text.matchAll(NAME)) {
    if (!used.has(match[1])) used.set(match[1], relative(THEME, file).replace(/\\/g, '/'));
  }
}

// 2. Category icons from the catalog (the seed writes them to the term meta sara_icon).
const categories = {};
if (existsSync(CATALOG)) {
  const catalog = JSON.parse(readFileSync(CATALOG, 'utf8'));
  for (const category of catalog.categories ?? []) {
    if (!category.slug || !category.icon) continue;
    categories[category.slug] = category.icon;
    if (!used.has(category.icon)) used.set(category.icon, 'seed/content/catalog.json');
  }
} else {
  console.warn(`Catalog not found at ${CATALOG}: category fallback map left empty.`);
}

// 3. Fallback.
if (!used.has(FALLBACK)) used.set(FALLBACK, 'tools/build-icons.mjs');

const names = [...used.keys()].sort();
const icons = Object.fromEntries(names.map((name) => [name, extract(name)]));

const php = [
  '<?php',
  '/**',
  ` * Generated by tools/build-icons.mjs from ${VERSIONS}. Do not edit: run the tool again.`,
  ' *',
  ' * @package SaraShop',
  ' */',
  '',
  "defined( 'ABSPATH' ) || exit;",
  '',
  'return array(',
  "\t'icons'      => array(",
  ...names.map(
    (name) =>
      `\t\t${phpString(name)} => array(\n\t\t\t'viewBox' => ${phpString(icons[name].viewBox)},\n\t\t\t'body'    => ${phpString(icons[name].body)},\n\t\t),`,
  ),
  '\t),',
  "\t'categories' => array(",
  ...Object.entries(categories).map(([slug, icon]) => `\t\t${phpString(slug)} => ${phpString(icon)},`),
  '\t),',
  ');',
  '',
].join('\n');

mkdirSync(join(THEME, 'assets/icons'), { recursive: true });
writeFileSync(join(THEME, 'assets/icons/icons.php'), php, 'utf8');

const css = [
  `/* Generated by tools/build-icons.mjs from ${VERSIONS}. Do not edit: run the tool again. */`,
  ':root {',
  ...Object.entries(CSS_ICONS).map(([key, { icon, color }]) => {
    const { viewBox, body } = extract(icon);
    const fill = color ? body.replaceAll('currentColor', color) : body;
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${viewBox}">${fill}</svg>`;
    return `  --sara-icon-${key}: url("data:image/svg+xml,${encodeURIComponent(svg)}");`;
  }),
  '}',
  '',
].join('\n');
writeFileSync(join(THEME, 'src/icons.css'), css, 'utf8');

console.log(`assets/icons/icons.php: ${names.length} icons (${VERSIONS})`);
for (const name of names) console.log(`  ${name.padEnd(32)} ${used.get(name)}`);
console.log(`src/icons.css: ${Object.keys(CSS_ICONS).length} CSS icons`);
console.log(`category map: ${Object.keys(categories).length} slugs`);
