/**
 * Pre-rendered stand-in for the live hologram (scene.ts), for browsers that cannot run it: graphics
 * acceleration switched off, no GPU, remote desktops, WebGL blocked by policy.
 *
 * The images come from the real scene (scripts/capture-body-turntable.mjs), all rendered on black: the
 * whole body at evenly spaced turns, every body system alone on the same turns, and the projector
 * platform. A 2D canvas adds them up ('lighter') over a copy of the stage background, which is exactly
 * what the scene's additive blending does. Choosing a system dims the whole body and adds that
 * system's layer on top, following the same brightness rules as the live scene (systems.ts), so the
 * two light the body alike. Neighbouring turns crossfade while the body moves; the heart beats, the
 * lungs breathe and, while the heart or the blood circulation is chosen, a pulse runs out from the
 * heart through the vessels. Taps read the system under the pointer from a small per-turn id map.
 * Same interface as createBodyScene, so BodyExplorer.astro treats both alike. No WebGL and no three.js.
 */
import type { BodyScene, BodySceneOptions } from './scene';
import {
  breathing,
  CIRCULATION,
  GROUP_COUNT,
  heartbeat,
  HEART,
  levelFor,
  linkedTo,
  LUNGS,
  REST_LEVELS,
  separateHotspots,
  SKIN,
  SYSTEM_COUNT,
  type HotspotSpot,
} from './systems';
import data from './turntable-data.json';

interface Sheet {
  src: string;
  cols: number;
  rows: number;
  /** where the tiles go: [x, y, width, height] in fractions of the full frame */
  rect: number[];
  /** size of one tile in the sheet, pixels */
  tile: number[];
}

const TAU = Math.PI * 2;
const ROTATE_SPEED = 0.0085; // radians per dragged pixel, as in scene.ts
const STEP = TAU / data.count;
const PICK_RADIUS = 6; // a system this close to the pointer (css px) counts as hit, as in scene.ts
/** The heartbeat and pulses look smooth at 30 frames a second; no need to repaint more often. */
const AMBIENT_INTERVAL = 1000 / 30;
/**
 * Turning and zooming repaint once 0.6 of this (10 ms) has passed since the last paint: on every display
 * frame up to 90 Hz, on every 2nd or 3rd frame on faster screens, so 60 to 90 times a second.
 */
const MOTION_INTERVAL = 1000 / 60;
/** System layers kept decoded at once (a full-body layer takes about 30 MB of memory). */
const MAX_LAYERS = 4;
const LAYERS: Sheet[] = data.layers;
const ZOOM: number[] = data.layers.map((l) => l.zoom);

const damp = (lambda: number, dt: number) => 1 - Math.exp(-lambda * dt);
const mod = (a: number, n: number) => ((a % n) + n) % n;
const wrapPi = (a: number) => mod(a + Math.PI, TAU) - Math.PI;

function loadImage(src: string): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const img = new Image();
    img.decoding = 'async';
    img.onload = () => {
      // Decode before the first draw so a sheet does not stall the frame it first appears in.
      const ready = typeof img.decode === 'function' ? img.decode().catch(() => undefined) : Promise.resolve();
      ready.then(() => resolve(img));
    };
    img.onerror = () => reject(new Error(`Could not load ${src}`));
    img.src = src;
  });
}

/** Stage background, matching the CSS of .bx-stage plus the faint grid of the live scene's backdrop. */
function paintBackground(ctx: CanvasRenderingContext2D, w: number, h: number, dpr: number) {
  const linear = ctx.createLinearGradient(0, 0, 0, h);
  linear.addColorStop(0, '#0f1c36');
  linear.addColorStop(1, '#091224');
  ctx.fillStyle = linear;
  ctx.fillRect(0, 0, w, h);

  // radial-gradient(60% 48% at 50% 44%, rgb(63 181 181 / 0.2), transparent 72%)
  ctx.save();
  ctx.translate(w * 0.5, h * 0.44);
  ctx.scale(w * 0.6, h * 0.48);
  const glow = ctx.createRadialGradient(0, 0, 0, 0, 0, 1);
  glow.addColorStop(0, 'rgba(63, 181, 181, 0.2)');
  glow.addColorStop(0.72, 'rgba(63, 181, 181, 0)');
  ctx.fillStyle = glow;
  ctx.fillRect(-1, -1, 2, 2);
  ctx.restore();

  // Grid every 34 px, brighter in the middle (the scene's vignette), counted from the bottom like
  // gl_FragCoord so the lines sit where the live backdrop draws them.
  ctx.save();
  ctx.globalCompositeOperation = 'lighter';
  const vignette = ctx.createRadialGradient(w / 2, h / 2, 0, w / 2, h / 2, h * 0.85);
  [
    [0, 0.045],
    [0.235, 0.045],
    [0.4265, 0.0401],
    [0.6176, 0.0293],
    [0.8088, 0.0184],
    [1, 0.0135],
  ].forEach(([at, alpha]) => vignette.addColorStop(at, `rgba(63, 181, 181, ${alpha})`));
  ctx.fillStyle = vignette;
  const line = 1 / dpr; // one device pixel, split over two like the shader's antialiased line
  for (let x = 34; x < w; x += 34) ctx.fillRect(x - line / 2, 0, line, h);
  for (let y = h - 34; y > 0; y -= 34) ctx.fillRect(0, y - line / 2, w, line);
  ctx.restore();
}

export async function createTurntable(opts: BodySceneOptions): Promise<BodyScene> {
  const { stage, canvasHost, reducedMotion } = opts;
  const root = import.meta.env.BASE_URL.replace(/\/$/, '');
  const [body, platform] = await Promise.all([loadImage(`${root}/${data.body.src}`), loadImage(`${root}/${data.base.src}`)]);

  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d', { alpha: false });
  const bg = document.createElement('canvas');
  const bgCtx = bg.getContext('2d', { alpha: false });
  // The resting picture without what moves on its own (heartbeat, breathing, pulses), kept while
  // the body stands still so those frames only copy it and add the moving parts. Without graphics
  // acceleration every pixel is drawn by the processor, so this keeps the idle cost low.
  const still = document.createElement('canvas');
  const stillCtx = still.getContext('2d', { alpha: false });
  if (!ctx || !bgCtx || !stillCtx) throw new Error('2D canvas unavailable');
  let stillValid = false;
  canvasHost.appendChild(canvas);
  // For the pulse through the vessels, sized on first use: a scratch canvas, and the vessels as
  // drawn on screen, kept like the still picture.
  let fx: HTMLCanvasElement | null = null;
  let fxCtx: CanvasRenderingContext2D | null = null;
  let vessels: HTMLCanvasElement | null = null;
  let vesselsCtx: CanvasRenderingContext2D | null = null;
  let vesselsValid = false;
  /** Something the kept pictures show has changed. */
  const invalidate = () => {
    stillValid = false;
    vesselsValid = false;
  };

  const hotspotEls = new Map<number, HTMLElement>();
  opts.hotspots.forEach((el) => hotspotEls.set(Number(el.dataset.system), el));
  const hotspotState = new Map<number, { transform: string; hidden: boolean; flip: boolean; hover: boolean }>();

  /* ---------------------------------------------------------------- state */

  let width = 1;
  let height = 1;
  let dpr = 1;
  let yaw = reducedMotion ? 0 : -0.5;
  let yawTarget = 0;
  let yawVelocity = 0;
  // Starts slightly zoomed out and settles, like the live intro.
  let zoom = reducedMotion ? 1 : 1 / 1.12;
  let zoomGoal = 1;
  const focus = { x: 0.5, y: 0.5 }; // point of the frame (fractions) shown at the stage centre
  let selected: number | null = null;
  let canvasHover: number | null = null;
  let externalHover: number | null = null;
  /** A hover change on the body that the points do not show yet (see setCanvasHover). */
  let hotspotsStale = false;
  let dragging = false;
  let dragMoved = false;
  let draggedOnce = false;
  let pointerId = -1;
  let downX = 0;
  let downY = 0;
  let lastX = 0;
  let lastMoveTime = 0;
  let running = false;
  let lastFrame = 0;
  let lastPaint = 0;
  let animTime = 0;
  const started = performance.now();
  let introDone = reducedMotion;
  let inView = true;
  let disposed = false;
  let idsMap: Uint8Array | null = null;

  // Brightness of each group (systems.ts), eased towards its target as in the live scene.
  const levels = REST_LEVELS.slice();
  const levelTargets = REST_LEVELS.slice();
  // Strength of the pulse through the vessels: on while the heart or the blood circulation is chosen.
  let pulse = 0;

  const layerImages: Array<HTMLImageElement | null> = Array(SYSTEM_COUNT).fill(null);
  const layerLoading = new Set<number>();
  const layerUsed: number[] = Array(SYSTEM_COUNT).fill(0);

  /** Frames either side of a yaw and how far it sits between them. */
  function framesAt(y: number) {
    const f = mod(Math.round((y / STEP) * 1e5) / 1e5, data.count);
    const i0 = Math.floor(f) % data.count;
    return { i0, i1: (i0 + 1) % data.count, t: f - Math.floor(f) };
  }

  /** The full frame (whose height is the stage height) centred in the stage, as in the live view. */
  function frameBox() {
    const w = height * data.aspect;
    return { x: (width - w) / 2, w, h: height };
  }

  /** Zoom as a transform from un-zoomed stage pixels: p' = s * p + t. */
  function view() {
    const box = frameBox();
    const fx0 = box.x + focus.x * box.w;
    const fy0 = focus.y * box.h;
    return { s: zoom, tx: width / 2 - zoom * fx0, ty: height / 2 - zoom * fy0 };
  }

  /** A per-turn point (fractions of the frame) at the current yaw, in un-zoomed stage pixels. */
  function pointAt(perFrame: number[][][], index: number) {
    const { i0, i1, t } = framesAt(yaw);
    const a = perFrame[i0][index];
    const b = perFrame[i1][index];
    const box = frameBox();
    return { x: box.x + (a[0] + (b[0] - a[0]) * t) * box.w, y: (a[1] + (b[1] - a[1]) * t) * box.h };
  }

  function focusGoal(): { x: number; y: number } {
    if (selected === null) return { x: 0.5, y: 0.5 };
    const { i0, i1, t } = framesAt(yaw);
    const a = data.targets[i0][selected];
    const b = data.targets[i1][selected];
    return { x: a[0] + (b[0] - a[0]) * t, y: a[1] + (b[1] - a[1]) * t };
  }

  /* ---------------------------------------------------------------- layers */

  /** Loads a system's layer if needed; until it arrives the system is drawn as if not highlighted. */
  function ensureLayer(system: number | null) {
    if (system === null || system < 0 || system >= SYSTEM_COUNT) return;
    layerUsed[system] = performance.now();
    if (layerImages[system] || layerLoading.has(system)) return;
    layerLoading.add(system);
    loadImage(`${root}/${LAYERS[system].src}`)
      .then((img) => {
        layerLoading.delete(system);
        if (disposed) return;
        layerImages[system] = img;
        invalidate();
        evictLayers();
        updateLevelTargets();
        wake();
      })
      .catch(() => {
        layerLoading.delete(system);
      });
  }

  function layerNeeded(system: number): boolean {
    const hovered = canvasHover ?? externalHover;
    return (
      system === HEART ||
      system === selected ||
      system === linkedTo(selected) ||
      system === hovered ||
      levels[system] - compositeAlpha() * REST_LEVELS[system] > 0.004
    );
  }

  /** Lets go of the least recently used layers that are not on screen, so memory stays bounded. */
  function evictLayers() {
    for (;;) {
      const loaded = layerImages.map((img, i) => (img ? i : -1)).filter((i) => i >= 0);
      if (loaded.length <= MAX_LAYERS) return;
      const spare = loaded.filter((i) => !layerNeeded(i)).sort((a, b) => layerUsed[a] - layerUsed[b]);
      if (!spare.length) return;
      layerImages[spare[0]] = null;
      invalidate();
    }
  }

  function updateLevelTargets() {
    // A system lights up once its layer is here; before that the body is not dimmed for it.
    const sel = selected !== null && layerImages[selected] ? selected : null;
    const hovered = canvasHover ?? externalHover;
    const hov = hovered !== null && layerImages[hovered] ? hovered : null;
    for (let g = 0; g < GROUP_COUNT; g++) levelTargets[g] = levelFor(g, sel, hov);
    // Without its layer a system only shows through the whole-body image, at the body's share of its
    // resting brightness. Aim for exactly that, so it eases on from there when its layer arrives
    // (the vessels while the heart is chosen) instead of jumping.
    const share = levelTargets[SKIN] / REST_LEVELS[SKIN];
    for (let s = 0; s < SYSTEM_COUNT; s++) if (!layerImages[s]) levelTargets[s] = share * REST_LEVELS[s];
  }

  /** The whole-body image is drawn at the skin's share of its resting brightness; layers add the rest. */
  function compositeAlpha(): number {
    return levels[SKIN] / REST_LEVELS[SKIN];
  }

  /* ---------------------------------------------------------------- drawing */

  /** Draws `alpha` times a sheet's tile for the current yaw, crossfading neighbouring turns. */
  function drawSheet(c: CanvasRenderingContext2D, sheet: Sheet, img: HTMLImageElement, alpha: number) {
    if (alpha < 0.004) return;
    const { i0, i1, t } = framesAt(yaw);
    const box = frameBox();
    const [rx, ry, rw, rh] = sheet.rect;
    const [tw, th] = sheet.tile;
    const dx = box.x + rx * box.w;
    const dy = ry * box.h;
    const dw = rw * box.w;
    const dh = rh * box.h;
    const one = (i: number, a: number) => {
      // 'lighter' cannot draw brighter than alpha 1 in one go, so stronger layers are drawn twice.
      for (let left = a; left > 0.004; left -= 1) {
        c.globalAlpha = Math.min(left, 1);
        c.drawImage(img, (i % sheet.cols) * tw, Math.floor(i / sheet.cols) * th, tw, th, dx, dy, dw, dh);
      }
    };
    one(i0, alpha * (1 - t));
    one(i1, alpha * t);
  }

  /** Draws a layer once more, scaled about a point (the heartbeat and breathing). */
  function drawSwelling(system: number, alpha: number, sx: number, sy: number) {
    const img = layerImages[system];
    if (!img || alpha < 0.004) return;
    const c = pointAt(data.targets, system);
    ctx!.save();
    ctx!.translate(c.x, c.y);
    ctx!.scale(sx, sy);
    ctx!.translate(-c.x, -c.y);
    drawSheet(ctx!, LAYERS[system], img, alpha);
    ctx!.restore();
  }

  /**
   * A pulse leaving the heart with each beat and running out through the blood vessels: the
   * circulation layer seen through expanding rings centred on the heart. All the work is clipped to
   * the thin rings, and while the body rests the vessels are drawn once and kept, so a frame costs
   * little even without graphics acceleration.
   */
  function drawPulse(v: { s: number; tx: number; ty: number }, settled: boolean) {
    const img = layerImages[CIRCULATION];
    if (!img || pulse < 0.01) return;
    if (!fx || !vessels || fx.width !== canvas.width || fx.height !== canvas.height) {
      fx = fx ?? document.createElement('canvas');
      vessels = vessels ?? document.createElement('canvas');
      fx.width = vessels.width = canvas.width;
      fx.height = vessels.height = canvas.height;
      fxCtx = fx.getContext('2d');
      vesselsCtx = vessels.getContext('2d');
      vesselsValid = false;
    }
    if (!fxCtx || !vesselsCtx) return;
    const box = frameBox();
    const sheet = LAYERS[CIRCULATION];
    const [rx, ry, rw, rh] = sheet.rect;
    const area = { x: box.x + rx * box.w, y: ry * box.h, w: rw * box.w, h: rh * box.h };
    // The canvas pixels the vessels can cover.
    const x0 = Math.max(0, Math.floor(dpr * (v.s * area.x + v.tx)));
    const y0 = Math.max(0, Math.floor(dpr * (v.s * area.y + v.ty)));
    const x1 = Math.min(canvas.width, Math.ceil(dpr * (v.s * (area.x + area.w) + v.tx)));
    const y1 = Math.min(canvas.height, Math.ceil(dpr * (v.s * (area.y + area.h) + v.ty)));
    if (x1 <= x0 || y1 <= y0) return;
    const w = x1 - x0;
    const h = y1 - y0;
    const toCanvas = (c: CanvasRenderingContext2D) => c.setTransform(dpr * v.s, 0, 0, dpr * v.s, dpr * v.tx, dpr * v.ty);

    // Turns are crossfaded by adding them up ('lighter'), as on the main canvas; on a cleared canvas
    // that gives exactly (1 - t) of one turn plus t of the next.
    if (settled && !vesselsValid) {
      vesselsCtx.setTransform(1, 0, 0, 1, 0, 0);
      vesselsCtx.globalAlpha = 1;
      vesselsCtx.clearRect(0, 0, vessels.width, vessels.height);
      vesselsCtx.globalCompositeOperation = 'lighter';
      toCanvas(vesselsCtx);
      drawSheet(vesselsCtx, sheet, img, 1);
      vesselsCtx.globalAlpha = 1;
      vesselsValid = true;
    }

    // The rings: a sharp front and a fading tail, weaker as they travel.
    const heart = pointAt(data.targets, HEART);
    const reach = box.h * 0.78; // heart to toes
    const speed = box.h * 0.42; // per second
    const beatsPerSecond = 1.15; // as heartbeat() in systems.ts
    const spacing = speed / beatsPerSecond;
    const phase = mod(animTime * beatsPerSecond - 0.08, 1);
    const tail = box.h * 0.07;
    const front = box.h * 0.008;
    const pad = 1 / (dpr * v.s); // a pixel of margin; the profile is zero at both edges anyway
    const ring = fxCtx.createRadialGradient(heart.x, heart.y, 0, heart.x, heart.y, reach);
    const rings = new Path2D();
    const stops: Array<[number, number]> = [];
    for (let k = 0; ; k++) {
      const r = (phase + k) * spacing;
      if (r - tail > reach) break;
      const strength = Math.max(0, 1 - r / reach);
      stops.push([r - tail, 0], [r, strength], [r + front, 0]);
      const outer = Math.min(r + front, reach) + pad;
      const inner = r - tail - pad;
      rings.moveTo(heart.x + outer, heart.y);
      rings.arc(heart.x, heart.y, outer, 0, TAU);
      if (inner > 0) {
        rings.moveTo(heart.x + inner, heart.y);
        rings.arc(heart.x, heart.y, inner, 0, TAU, true);
      }
    }
    // Rubs out all but the profile: 'destination-out' keeps (1 - alpha) of what is there.
    let last = -1;
    for (const [r, a] of stops) {
      const at = Math.min(Math.max(r / reach, 0), 1);
      if (at <= last) continue;
      ring.addColorStop(at, `rgba(0, 0, 0, ${(1 - a).toFixed(3)})`);
      last = at;
    }

    // Clipping to the vessels' box first keeps the rings' outline work to that box.
    const clipTo = (c: CanvasRenderingContext2D) => {
      c.setTransform(1, 0, 0, 1, 0, 0);
      c.beginPath();
      c.rect(x0, y0, w, h);
      c.clip();
      toCanvas(c);
      c.clip(rings);
      c.setTransform(1, 0, 0, 1, 0, 0);
    };

    // The vessels inside the rings, faded by the profile...
    fxCtx.save();
    fxCtx.globalCompositeOperation = 'source-over';
    fxCtx.globalAlpha = 1;
    clipTo(fxCtx);
    fxCtx.clearRect(x0, y0, w, h);
    if (settled) {
      fxCtx.drawImage(vessels, x0, y0, w, h, x0, y0, w, h);
    } else {
      toCanvas(fxCtx);
      fxCtx.globalCompositeOperation = 'lighter';
      drawSheet(fxCtx, sheet, img, 1);
      fxCtx.globalAlpha = 1;
    }
    toCanvas(fxCtx);
    fxCtx.globalCompositeOperation = 'destination-out';
    fxCtx.fillStyle = ring;
    fxCtx.fillRect(area.x, area.y, area.w, area.h);
    fxCtx.restore();

    // ...added to the picture, again only inside the rings.
    ctx!.save();
    clipTo(ctx!);
    ctx!.globalAlpha = Math.min(pulse, 1);
    ctx!.drawImage(fx, x0, y0, w, h, x0, y0, w, h);
    ctx!.restore();
  }

  /** What only changes when the body turns, zooms or changes brightness. */
  function drawStill(c: CanvasRenderingContext2D, v: { s: number; tx: number; ty: number }) {
    const box = frameBox();
    c.setTransform(1, 0, 0, 1, 0, 0);
    c.globalCompositeOperation = 'source-over';
    c.globalAlpha = 1;
    c.drawImage(bg, 0, 0);
    c.setTransform(dpr * v.s, 0, 0, dpr * v.s, dpr * v.tx, dpr * v.ty);
    c.globalCompositeOperation = 'lighter';
    const [px, py, pw, ph] = data.base.rect;
    c.drawImage(platform, box.x + px * box.w, py * box.h, pw * box.w, ph * box.h);

    // The body at the brightness every unchosen system shares, then each system's extra on top.
    const a = compositeAlpha();
    drawSheet(c, data.body, body, a);
    for (let s = 0; s < SYSTEM_COUNT; s++) {
      const img = layerImages[s];
      if (img) drawSheet(c, LAYERS[s], img, levels[s] - a * REST_LEVELS[s]);
    }
    c.globalAlpha = 1;
  }

  /**
   * One frame. While the body moves it is drawn afresh with plain smoothing, as fine detail is lost
   * in motion anyway; once it rests the still picture is drawn once at the best quality and the
   * following frames copy it and add the heartbeat, breathing and pulses.
   */
  function draw(settled: boolean) {
    const v = view();
    if (settled) {
      if (!stillValid) {
        drawStill(stillCtx!, v);
        stillValid = true;
      }
      ctx!.setTransform(1, 0, 0, 1, 0, 0);
      ctx!.globalCompositeOperation = 'source-over';
      ctx!.globalAlpha = 1;
      ctx!.drawImage(still, 0, 0);
    } else {
      invalidate();
      drawStill(ctx!, v);
    }
    if (!reducedMotion) {
      ctx!.setTransform(dpr * v.s, 0, 0, dpr * v.s, dpr * v.tx, dpr * v.ty);
      ctx!.globalCompositeOperation = 'lighter';
      const beat = heartbeat(animTime);
      drawSwelling(HEART, 0.35 * beat * levels[HEART], 1 + 0.07 * beat, 1 + 0.07 * beat);
      const breath = breathing(animTime);
      drawSwelling(LUNGS, 0.15 * breath * levels[LUNGS], 1 + 0.03 * breath, 1 + 0.015 * breath);
      drawPulse(v, settled);
    }
    ctx!.globalAlpha = 1;
  }

  function updateHotspots() {
    hotspotsStale = false;
    const { i0, i1, t } = framesAt(yaw);
    const box = frameBox();
    const v = view();
    const spots: (HotspotSpot & { el: HTMLElement })[] = [];
    for (const [system, el] of hotspotEls) {
      const a = data.hotspots[i0][system];
      const b = data.hotspots[i1][system];
      if (!a || !b) continue;
      const fx0 = a[0] + (b[0] - a[0]) * t;
      const fy0 = a[1] + (b[1] - a[1]) * t;
      const facing = a[2] + (b[2] - a[2]) * t;
      const x = v.s * (box.x + fx0 * box.w) + v.tx;
      const y = v.s * fy0 * box.h + v.ty;
      const hidden = !introDone || facing < 0.12 || x < 14 || x > width - 14 || y < 14 || y > height - 14;
      spots.push({ system, el, x, y, facing, hidden });
    }
    // One hovered system, as for the brightness: the body under the pointer first, else the point or the list.
    const hovered = canvasHover ?? externalHover;
    separateHotspots(spots, selected, hovered);
    for (const { system, el, x, y, hidden } of spots) {
      const flip = x > width * 0.58;
      const hover = system === hovered;
      const transform = `translate3d(${x.toFixed(1)}px, ${y.toFixed(1)}px, 0)`;
      // Touch the page only when something changed, so a resting body costs no style work.
      const prev = hotspotState.get(system);
      if (!prev || prev.transform !== transform) el.style.transform = transform;
      if (!prev || prev.hidden !== hidden) el.toggleAttribute('data-hidden', hidden);
      if (!prev || prev.flip !== flip) el.classList.toggle('is-flip', flip);
      if (!prev || prev.hover !== hover) el.classList.toggle('is-hover', hover);
      hotspotState.set(system, { transform, hidden, flip, hover });
    }
  }

  function render(settled = false) {
    draw(settled);
    updateHotspots();
  }

  /* ---------------------------------------------------------------- loop */

  /** While the body rests the loop sleeps between the 30 ambient frames a second instead of waking
   * on every display frame: each wake costs the page a full update even when nothing is drawn. */
  let sleepTimer = 0;

  function wake() {
    if (disposed || !inView || document.hidden) return;
    if (sleepTimer) {
      // Asleep between ambient frames: answer the pointer on the next display frame.
      clearTimeout(sleepTimer);
      sleepTimer = 0;
      requestAnimationFrame(tick);
      return;
    }
    if (running) return;
    running = true;
    lastFrame = performance.now();
    requestAnimationFrame(tick);
  }

  function snapToFrame() {
    yawVelocity = 0;
    yawTarget = Math.round(yawTarget / STEP) * STEP;
  }

  function tick(now: number) {
    if (!running || disposed) return;
    if (!inView || document.hidden) {
      running = false;
      return;
    }
    const dt = Math.min(Math.max((now - lastFrame) / 1000, 0), 1 / 20);
    lastFrame = now;
    if (!reducedMotion) animTime += dt;
    if (!introDone && now - started > 600) introDone = true;

    if (!dragging) {
      if (yawVelocity !== 0) {
        yawTarget += yawVelocity * dt;
        yawVelocity *= Math.exp(-4.5 * dt);
        // Coast to a stop, then come to rest on a whole frame so the still image is crisp.
        if (Math.abs(yawVelocity) < 0.08) snapToFrame();
      }
      yaw += (yawTarget - yaw) * damp(reducedMotion ? 60 : 6.5, dt);
      if (Math.abs(yawTarget - yaw) < 1e-4) yaw = yawTarget;
    }
    // Keep the angles small; whole turns change nothing on screen.
    if (Math.abs(yawTarget) > TAU * 4) {
      const turns = Math.round(yawTarget / TAU) * TAU;
      yaw -= turns;
      yawTarget -= turns;
    }

    const goal = focusGoal();
    const k = damp(reducedMotion ? 60 : 3.2, dt);
    focus.x += (goal.x - focus.x) * k;
    focus.y += (goal.y - focus.y) * k;
    zoom += (zoomGoal - zoom) * k;

    const kl = damp(reducedMotion ? 60 : 6, dt);
    let levelsMoving = false;
    for (let g = 0; g < GROUP_COUNT; g++) {
      const delta = levelTargets[g] - levels[g];
      if (Math.abs(delta) > 1e-3) levelsMoving = true;
      levels[g] = Math.abs(delta) > 1e-4 ? levels[g] + delta * kl : levelTargets[g];
    }
    const pulseGoal = !layerImages[CIRCULATION] ? 0 : selected === CIRCULATION ? 1 : selected === HEART ? 0.5 : 0;
    pulse += (pulseGoal - pulse) * kl;
    if (Math.abs(pulseGoal - pulse) < 1e-3) pulse = pulseGoal;

    const settled =
      !dragging &&
      introDone &&
      !levelsMoving &&
      yawVelocity === 0 &&
      yaw === yawTarget &&
      Math.abs(zoomGoal - zoom) < 1e-4 &&
      Math.abs(goal.x - focus.x) < 1e-5 &&
      Math.abs(goal.y - focus.y) < 1e-5;
    if (settled) {
      zoom = zoomGoal;
      focus.x = goal.x;
      focus.y = goal.y;
    }
    // Once settled only the heartbeat and pulses move, and they repaint at most 30 times a second.
    const due = settled ? AMBIENT_INTERVAL - 2 : MOTION_INTERVAL * 0.6;
    if ((settled && !stillValid) || now - lastPaint >= due) {
      render(settled);
      lastPaint = now;
    } else if (hotspotsStale) {
      updateHotspots();
    }
    if (settled && reducedMotion) {
      running = false;
    } else if (settled) {
      // Sleep until shortly before the next ambient frame is due, then wait for a display frame.
      const wait = lastPaint + AMBIENT_INTERVAL - performance.now() - 10;
      if (wait > 0) {
        sleepTimer = window.setTimeout(() => {
          sleepTimer = 0;
          requestAnimationFrame(tick);
        }, wait);
      } else {
        requestAnimationFrame(tick);
      }
    } else {
      requestAnimationFrame(tick);
    }
  }

  /* ---------------------------------------------------------------- picking */

  /**
   * The body system under a viewport point, read from the id map of the nearest turn: the nearest
   * system within PICK_RADIUS pixels, else SKIN on the body's outline, else null. Undefined while
   * the id map is still loading.
   */
  function systemAt(clientX: number, clientY: number): number | null | undefined {
    if (!idsMap) return undefined;
    const rect = canvas.getBoundingClientRect();
    if (!rect.width || !rect.height) return null;
    const v = view();
    const box = frameBox();
    const fx0 = ((clientX - rect.left - v.tx) / v.s - box.x) / box.w;
    const fy0 = (clientY - rect.top - v.ty) / v.s / box.h;
    if (fx0 < 0 || fx0 >= 1 || fy0 < 0 || fy0 >= 1) return null;
    const { i0, i1, t } = framesAt(yaw);
    const i = t < 0.5 ? i0 : i1;
    const { w, h, cols } = data.ids;
    const ox = (i % cols) * w;
    const oy = Math.floor(i / cols) * h;
    const stride = cols * w;
    const mx = fx0 * w;
    const my = fy0 * h;
    const cell = (box.h * v.s) / h; // css px per id-map cell
    const reach = PICK_RADIUS + cell / 2;
    const r = Math.ceil(reach / cell);
    let best: number | null = null;
    let bestDistance = Infinity;
    let onSkin = false;
    for (let y = Math.floor(my) - r; y <= Math.floor(my) + r; y++) {
      if (y < 0 || y >= h) continue;
      for (let x = Math.floor(mx) - r; x <= Math.floor(mx) + r; x++) {
        if (x < 0 || x >= w) continue;
        const id = Math.round(idsMap[(oy + y) * stride + ox + x] / 28) - 1;
        if (id < 0) continue;
        const d = Math.hypot(x + 0.5 - mx, y + 0.5 - my) * cell;
        if (id === SKIN) onSkin ||= d <= Math.max(2, cell * 0.75);
        else if (id < SYSTEM_COUNT && d <= reach && d < bestDistance) {
          best = id;
          bestDistance = d;
        }
      }
    }
    return best ?? (onSkin ? SKIN : null);
  }

  function setCanvasHover(system: number | null) {
    if (system === canvasHover) return;
    canvasHover = system;
    canvas.style.cursor = dragging ? 'grabbing' : system !== null ? 'pointer' : 'grab';
    ensureLayer(system);
    updateLevelTargets();
    opts.onHover?.(system);
    // The points follow on the next frame, even one that paints nothing (with reduced motion the loop then
    // stops). Not right here: a pointer moving from the body onto a point leaves the body before it enters
    // the point, and in between the point would lose its hover rank and could make way for a neighbour.
    hotspotsStale = true;
    wake();
  }

  // The id map is only needed for taps and hover, so it loads after the body is on screen.
  loadImage(`${root}/${data.ids.src}`)
    .then((img) => {
      const c = document.createElement('canvas');
      c.width = img.naturalWidth;
      c.height = img.naturalHeight;
      const g = c.getContext('2d', { willReadFrequently: true });
      if (!g) return;
      g.drawImage(img, 0, 0);
      const rgba = g.getImageData(0, 0, c.width, c.height).data;
      const map = new Uint8Array(c.width * c.height);
      for (let i = 0; i < map.length; i++) map[i] = rgba[i * 4];
      idsMap = map;
    })
    .catch(() => {
      /* taps on the body do nothing; hotspots and the system list still work */
    });

  /* ---------------------------------------------------------------- events */

  function resize() {
    width = Math.max(stage.clientWidth, 1);
    height = Math.max(stage.clientHeight, 1);
    // The images hold about 1.3 pixels per CSS pixel at desktop sizes (zoomed views included), so a
    // canvas finer than 1.5 would only enlarge them further at a high processor cost.
    dpr = Math.min(window.devicePixelRatio || 1, 1.5);
    canvas.width = bg.width = still.width = Math.round(width * dpr);
    canvas.height = bg.height = still.height = Math.round(height * dpr);
    bgCtx!.setTransform(dpr, 0, 0, dpr, 0, 0);
    paintBackground(bgCtx!, width, height, dpr);
    // Resizing a canvas resets its context state. The still picture gets the sharpest scaling
    // (bicubic when enlarged); frames in motion and the moving overlays make do with bilinear.
    ctx!.imageSmoothingQuality = 'medium';
    stillCtx!.imageSmoothingQuality = 'high';
    invalidate();
    render();
    wake();
  }

  const onPointerDown = (e: PointerEvent) => {
    if (e.button !== 0 || dragging) return;
    dragging = true;
    dragMoved = false;
    pointerId = e.pointerId;
    downX = lastX = e.clientX;
    downY = e.clientY;
    lastMoveTime = performance.now();
    yawVelocity = 0;
    yawTarget = yaw;
    try {
      canvas.setPointerCapture(e.pointerId);
    } catch {
      /* ignore */
    }
    wake();
  };

  const onPointerMove = (e: PointerEvent) => {
    if (dragging && e.pointerId === pointerId) {
      if (!dragMoved && Math.hypot(e.clientX - downX, e.clientY - downY) > 6) {
        dragMoved = true;
        canvas.style.cursor = 'grabbing';
        setCanvasHover(null);
        if (!draggedOnce) {
          draggedOnce = true;
          opts.onFirstDrag?.();
        }
      }
      if (dragMoved) {
        const now = performance.now();
        const delta = (e.clientX - lastX) * ROTATE_SPEED;
        yawTarget += delta;
        yaw = yawTarget;
        const seconds = Math.max((now - lastMoveTime) / 1000, 1 / 240);
        yawVelocity += (delta / seconds - yawVelocity) * 0.35;
        lastMoveTime = now;
      }
      lastX = e.clientX;
      wake();
    } else if (!dragging && e.pointerType === 'mouse') {
      const hit = systemAt(e.clientX, e.clientY);
      if (hit !== undefined) setCanvasHover(hit === SKIN ? null : hit);
    }
  };

  const endDrag = (e: PointerEvent, cancelled: boolean) => {
    if (!dragging || e.pointerId !== pointerId) return;
    dragging = false;
    try {
      canvas.releasePointerCapture(e.pointerId);
    } catch {
      /* ignore */
    }
    canvas.style.cursor = canvasHover !== null ? 'pointer' : 'grab';
    if (!dragMoved && !cancelled) {
      const hit = systemAt(e.clientX, e.clientY);
      // A tap on the bare skin keeps the current choice, as in the live scene.
      if (hit !== undefined && hit !== SKIN) opts.onPick(hit);
    }
    if (performance.now() - lastMoveTime > 90 || cancelled || reducedMotion) yawVelocity = 0;
    yawVelocity = Math.min(Math.max(yawVelocity, -6), 6);
    if (Math.abs(yawVelocity) < 0.08) snapToFrame();
    wake();
  };
  const onPointerUp = (e: PointerEvent) => endDrag(e, false);
  const onPointerCancel = (e: PointerEvent) => endDrag(e, true);
  const onPointerLeave = () => {
    if (!dragging) setCanvasHover(null);
  };

  canvas.style.cursor = 'grab';
  canvas.addEventListener('pointerdown', onPointerDown);
  canvas.addEventListener('pointermove', onPointerMove);
  canvas.addEventListener('pointerup', onPointerUp);
  canvas.addEventListener('pointercancel', onPointerCancel);
  canvas.addEventListener('pointerleave', onPointerLeave);

  const resizeObserver = new ResizeObserver(resize);
  resizeObserver.observe(stage);

  // Browser zoom or a move to another screen can change the pixel density without changing the
  // stage's size, which the ResizeObserver does not report.
  let densityQuery: MediaQueryList | null = null;
  const onDensityChange = () => {
    watchDensity();
    resize();
  };
  function watchDensity() {
    densityQuery?.removeEventListener('change', onDensityChange);
    densityQuery = window.matchMedia(`(resolution: ${window.devicePixelRatio || 1}dppx)`);
    densityQuery.addEventListener('change', onDensityChange);
  }
  watchDensity();

  // Repaint only while the stage is on screen and the tab is visible.
  const visibilityObserver = new IntersectionObserver(
    (entries) => {
      inView = entries.some((entry) => entry.isIntersecting);
      if (inView) wake();
    },
    { threshold: 0 },
  );
  visibilityObserver.observe(stage);
  const onVisibility = () => {
    if (!document.hidden) wake();
  };
  document.addEventListener('visibilitychange', onVisibility);

  resize();
  // The heart's layer is small and beats from the start.
  ensureLayer(HEART);
  wake();

  return {
    select(system) {
      if (system !== null && !LAYERS[system]) return;
      selected = system;
      if (system === null) {
        zoomGoal = 1;
      } else {
        zoomGoal = ZOOM[system];
        yawVelocity = 0;
        // Turn the short way round to the system's preferred angle, resting on a whole frame.
        yawTarget = Math.round((yaw + wrapPi(data.views[system].yaw - yaw)) / STEP) * STEP;
        ensureLayer(system);
        ensureLayer(linkedTo(system));
      }
      updateLevelTargets();
      wake();
    },
    setHover(system) {
      if (system === externalHover) return;
      externalHover = system;
      ensureLayer(system);
      updateLevelTargets();
      updateHotspots();
      wake();
    },
    dispose() {
      disposed = true;
      running = false;
      clearTimeout(sleepTimer);
      resizeObserver.disconnect();
      densityQuery?.removeEventListener('change', onDensityChange);
      visibilityObserver.disconnect();
      document.removeEventListener('visibilitychange', onVisibility);
      canvas.removeEventListener('pointerdown', onPointerDown);
      canvas.removeEventListener('pointermove', onPointerMove);
      canvas.removeEventListener('pointerup', onPointerUp);
      canvas.removeEventListener('pointercancel', onPointerCancel);
      canvas.removeEventListener('pointerleave', onPointerLeave);
      canvas.remove();
    },
  };
}
