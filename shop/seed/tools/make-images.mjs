#!/usr/bin/env node
/**
 * Builds the demo catalog images for the Sara shop seed.
 *
 * One 1000x1000 WebP per product (named after the SKU), one per category and a placeholder.
 * Cream backgrounds, navy and teal icons from the installed iconify sets, soft background shapes
 * made only of SVG primitives (circle, ellipse, rect). No text in the images.
 * The layout of each product image is derived from its SKU, so every run produces the same files.
 *
 * Usage (from the repository root): node shop/seed/tools/make-images.mjs
 * Needs: sharp, @iconify/utils, @iconify-json/healthicons, @iconify-json/ph (repository node_modules).
 */
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import sharp from 'sharp';
import { getIconData, iconToSVG, replaceIDs } from '@iconify/utils';

const require = createRequire(import.meta.url);
const here = dirname(fileURLToPath(import.meta.url));
const seedDir = dirname(here);
const outDir = join(seedDir, 'images');

const SIZE = 1000;
const COLORS = {
	navy: '#1A2E5A',
	teal: '#3FB5B5',
	deepTeal: '#206F70',
	cream: '#F2EBE0',
	creamLight: '#FBF6ED',
	white: '#FFFFFF',
};
const PLACEHOLDER_ICON = 'ph:package-fill';

const iconSets = {
	healthicons: require('@iconify-json/healthicons/icons.json'),
	ph: require('@iconify-json/ph/icons.json'),
};

/** Returns the SVG body and viewBox of an iconify icon ("prefix:name"), or throws. */
function icon(name) {
	const [prefix, iconName] = name.split(':');
	const set = iconSets[prefix];
	if (!set) {
		throw new Error(`Icon set not installed: ${prefix}`);
	}
	const data = getIconData(set, iconName);
	if (!data) {
		throw new Error(`Icon not found: ${name}`);
	}
	const svg = iconToSVG(data, { height: 'auto' });
	return { body: replaceIDs(svg.body, `${prefix}-${iconName}-`), viewBox: svg.attributes.viewBox };
}

/** FNV-1a 32-bit hash: a stable number per SKU. */
function hash(text) {
	let h = 0x811c9dc5;
	for (const ch of text) {
		h ^= ch.codePointAt(0);
		h = Math.imul(h, 0x01000193) >>> 0;
	}
	return h >>> 0;
}

/** Deterministic pseudo random numbers in [0, 1) seeded by a string. */
function rng(seed) {
	let state = hash(seed) || 1;
	return () => {
		state ^= state << 13;
		state >>>= 0;
		state ^= state >>> 17;
		state ^= state << 5;
		state >>>= 0;
		return state / 0x100000000;
	};
}

const pick = (random, list) => list[Math.floor(random() * list.length)];
const round = (n) => Math.round(n * 10) / 10;

/** Places an icon of the given size with its center at (cx, cy). */
function iconUse(ic, cx, cy, size, color, opacity = 1) {
	const x = round(cx - size / 2);
	const y = round(cy - size / 2);
	return `<svg x="${x}" y="${y}" width="${round(size)}" height="${round(size)}" viewBox="${ic.viewBox}" color="${color}" fill="${color}" opacity="${opacity}">${ic.body}</svg>`;
}

function frame(background, inner) {
	return `<svg xmlns="http://www.w3.org/2000/svg" width="${SIZE}" height="${SIZE}" viewBox="0 0 ${SIZE} ${SIZE}">`
		+ `<rect width="${SIZE}" height="${SIZE}" fill="${background}"/>${inner}</svg>`;
}

/** Product image: composition, scale and soft shape vary with the SKU. */
function productSvg(sku, iconName) {
	const random = rng(sku);
	const ic = icon(iconName);
	const background = pick(random, [COLORS.creamLight, COLORS.cream]);
	const softTone = background === COLORS.cream ? COLORS.creamLight : COLORS.cream;
	const iconColor = pick(random, [COLORS.navy, COLORS.navy, COLORS.deepTeal]);
	const accent = iconColor === COLORS.navy ? COLORS.teal : COLORS.navy;
	const layout = Math.floor(random() * 4);
	const scale = 0.44 + random() * 0.16;
	const iconSize = SIZE * scale;
	const shift = (random() - 0.5) * 90;
	let cx = SIZE / 2;
	let cy = SIZE / 2;
	let shapes = '';

	if (layout === 0) {
		// Large soft disc behind a centered icon, small accent disc in a corner.
		const r = Math.min(iconSize * (0.72 + random() * 0.1), SIZE * 0.4);
		shapes += `<circle cx="${cx}" cy="${cy}" r="${round(r)}" fill="${COLORS.teal}" opacity="0.14"/>`;
		shapes += `<circle cx="${round(SIZE * 0.8 + shift / 3)}" cy="${round(SIZE * 0.2)}" r="${round(SIZE * 0.07)}" fill="${accent}" opacity="0.1"/>`;
	} else if (layout === 1) {
		// Tilted ellipse, icon a little off center.
		cx += shift;
		cy += SIZE * 0.02;
		const angle = Math.round(-30 + random() * 60);
		const rx = Math.min(iconSize * 0.86, SIZE * 0.42);
		shapes += `<ellipse cx="${round(cx)}" cy="${round(cy)}" rx="${round(rx)}" ry="${round(rx * 0.72)}" fill="${softTone}" transform="rotate(${angle} ${round(cx)} ${round(cy)})"/>`;
		shapes += `<ellipse cx="${round(cx)}" cy="${round(cy)}" rx="${round(rx * 0.82)}" ry="${round(rx * 0.58)}" fill="${COLORS.teal}" opacity="0.12" transform="rotate(${angle + 20} ${round(cx)} ${round(cy)})"/>`;
	} else if (layout === 2) {
		// Rounded square, slightly rotated, with a ring.
		const side = Math.min(iconSize * (1.35 + random() * 0.15), SIZE * 0.7);
		const angle = Math.round(-14 + random() * 28);
		shapes += `<rect x="${round(cx - side / 2)}" y="${round(cy - side / 2)}" width="${round(side)}" height="${round(side)}" rx="${round(side * 0.24)}" fill="${COLORS.white}" opacity="0.75" transform="rotate(${angle} ${cx} ${cy})"/>`;
		shapes += `<circle cx="${cx}" cy="${cy}" r="${round(side * 0.64)}" fill="none" stroke="${COLORS.teal}" stroke-width="10" opacity="0.18"/>`;
	} else {
		// Two overlapping discs, icon slightly raised.
		cy -= SIZE * 0.02;
		const r = Math.min(iconSize * 0.62, SIZE * 0.3);
		shapes += `<circle cx="${round(cx - r * 0.35)}" cy="${round(cy - r * 0.1)}" r="${round(r)}" fill="${COLORS.teal}" opacity="0.13"/>`;
		shapes += `<circle cx="${round(cx + r * 0.4)}" cy="${round(cy + r * 0.15)}" r="${round(r * 0.85)}" fill="${COLORS.deepTeal}" opacity="0.08"/>`;
	}

	// A few small dots for texture, kept away from the icon.
	const dots = 3 + Math.floor(random() * 3);
	for (let i = 0; i < dots; i += 1) {
		const angle = random() * Math.PI * 2;
		const distance = SIZE * (0.36 + random() * 0.08);
		const dx = SIZE / 2 + Math.cos(angle) * distance;
		const dy = SIZE / 2 + Math.sin(angle) * distance;
		shapes += `<circle cx="${round(dx)}" cy="${round(dy)}" r="${round(8 + random() * 10)}" fill="${accent}" opacity="0.16"/>`;
	}

	// Soft floor shadow under the icon.
	shapes += `<ellipse cx="${round(cx)}" cy="${round(cy + iconSize * 0.56)}" rx="${round(iconSize * 0.36)}" ry="${round(iconSize * 0.05)}" fill="${COLORS.navy}" opacity="0.07"/>`;

	return frame(background, shapes + iconUse(ic, cx, cy, iconSize, iconColor));
}

/** Category image: calm, centered, larger icon in a double ring. */
function categorySvg(slug, iconName) {
	const random = rng(`category:${slug}`);
	const ic = icon(iconName);
	const iconColor = pick(random, [COLORS.navy, COLORS.deepTeal]);
	const c = SIZE / 2;
	const shapes = `<circle cx="${c}" cy="${c}" r="390" fill="${COLORS.white}" opacity="0.7"/>`
		+ `<circle cx="${c}" cy="${c}" r="330" fill="${COLORS.teal}" opacity="0.12"/>`
		+ `<circle cx="${c}" cy="${c}" r="430" fill="none" stroke="${COLORS.teal}" stroke-width="8" opacity="0.2"/>`;
	return frame(COLORS.cream, shapes + iconUse(ic, c, c, 470, iconColor));
}

/** Placeholder: muted icon, no shapes that could look like a product. */
function placeholderSvg() {
	const ic = icon(PLACEHOLDER_ICON);
	const c = SIZE / 2;
	const shapes = `<circle cx="${c}" cy="${c}" r="300" fill="${COLORS.cream}"/>`;
	return frame(COLORS.creamLight, shapes + iconUse(ic, c, c, 360, COLORS.deepTeal, 0.45));
}

async function render(svg, file) {
	const buffer = await sharp(Buffer.from(svg)).webp({ quality: 82, effort: 6 }).toBuffer();
	await writeFile(join(outDir, file), buffer);
	return buffer.length;
}

async function main() {
	const catalog = JSON.parse(await readFile(join(seedDir, 'content', 'catalog.json'), 'utf8'));
	const categories = new Map(catalog.categories.map((c) => [c.slug, c]));
	await mkdir(outDir, { recursive: true });

	let count = 0;
	let bytes = 0;
	for (const product of catalog.products) {
		const category = categories.get(product.category);
		if (!category) {
			throw new Error(`Unknown category ${product.category} for ${product.sku}`);
		}
		bytes += await render(productSvg(product.sku, category.icon), `${product.sku.toLowerCase()}.webp`);
		count += 1;
	}
	for (const category of catalog.categories) {
		bytes += await render(categorySvg(category.slug, category.icon), `cat-${category.slug}.webp`);
		count += 1;
	}
	bytes += await render(placeholderSvg(), 'placeholder.webp');
	count += 1;

	console.log(`Wrote ${count} images (${Math.round(bytes / 1024)} KB) to ${outDir}`);
}

main().catch((error) => {
	console.error(error);
	process.exit(1);
});
