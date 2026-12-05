#!/usr/bin/env node
/**
 * Pre-renders the home-page hologram body as a turntable for browsers that cannot run the live
 * WebGL scene (graphics acceleration turned off, no GPU, remote desktops). The frames come from the
 * real scene (src/scripts/body-explorer/scene.ts, `?bx-capture` mode), so they match the live 3D.
 *
 *   1. npm run dev                              (astro dev, http://localhost:4321)
 *   2. node scripts/capture-body-turntable.mjs
 *
 * Rendering uses a headless Chromium (Edge or Chrome; set BROWSER=path to choose) with software WebGL,
 * so no GPU is needed and the pixels are the same on any machine. Rendered PNGs are cached in
 * node_modules/.cache/body-turntable; `--build-only` rebuilds the outputs from that cache.
 *
 * The body is rendered in layers, all on black so the page can add them up ('lighter'), exactly
 * like the scene's additive blending: the whole body at its resting brightness, then every body
 * system alone. The page dims the whole body and adds a system's layer on top to light it up. Small
 * systems are rendered sharper, because the page zooms in on them.
 *
 * Outputs (the hash in the names changes whenever the pixels do, so browsers never mix versions):
 *   public/images/body/turntable-body-<hash>.webp      the whole body, every turn, in one sprite sheet
 *   public/images/body/turntable-<system>-<hash>.webp  one body system alone, every turn
 *   public/images/body/turntable-base-<hash>.webp      projector platform and light beam (they do not turn)
 *   public/images/body/turntable-ids-<hash>.png        which body system is under each point, per turn
 *   src/scripts/body-explorer/turntable-data.json      sheet layouts, zoom levels and per-turn positions
 *
 * Options (environment variables): FRAMES (default 36), QUALITY (WebP quality, default 80), URL (page
 * to capture from).
 */
import { spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import sharp from 'sharp';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const CACHE = path.join(ROOT, 'node_modules', '.cache', 'body-turntable');
const OUT_IMG = path.join(ROOT, 'public', 'images', 'body');
const OUT_JSON = path.join(ROOT, 'src', 'scripts', 'body-explorer', 'turntable-data.json');

const FRAMES = Number(process.env.FRAMES || 36);
const QUALITY = Number(process.env.QUALITY || 80);
// localhost rather than 127.0.0.1: `astro dev` may listen on either loopback address, and the
// browser tries both.
const URL_ = process.env.URL || 'http://localhost:4321/sara-medical-center/ar/?bx-capture';
const ASPECT = 0.75; // width / height of a full frame; its height maps to the stage height on the page
const SS = 2; // rendered at twice the output size and scaled down, which smooths the hologram's fine lines
const PAD = 4; // px of black kept around the cropped content, in output pixels
const PROBE_H = 480; // full-frame height of the quick pass that finds where each layer has content
// Which body system is under each point, per turn (rendered at IDS_SS times this size, then reduced).
const IDS_W = 180;
const IDS_H = 240;
const IDS_SS = 2;
const SKIN_ID = 7;

/**
 * Layers, in the system order of src/scripts/body-explorer/systems.ts. `out` is the full-frame height
 * of the output in pixels; `zoom` is how far the page zooms in when the system is chosen. A system
 * seen up close is rendered larger so it stays sharp (only its own small area is stored).
 */
const SYSTEM_LAYERS = [
  { key: 'heart', out: 2000, zoom: 2.4 },
  { key: 'circulation', out: 820, zoom: 1 },
  { key: 'lungs', out: 1600, zoom: 1.9 },
  { key: 'nervous', out: 820, zoom: 1.45 },
  { key: 'skeleton', out: 820, zoom: 1 },
  { key: 'digestive', out: 1400, zoom: 1.7 },
];
const LAYERS = [{ key: 'body', layer: 'composite', out: 820 }, ...SYSTEM_LAYERS.map((l, i) => ({ ...l, layer: i }))];
const BASE_OUT = 820;

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const pad3 = (i) => String(i).padStart(3, '0');
const outSize = (out) => ({ w: Math.round(out * ASPECT), h: out });

/* ------------------------------------------------------------------ browser (minimal CDP client) */

function findBrowser() {
  const candidates = [
    process.env.BROWSER,
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge',
    '/usr/bin/google-chrome',
    '/usr/bin/chromium',
    '/usr/bin/microsoft-edge',
  ].filter(Boolean);
  const found = candidates.find((p) => fs.existsSync(p));
  if (!found) throw new Error('No Chromium browser found. Set BROWSER=/path/to/chrome');
  return found;
}

async function launchBrowser() {
  const port = 9400 + Math.floor(Math.random() * 400);
  const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'bx-capture-'));
  const proc = spawn(
    findBrowser(),
    [
      '--headless=new',
      `--remote-debugging-port=${port}`,
      `--user-data-dir=${profile}`,
      '--window-size=1280,900',
      '--no-first-run',
      '--no-default-browser-check',
      '--disable-extensions',
      '--hide-scrollbars',
      '--mute-audio',
      '--use-angle=swiftshader',
      '--enable-unsafe-swiftshader',
      'about:blank',
    ],
    { stdio: 'ignore' },
  );
  for (let i = 0; i < 150; i++) {
    try {
      const r = await fetch(`http://127.0.0.1:${port}/json/version`);
      if (r.ok) return { proc, port, profile, browserWs: (await r.json()).webSocketDebuggerUrl };
    } catch {
      /* not up yet */
    }
    await sleep(200);
  }
  proc.kill();
  throw new Error('The browser did not start');
}

async function connect(wsUrl) {
  const ws = new WebSocket(wsUrl);
  await new Promise((resolve, reject) => {
    ws.addEventListener('open', resolve, { once: true });
    ws.addEventListener('error', reject, { once: true });
  });
  let id = 0;
  const pending = new Map();
  const listeners = [];
  ws.addEventListener('message', (event) => {
    const msg = JSON.parse(String(event.data));
    if (msg.id && pending.has(msg.id)) {
      const { resolve, reject } = pending.get(msg.id);
      pending.delete(msg.id);
      if (msg.error) reject(new Error(JSON.stringify(msg.error)));
      else resolve(msg.result);
    } else if (msg.method) {
      listeners.forEach((fn) => fn(msg.method, msg.params));
    }
  });
  const send = (method, params = {}) =>
    new Promise((resolve, reject) => {
      const n = ++id;
      pending.set(n, { resolve, reject });
      ws.send(JSON.stringify({ id: n, method, params }));
    });
  const evaluate = async (expression) => {
    const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (r.exceptionDetails) throw new Error(`In page: ${JSON.stringify(r.exceptionDetails).slice(0, 600)}`);
    return r.result.value;
  };
  return { ws, send, evaluate, onEvent: (fn) => listeners.push(fn) };
}

/* ------------------------------------------------------------------ helpers */

/** Bounding box (pixels) of everything brighter than black in a PNG buffer or file, or null if empty. */
async function contentBox(input) {
  const { data, info } = await sharp(input).removeAlpha().raw().toBuffer({ resolveWithObject: true });
  let x0 = Infinity;
  let y0 = Infinity;
  let x1 = -Infinity;
  let y1 = -Infinity;
  for (let y = 0; y < info.height; y++) {
    for (let x = 0; x < info.width; x++) {
      const i = (y * info.width + x) * 3;
      if (data[i] > 2 || data[i + 1] > 2 || data[i + 2] > 2) {
        if (x < x0) x0 = x;
        if (x > x1) x1 = x;
        if (y < y0) y0 = y;
        if (y > y1) y1 = y;
      }
    }
  }
  return x1 < 0 ? null : { x0, y0, x1, y1, w: info.width, h: info.height };
}

/** Output-pixel crop (whole pixels, padded, inside the frame) around a box given in fractions of the frame. */
function cropFor(box, out) {
  const { w, h } = outSize(out);
  const x = Math.max(0, Math.floor(box.fx0 * w) - PAD);
  const y = Math.max(0, Math.floor(box.fy0 * h) - PAD);
  const x1 = Math.min(w, Math.ceil(box.fx1 * w) + PAD);
  const y1 = Math.min(h, Math.ceil(box.fy1 * h) + PAD);
  return { x, y, w: x1 - x, h: y1 - y, fullW: w, fullH: h };
}

/* ------------------------------------------------------------------ capture */

async function capture() {
  const browser = await launchBrowser();
  try {
    const target = await (await fetch(`http://127.0.0.1:${browser.port}/json/new?about:blank`, { method: 'PUT' })).json();
    const page = await connect(target.webSocketDebuggerUrl);
    page.onEvent((method, params) => {
      if (method === 'Runtime.exceptionThrown') console.error('page error:', params.exceptionDetails?.exception?.description);
    });
    await page.send('Page.enable');
    await page.send('Runtime.enable');
    // Stay on the requested language (the site redirects first-time visitors to their browser language).
    await page.send('Page.addScriptToEvaluateOnNewDocument', {
      source: "try { sessionStorage.setItem('langSwitchHandled', '1'); } catch (e) {}",
    });
    await page.send('Page.navigate', { url: URL_ });
    // The scene is lazy: bring the stage into view, then wait for the capture hook.
    let ready = false;
    for (let i = 0; i < 240 && !ready; i++) {
      await sleep(250);
      ready = await page
        .evaluate(
          `(() => { const s = document.querySelector('[data-bx-stage]'); if (s) s.scrollIntoView({ block: 'center' }); return typeof window.__bxCapture === 'object'; })()`,
        )
        .catch(() => false);
    }
    if (!ready) throw new Error(`No capture hook at ${URL_}. Is "astro dev" running, and does the URL end in ?bx-capture?`);

    fs.rmSync(CACHE, { recursive: true, force: true });
    fs.mkdirSync(CACHE, { recursive: true });
    const meta = await page.evaluate('window.__bxCapture.meta()');
    const yawOf = (i) => (i / FRAMES) * Math.PI * 2;
    const render = (yaw, w, h, layer, crop) =>
      page.evaluate(
        `window.__bxCapture.frame(${yaw}, ${w}, ${h}, ${JSON.stringify(layer)}${crop ? `, ${JSON.stringify(crop)}` : ''})`,
      );
    const png = (r) => Buffer.from(r.png.split(',')[1], 'base64');

    // 1. Where each layer has content over the whole turn, from a quick low-resolution pass.
    const probeW = Math.round(PROBE_H * ASPECT);
    const boxes = {};
    for (const l of LAYERS) {
      let box = null;
      for (let i = 0; i < FRAMES; i++) {
        const b = await contentBox(png(await render(yawOf(i), probeW, PROBE_H, l.layer)));
        if (!b) continue;
        const f = { fx0: b.x0 / b.w, fy0: b.y0 / b.h, fx1: (b.x1 + 1) / b.w, fy1: (b.y1 + 1) / b.h };
        box = box
          ? { fx0: Math.min(box.fx0, f.fx0), fy0: Math.min(box.fy0, f.fy0), fx1: Math.max(box.fx1, f.fx1), fy1: Math.max(box.fy1, f.fy1) }
          : f;
      }
      if (!box) throw new Error(`Layer ${l.key} is empty`);
      // A low-resolution pixel can hide a sliver of content: widen by one probe pixel each way.
      boxes[l.key] = { fx0: box.fx0 - 1 / probeW, fy0: box.fy0 - 1 / PROBE_H, fx1: box.fx1 + 1 / probeW, fy1: box.fy1 + 1 / PROBE_H };
      process.stdout.write(`\rprobed ${l.key}          `);
    }
    process.stdout.write('\n');

    // 2. Each layer, every turn, cropped to its content and rendered at twice the output size.
    const crops = {};
    let hotspots = [];
    let targets = [];
    for (const l of LAYERS) {
      const c = cropFor(boxes[l.key], l.out);
      crops[l.key] = c;
      for (let i = 0; i < FRAMES; i++) {
        const r = await render(yawOf(i), c.fullW * SS, c.fullH * SS, l.layer, [c.x * SS, c.y * SS, c.w * SS, c.h * SS]);
        fs.writeFileSync(path.join(CACHE, `${l.key}-${pad3(i)}.png`), png(r));
        if (l.layer === 'composite') {
          hotspots.push(r.hotspots);
          targets.push(r.targets);
        }
        process.stdout.write(`\rrendered ${l.key} ${i + 1}/${FRAMES}          `);
      }
    }
    process.stdout.write('\n');

    // 3. The projector platform (one still frame).
    const base = outSize(BASE_OUT);
    fs.writeFileSync(path.join(CACHE, 'base.png'), png(await render(0, base.w * SS, base.h * SS, 'base')));

    // 4. Which system is under each point, per turn.
    const masks = [];
    for (let i = 0; i < FRAMES; i++) {
      masks.push((await render(yawOf(i), IDS_W * IDS_SS, IDS_H * IDS_SS, 'ids')).mask);
      process.stdout.write(`\rrendered ids ${i + 1}/${FRAMES}          `);
    }
    process.stdout.write('\n');
    fs.writeFileSync(path.join(CACHE, 'ids.json'), JSON.stringify(masks));
    fs.writeFileSync(path.join(CACHE, 'meta.json'), JSON.stringify({ frames: FRAMES, ss: SS, crops, hotspots, targets, ...meta }));
    await page.send('Browser.close').catch(() => {});
  } finally {
    await sleep(500);
    browser.proc.kill();
    try {
      fs.rmSync(browser.profile, { recursive: true, force: true });
    } catch {
      /* the browser may still hold a lock on Windows */
    }
  }
}

/* ------------------------------------------------------------------ build */

const round = (v, d = 4) => Number(v.toFixed(d));
const webp = (img) => img.webp({ quality: QUALITY, effort: 6, smartSubsample: true }).toBuffer();

/** All turns of one layer in a sprite sheet, as square as possible (no side near WebP's 16383 limit). */
async function buildSheet(key, crop, count, ss) {
  const cols = Math.max(1, Math.round(Math.sqrt((count * crop.h) / crop.w)));
  const rows = Math.ceil(count / cols);
  const tiles = await Promise.all(
    Array.from({ length: count }, (_, i) =>
      sharp(path.join(CACHE, `${key}-${pad3(i)}.png`))
        .removeAlpha()
        .resize(crop.w, crop.h, { kernel: 'lanczos3' })
        .raw()
        .toBuffer(),
    ),
  );
  if (ss !== SS) throw new Error('Cached frames were rendered at another scale; capture again.');
  const sheet = await webp(
    sharp({ create: { width: cols * crop.w, height: rows * crop.h, channels: 3, background: '#000000' } }).composite(
      tiles.map((input, i) => ({
        input,
        raw: { width: crop.w, height: crop.h, channels: 3 },
        left: (i % cols) * crop.w,
        top: Math.floor(i / cols) * crop.h,
      })),
    ),
  );
  return { sheet, cols, rows };
}

/**
 * Id maps, reduced from IDS_SS x IDS_SS blocks: the body system covering most of a block wins, then
 * the skin, else nothing. Grey level 28 * (id + 1), 0 where empty, all turns in one sheet.
 */
async function buildIds(masks) {
  const count = masks.length;
  const cols = Math.ceil(Math.sqrt(count));
  const rows = Math.ceil(count / cols);
  const W = IDS_W * IDS_SS;
  const pixels = Buffer.alloc(cols * IDS_W * rows * IDS_H);
  masks.forEach((mask, i) => {
    if (mask.length !== W * IDS_H * IDS_SS) throw new Error('Cached id maps have another size; capture again.');
    const ox = (i % cols) * IDS_W;
    const oy = Math.floor(i / cols) * IDS_H;
    for (let y = 0; y < IDS_H; y++) {
      for (let x = 0; x < IDS_W; x++) {
        const votes = new Map();
        let skin = false;
        for (let dy = 0; dy < IDS_SS; dy++) {
          for (let dx = 0; dx < IDS_SS; dx++) {
            const c = mask[(y * IDS_SS + dy) * W + x * IDS_SS + dx];
            if (c === '.') continue;
            const id = Number(c);
            if (id === SKIN_ID) skin = true;
            else votes.set(id, (votes.get(id) ?? 0) + 1);
          }
        }
        let id = skin ? SKIN_ID : -1;
        let best = 0;
        for (const [k, n] of votes) if (n > best) [id, best] = [k, n];
        if (id >= 0) pixels[(oy + y) * cols * IDS_W + ox + x] = 28 * (id + 1);
      }
    }
  });
  const png = await sharp(pixels, { raw: { width: cols * IDS_W, height: rows * IDS_H, channels: 1 } })
    .png({ compressionLevel: 9, palette: true, colours: 16, dither: 0 })
    .toBuffer();
  return { png, cols };
}

async function build() {
  const meta = JSON.parse(fs.readFileSync(path.join(CACHE, 'meta.json'), 'utf8'));
  const count = meta.frames;
  const outputs = {};
  const sheets = {};
  for (const l of LAYERS) {
    const crop = meta.crops[l.key];
    const { sheet, cols, rows } = await buildSheet(l.key, crop, count, meta.ss);
    outputs[l.key] = { buffer: sheet, ext: 'webp' };
    sheets[l.key] = {
      cols,
      rows,
      // Where the tiles go, in fractions of the full frame (whose height is the stage height).
      rect: [round(crop.x / crop.fullW, 5), round(crop.y / crop.fullH, 5), round(crop.w / crop.fullW, 5), round(crop.h / crop.fullH, 5)],
      tile: [crop.w, crop.h],
    };
  }

  const baseBox = await contentBox(path.join(CACHE, 'base.png'));
  const baseCrop = cropFor({ fx0: baseBox.x0 / baseBox.w, fy0: baseBox.y0 / baseBox.h, fx1: (baseBox.x1 + 1) / baseBox.w, fy1: (baseBox.y1 + 1) / baseBox.h }, BASE_OUT);
  outputs.base = {
    buffer: await webp(
      sharp(path.join(CACHE, 'base.png'))
        .removeAlpha()
        .resize(baseCrop.fullW, baseCrop.fullH, { kernel: 'lanczos3' })
        .extract({ left: baseCrop.x, top: baseCrop.y, width: baseCrop.w, height: baseCrop.h }),
    ),
    ext: 'webp',
  };

  const ids = await buildIds(JSON.parse(fs.readFileSync(path.join(CACHE, 'ids.json'), 'utf8')));
  outputs.ids = { buffer: ids.png, ext: 'png' };

  const hash = createHash('sha1');
  for (const key of Object.keys(outputs).sort()) hash.update(key).update(outputs[key].buffer);
  const tag = hash.digest('hex').slice(0, 8);
  fs.mkdirSync(OUT_IMG, { recursive: true });
  for (const old of fs.readdirSync(OUT_IMG)) {
    if (/^turntable(-[a-z]+)?-[0-9a-f]{8}\.(webp|png)$/.test(old)) fs.rmSync(path.join(OUT_IMG, old));
  }
  const src = {};
  for (const [key, o] of Object.entries(outputs)) {
    const name = `turntable-${key}-${tag}.${o.ext}`;
    fs.writeFileSync(path.join(OUT_IMG, name), o.buffer);
    src[key] = `images/body/${name}`;
  }

  const data = {
    note: 'Generated by scripts/capture-body-turntable.mjs. Do not edit by hand.',
    aspect: ASPECT,
    count,
    body: { src: src.body, ...sheets.body },
    // One per body system, in the order of systems.ts; `zoom` is how far the page zooms in on it.
    layers: SYSTEM_LAYERS.map((l) => ({ src: src[l.key], ...sheets[l.key], zoom: l.zoom })),
    base: { src: src.base, rect: [round(baseCrop.x / baseCrop.fullW, 5), round(baseCrop.y / baseCrop.fullH, 5), round(baseCrop.w / baseCrop.fullW, 5), round(baseCrop.h / baseCrop.fullH, 5)] },
    // Whole-frame id maps on a grid of `cols` turns: grey 28 * (id + 1), id 7 is the skin, 0 = nothing.
    ids: { src: src.ids, cols: ids.cols, w: IDS_W, h: IDS_H },
    views: meta.views,
    // Per turn: [x, y, facing] of each system's hotspot, and [x, y] of the point each system's view centres on.
    hotspots: meta.hotspots.map((f) => f.map(([x, y, facing]) => [round(x), round(y), round(facing, 3)])),
    targets: meta.targets.map((f) => f.map(([x, y]) => [round(x), round(y)])),
  };
  fs.writeFileSync(OUT_JSON, `${JSON.stringify(data)}\n`);

  const kb = (b) => `${(b.length / 1024).toFixed(0)} KB`;
  for (const l of LAYERS) {
    const s = sheets[l.key];
    console.log(`${l.key.padEnd(12)} tile ${s.tile[0]}x${s.tile[1]}, sheet ${s.cols}x${s.rows} = ${s.cols * s.tile[0]}x${s.rows * s.tile[1]}, ${kb(outputs[l.key].buffer)}`);
  }
  console.log(`base         ${baseCrop.w}x${baseCrop.h}, ${kb(outputs.base.buffer)}; ids ${kb(outputs.ids.buffer)}`);
  const total = Object.values(outputs).reduce((n, o) => n + o.buffer.length, 0);
  console.log(`total ${kb({ length: total })}; wrote ${path.relative(ROOT, OUT_IMG)}/turntable-*-${tag}.*, ${path.relative(ROOT, OUT_JSON)}`);
}

if (!process.argv.includes('--build-only')) await capture();
await build();
