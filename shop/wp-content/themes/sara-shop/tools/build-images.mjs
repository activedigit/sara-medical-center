#!/usr/bin/env node
/**
 * Makes the small logo files the chrome prints (64px and 80px boxes, so 160px and 320px cover 1x to 4x screens)
 * from assets/images/sara-logo.jpg, a copy of the site's public/images/logo/sara-logo.jpg (1254x1254).
 *
 * Run from anywhere: node tools/build-images.mjs
 * Uses sharp from the repository's node_modules (resolved by walking up from this folder); nothing is downloaded.
 */
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const THEME = join(dirname(fileURLToPath(import.meta.url)), '..');
const require = createRequire(import.meta.url);
const sharp = require('sharp');

const source = join(THEME, 'assets/images/sara-logo.jpg');

for (const size of [160, 320]) {
  const target = join(THEME, `assets/images/sara-logo-${size}.jpg`);
  const info = await sharp(source)
    .resize(size, size, { fit: 'contain', background: '#ffffff' })
    .jpeg({ quality: 86, mozjpeg: true })
    .toFile(target);
  console.log(`${target}: ${info.width}x${info.height}, ${info.size} bytes`);
}
