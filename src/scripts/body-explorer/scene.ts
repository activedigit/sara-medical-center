/**
 * Interactive holographic human body for the home page "Where does it hurt?" section.
 *
 * Loaded lazily by BodyExplorer.astro when the section approaches the viewport.
 * The skin is meshed from a signed distance field in a Web Worker; skeleton and organs are
 * procedural three.js geometry. Everything is drawn with one additive "hologram" shader
 * whose per-region brightness (head, chest, abdomen, arms, legs) is animated on the CPU.
 *
 * Colours are passed to the shaders as raw sRGB values (no colour management), so they match
 * the site's Tailwind brand palette exactly.
 */
import {
  AdditiveBlending,
  BufferAttribute,
  BufferGeometry,
  CylinderGeometry,
  DoubleSide,
  Float32BufferAttribute,
  FrontSide,
  Group,
  LinearSRGBColorSpace,
  MathUtils,
  Matrix4,
  Mesh,
  PerspectiveCamera,
  PlaneGeometry,
  Points,
  Scene,
  ShaderMaterial,
  Vector2,
  Vector3,
  WebGLRenderer,
  type IUniform,
  type Side,
} from 'three';
import { buildOrgans, buildSkeleton, HEART_POSITION } from './anatomy';
import { buildAllMeshes, type BodyMeshes } from './meshes';
import { regionAt, REGION_COUNT, sdf, sdfNormal, surfacePoint, type BodyMeshData } from './sdf';

export interface BodySceneOptions {
  /** The stage element; the scene sizes itself to it and watches its visibility. */
  stage: HTMLElement;
  /** Element the canvas is appended to. */
  canvasHost: HTMLElement;
  /** Hotspot buttons, each with data-region="0..4". The scene only positions them. */
  hotspots: HTMLElement[];
  reducedMotion: boolean;
  /** Called when the user clicks the body (region index) or empty space (null). */
  onPick: (region: number | null) => void;
  /** Called when the mouse hovers a different body region (or leaves the body). */
  onHover?: (region: number | null) => void;
  /** Called once, on the first drag. */
  onFirstDrag?: () => void;
}

export interface BodyScene {
  select(region: number | null): void;
  /** Highlight a region from outside the canvas (e.g. hovering a list button). */
  setHover(region: number | null): void;
  dispose(): void;
}

type V3 = [number, number, number];

const hex = (h: number) => new Vector3(((h >> 16) & 255) / 255, ((h >> 8) & 255) / 255, (h & 255) / 255);

/** Brand palette (tailwind.config.mjs) as raw sRGB. */
const COLOR = {
  navyTop: hex(0x0f1c36), // navy-700
  navyBottom: hex(0x091224), // navy-800
  teal: hex(0x3fb5b5), // teal-500
  tealLight: hex(0x92d3d5), // teal-200
  tealPale: hex(0xc5e9ea), // teal-100
  cream: hex(0xf4e3c2), // cream-200
  gold: hex(0xe8c586), // cream-400
  amber: hex(0xe0b468), // cream-500
};

interface View {
  target: Vector3;
  /** height and width (metres) that must fit in the frame */
  h: number;
  w: number;
  /** preferred body rotation when this view is chosen */
  yaw: number;
}

const FULL_VIEW: View = { target: new Vector3(0, 0.87, 0), h: 2.06, w: 1.05, yaw: 0 };

/** Same order as BODY_REGIONS / the region constants in sdf.ts. */
const REGION_VIEWS: View[] = [
  { target: new Vector3(0, 1.6, 0.01), h: 0.56, w: 0.52, yaw: 0.45 }, // head
  { target: new Vector3(0, 1.29, 0), h: 0.74, w: 0.72, yaw: 0.3 }, // chest
  { target: new Vector3(0, 1.03, 0), h: 0.74, w: 0.72, yaw: -0.25 }, // abdomen
  { target: new Vector3(0.21, 1.1, 0), h: 0.98, w: 0.74, yaw: -0.6 }, // arms (person's left arm)
  { target: new Vector3(0, 0.48, 0), h: 1.12, w: 0.82, yaw: 0.35 }, // legs
];

/** Rays (start inside the body, direction) whose exit point anchors each hotspot on the skin. */
const HOTSPOT_RAYS: Array<{ start: V3; dir: V3 }> = [
  { start: [0, 1.64, 0], dir: [0, 0.15, 1] },
  { start: [0.04, 1.31, 0], dir: [0, 0, 1] },
  { start: [0, 1.08, 0], dir: [0, 0, 1] },
  { start: [0.28, 1.0, -0.005], dir: [0.4, 0, 1] },
  { start: [-0.1, 0.45, 0], dir: [0, 0, 1] },
];

const BOX_MIN = new Vector3(-0.38, -0.02, -0.15);
const BOX_MAX = new Vector3(0.38, 1.8, 0.18);
const UP = new Vector3(0, 1, 0);
const ROTATE_SPEED = 0.0085; // radians per dragged pixel

/* ------------------------------------------------------------------ shaders */

const HOLO_VERT = /* glsl */ `
attribute float aRegion;
uniform float uLevel[${REGION_COUNT}];
varying vec3 vNormalW;
varying vec3 vPosW;
varying float vLevel;
void main() {
  vec4 wp = modelMatrix * vec4(position, 1.0);
  vPosW = wp.xyz;
  vNormalW = normalize(mat3(modelMatrix) * normal);
  vLevel = uLevel[int(aRegion + 0.5)];
  gl_Position = projectionMatrix * viewMatrix * wp;
}`;

const HOLO_FRAG = /* glsl */ `
uniform vec3 uColor;
uniform vec3 uHighlight;
uniform float uBase;
uniform float uFresnelPow;
uniform float uStrength;
uniform float uLevelPow;
uniform float uLines;
uniform float uSelMix;
uniform float uTime;
uniform float uScanY;
uniform float uIntro;
varying vec3 vNormalW;
varying vec3 vPosW;
varying float vLevel;
void main() {
  vec3 n = normalize(vNormalW);
  vec3 v = normalize(cameraPosition - vPosW);
  float fres = pow(1.0 - abs(dot(n, v)), uFresnelPow);
  float level = pow(max(vLevel, 0.0), uLevelPow);
  float sel = clamp(vLevel - 1.0, 0.0, 1.0);
  float lines = mix(1.0, 0.8 + 0.2 * sin(vPosW.y * 620.0 - uTime * 2.4), uLines);
  float band = exp(-pow((vPosW.y - uScanY) * 16.0, 2.0));
  float reveal = 1.0 - smoothstep(uIntro - 0.05, uIntro, vPosW.y);
  float edge = exp(-pow((vPosW.y - uIntro) * 42.0, 2.0));
  vec3 col = mix(uColor, uHighlight, clamp(sel * uSelMix + band * 0.45, 0.0, 1.0));
  float k = (uBase + fres) * lines * level + band * (0.07 + 0.45 * fres);
  vec3 outColor = col * k * uStrength * reveal + uHighlight * edge * 0.55 * uStrength;
  gl_FragColor = vec4(outColor, 1.0);
}`;

const BG_VERT = /* glsl */ `
varying vec2 vUv;
void main() {
  vUv = position.xy * 0.5 + 0.5;
  gl_Position = vec4(position.xy, 0.0, 1.0);
}`;

const BG_FRAG = /* glsl */ `
uniform vec2 uRes;
uniform float uDpr;
uniform vec3 uTop;
uniform vec3 uBottom;
uniform vec3 uGlow;
varying vec2 vUv;
float hash(vec2 p) { return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453); }
void main() {
  float aspect = uRes.x / uRes.y;
  vec3 col = mix(uBottom, uTop, vUv.y);
  vec2 q = (vUv - vec2(0.5, 0.56)) * vec2(aspect, 1.0);
  col += uGlow * exp(-dot(q, q) * 3.4) * 0.2;
  vec2 cell = gl_FragCoord.xy / (34.0 * uDpr);
  vec2 gd = abs(fract(cell - 0.5) - 0.5) / fwidth(cell);
  float line = 1.0 - min(min(gd.x, gd.y), 1.0);
  float vign = 1.0 - smoothstep(0.2, 0.85, length((vUv - 0.5) * vec2(aspect, 1.0)));
  col += uGlow * line * 0.045 * (0.3 + 0.7 * vign);
  col += (hash(gl_FragCoord.xy) - 0.5) / 255.0;
  gl_FragColor = vec4(col, 1.0);
}`;

const PLATFORM_VERT = /* glsl */ `
varying vec2 vUv;
void main() {
  vUv = uv;
  gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
}`;

const PLATFORM_FRAG = /* glsl */ `
uniform vec3 uColor;
uniform float uTime;
uniform float uIntro;
varying vec2 vUv;
float ring(float r, float c, float w, float aa) { return exp(-pow((r - c) / (w + aa), 2.0)); }
void main() {
  vec2 p = (vUv - 0.5) * 1.8;
  float r = length(p);
  float aa = fwidth(r);
  float a = atan(p.y, p.x) / 6.28318;
  float glow = exp(-r * r * 10.0) * 0.32;
  float r1 = ring(r, 0.33, 0.004, aa) * 0.9;
  float dash = step(0.42, fract(a * 40.0 + uTime * 0.035));
  float r2 = ring(r, 0.45, 0.003, aa) * dash * 0.75;
  float ticks = ring(r, 0.52, 0.01, aa) * step(0.86, fract(a * 96.0 - uTime * 0.02)) * 0.55;
  float r3 = ring(r, 0.6, 0.003, aa) * 0.32;
  float fade = 1.0 - smoothstep(0.6, 0.9, r);
  float appear = smoothstep(-0.05, 0.25, uIntro);
  gl_FragColor = vec4(uColor * (glow + r1 + r2 + ticks + r3) * fade * appear, 1.0);
}`;

const BEAM_VERT = /* glsl */ `
varying vec2 vUv;
varying vec3 vNormalW;
varying vec3 vPosW;
void main() {
  vUv = uv;
  vec4 wp = modelMatrix * vec4(position, 1.0);
  vPosW = wp.xyz;
  vNormalW = normalize(mat3(modelMatrix) * normal);
  gl_Position = projectionMatrix * viewMatrix * wp;
}`;

const BEAM_FRAG = /* glsl */ `
uniform vec3 uColor;
uniform float uIntro;
varying vec2 vUv;
varying vec3 vNormalW;
varying vec3 vPosW;
void main() {
  float fres = pow(1.0 - abs(dot(normalize(vNormalW), normalize(cameraPosition - vPosW))), 1.6);
  float h = vUv.y;
  float k = pow(1.0 - h, 2.4) * (0.025 + fres * 0.11);
  float appear = smoothstep(-0.05, 0.4, uIntro);
  gl_FragColor = vec4(uColor * k * appear, 1.0);
}`;

const DUST_VERT = /* glsl */ `
attribute float aSeed;
uniform float uTime;
uniform float uDpr;
varying float vAlpha;
void main() {
  vec3 p = position;
  float h = mod(p.y + uTime * (0.025 + aSeed * 0.035), 2.0);
  p.y = h - 0.04;
  p.x += sin(uTime * 0.45 + aSeed * 6.2831) * 0.012;
  p.z += cos(uTime * 0.4 + aSeed * 4.0) * 0.012;
  vec4 mv = modelViewMatrix * vec4(p, 1.0);
  gl_Position = projectionMatrix * mv;
  gl_PointSize = min((1.2 + aSeed * 2.4) * uDpr * (3.8 / -mv.z), 9.0 * uDpr);
  vAlpha = smoothstep(0.0, 0.3, h) * (1.0 - smoothstep(1.5, 2.0, h)) * (0.3 + 0.7 * aSeed);
}`;

const DUST_FRAG = /* glsl */ `
uniform vec3 uColor;
uniform float uIntro;
varying float vAlpha;
void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.0, d);
  gl_FragColor = vec4(uColor * a * vAlpha * 0.55 * smoothstep(0.2, 1.2, uIntro), 1.0);
}`;

/* ------------------------------------------------------------------ helpers */

const damp = (lambda: number, dt: number) => 1 - Math.exp(-lambda * dt);

function wrapPi(a: number): number {
  const t = (a + Math.PI) % (Math.PI * 2);
  return (t < 0 ? t + Math.PI * 2 : t) - Math.PI;
}

function scanHeight(t: number): number {
  const period = 5.5;
  const p = (t % period) / period;
  return MathUtils.lerp(-0.25, 2.05, MathUtils.smootherstep(p, 0, 0.62));
}

/** Double-pulse "lub-dub" at about 69 beats per minute, 0..~1. */
function heartbeat(t: number): number {
  const p = (t * 1.15) % 1;
  return Math.exp(-(((p - 0.08) / 0.045) ** 2)) + 0.55 * Math.exp(-(((p - 0.26) / 0.05) ** 2));
}

function rayBox(o: Vector3, d: Vector3, min: Vector3, max: Vector3): [number, number] {
  let t0 = -Infinity;
  let t1 = Infinity;
  for (const axis of ['x', 'y', 'z'] as const) {
    const inv = 1 / (d[axis] || 1e-9);
    let a = (min[axis] - o[axis]) * inv;
    let b = (max[axis] - o[axis]) * inv;
    if (a > b) [a, b] = [b, a];
    t0 = Math.max(t0, a);
    t1 = Math.min(t1, b);
  }
  return [t0, t1];
}

function buildMeshes(step: number): Promise<BodyMeshes> {
  return new Promise((resolve) => {
    let done = false;
    let worker: Worker | undefined;
    let timer = 0;
    const finish = (data: BodyMeshes) => {
      if (done) return;
      done = true;
      window.clearTimeout(timer);
      worker?.terminate();
      resolve(data);
    };
    // Main-thread fallback: blocks for a few hundred ms, used only if the worker cannot run.
    const fallback = () => finish(buildAllMeshes(step + 0.001));
    try {
      worker = new Worker(new URL('./mesher.worker.ts', import.meta.url), { type: 'module' });
    } catch {
      fallback();
      return;
    }
    timer = window.setTimeout(fallback, 15000);
    worker.addEventListener('message', (event: MessageEvent<BodyMeshes>) => finish(event.data));
    worker.addEventListener('error', (event) => {
      event.preventDefault();
      fallback();
    });
    worker.postMessage({ step });
  });
}

interface HoloParams {
  color: Vector3;
  highlight: Vector3;
  base: number;
  fresnelPow: number;
  strength: number;
  levelPow: number;
  lines: number;
  /** how far a selected region shifts towards the highlight colour (0..1) */
  selMix: number;
  side?: Side;
}

/* ------------------------------------------------------------------ scene */

export async function createBodyScene(opts: BodySceneOptions): Promise<BodyScene> {
  const { stage, canvasHost, reducedMotion } = opts;
  const coarse = window.matchMedia('(pointer: coarse)').matches;

  // Start meshing the skin right away; everything else is built while the worker runs.
  const meshesReady = buildMeshes(coarse ? 0.0095 : 0.0085);

  const canvas = document.createElement('canvas');
  let renderer: WebGLRenderer;
  try {
    renderer = new WebGLRenderer({ canvas, antialias: true, alpha: false, powerPreference: 'high-performance' });
  } catch (error) {
    throw new Error(`WebGL unavailable: ${String(error)}`);
  }
  renderer.outputColorSpace = LinearSRGBColorSpace;
  const dpr = Math.min(window.devicePixelRatio || 1, coarse ? 1.75 : 2);
  renderer.setPixelRatio(dpr);
  canvasHost.appendChild(canvas);

  const scene = new Scene();
  const camera = new PerspectiveCamera(30, 1, 0.05, 40);

  // Uniforms shared by every hologram material.
  const levels = new Float32Array(REGION_COUNT).fill(1);
  const levelTargets = new Float32Array(REGION_COUNT).fill(1);
  const shared: Record<string, IUniform> = {
    uLevel: { value: levels },
    uTime: { value: 0 },
    uScanY: { value: -10 },
    uIntro: { value: reducedMotion ? 2.4 : -0.1 },
  };

  const materials: ShaderMaterial[] = [];
  const geometries: BufferGeometry[] = [];
  const track = <T extends BufferGeometry>(g: T) => (geometries.push(g), g);

  const fromData = (data: BodyMeshData) => {
    const g = track(new BufferGeometry());
    g.setAttribute('position', new BufferAttribute(data.positions, 3));
    g.setAttribute('normal', new BufferAttribute(data.normals, 3));
    g.setAttribute('aRegion', new BufferAttribute(data.regions, 1));
    g.setIndex(new BufferAttribute(data.indices, 1));
    g.computeBoundingSphere();
    return g;
  };

  const holo = (p: HoloParams) => {
    const m = new ShaderMaterial({
      uniforms: {
        ...shared,
        uColor: { value: p.color },
        uHighlight: { value: p.highlight },
        uBase: { value: p.base },
        uFresnelPow: { value: p.fresnelPow },
        uStrength: { value: p.strength },
        uLevelPow: { value: p.levelPow },
        uLines: { value: p.lines },
        uSelMix: { value: p.selMix },
      },
      vertexShader: HOLO_VERT,
      fragmentShader: HOLO_FRAG,
      transparent: true,
      depthWrite: false,
      depthTest: false,
      blending: AdditiveBlending,
      side: p.side ?? FrontSide,
    });
    materials.push(m);
    return m;
  };

  // Background (full-screen triangle, drawn first, opaque).
  const bgGeometry = track(new BufferGeometry());
  bgGeometry.setAttribute('position', new Float32BufferAttribute([-1, -1, 0, 3, -1, 0, -1, 3, 0], 3));
  const bgUniforms = {
    uRes: { value: new Vector2(1, 1) },
    uDpr: { value: dpr },
    uTop: { value: COLOR.navyTop },
    uBottom: { value: COLOR.navyBottom },
    uGlow: { value: COLOR.teal },
  };
  const bgMaterial = new ShaderMaterial({
    uniforms: bgUniforms,
    vertexShader: BG_VERT,
    fragmentShader: BG_FRAG,
    depthTest: false,
    depthWrite: false,
  });
  materials.push(bgMaterial);
  const background = new Mesh(bgGeometry, bgMaterial);
  background.frustumCulled = false;
  background.renderOrder = -10;
  scene.add(background);

  // Projector platform and light beam.
  const platformGeometry = track(new PlaneGeometry(1.8, 1.8));
  platformGeometry.rotateX(-Math.PI / 2);
  const platformMaterial = new ShaderMaterial({
    uniforms: { uColor: { value: COLOR.teal }, uTime: shared.uTime, uIntro: shared.uIntro },
    vertexShader: PLATFORM_VERT,
    fragmentShader: PLATFORM_FRAG,
    transparent: true,
    depthWrite: false,
    depthTest: false,
    blending: AdditiveBlending,
    side: DoubleSide,
  });
  materials.push(platformMaterial);
  const platform = new Mesh(platformGeometry, platformMaterial);
  platform.position.y = -0.004;
  scene.add(platform);

  const beamGeometry = track(new CylinderGeometry(0.3, 0.34, 1.95, 64, 1, true));
  beamGeometry.translate(0, 0.975, 0);
  const beamMaterial = new ShaderMaterial({
    uniforms: { uColor: { value: COLOR.teal }, uIntro: shared.uIntro },
    vertexShader: BEAM_VERT,
    fragmentShader: BEAM_FRAG,
    transparent: true,
    depthWrite: false,
    depthTest: false,
    blending: AdditiveBlending,
    side: DoubleSide,
  });
  materials.push(beamMaterial);
  scene.add(new Mesh(beamGeometry, beamMaterial));

  // Floating dust motes.
  const DUST = coarse ? 110 : 170;
  const dustPositions = new Float32Array(DUST * 3);
  const dustSeeds = new Float32Array(DUST);
  for (let i = 0; i < DUST; i++) {
    const a = (i * 2.399963) % (Math.PI * 2);
    const r = 0.16 + ((i * 0.6180339) % 1) * 0.42;
    dustPositions[i * 3] = Math.cos(a) * r;
    dustPositions[i * 3 + 1] = ((i * 0.7548776) % 1) * 2;
    dustPositions[i * 3 + 2] = Math.sin(a) * r * 0.7;
    dustSeeds[i] = (i * 0.5698403) % 1;
  }
  const dustGeometry = track(new BufferGeometry());
  dustGeometry.setAttribute('position', new BufferAttribute(dustPositions, 3));
  dustGeometry.setAttribute('aSeed', new BufferAttribute(dustSeeds, 1));
  const dustMaterial = new ShaderMaterial({
    uniforms: { uColor: { value: COLOR.tealLight }, uTime: shared.uTime, uIntro: shared.uIntro, uDpr: { value: dpr } },
    vertexShader: DUST_VERT,
    fragmentShader: DUST_FRAG,
    transparent: true,
    depthWrite: false,
    depthTest: false,
    blending: AdditiveBlending,
  });
  materials.push(dustMaterial);
  const dust = new Points(dustGeometry, dustMaterial);
  dust.frustumCulled = false;
  scene.add(dust);

  // The body: skeleton + organs now, skin when the worker answers.
  const body = new Group();
  scene.add(body);

  const boneMaterial = holo({ color: COLOR.cream, highlight: hex(0xfff8ea), base: 0.1, fresnelPow: 1.5, strength: 0.4, levelPow: 1.25, lines: 0, selMix: 0.5 });
  const organMaterial = holo({ color: COLOR.gold, highlight: hex(0xefd5a4), base: 0.15, fresnelPow: 1.4, strength: 0.32, levelPow: 1.3, lines: 0, selMix: 0.35 });
  const lungMaterial = holo({ color: COLOR.tealLight, highlight: COLOR.tealPale, base: 0.04, fresnelPow: 2.2, strength: 0.26, levelPow: 1.3, lines: 0, selMix: 0.4 });
  const heartMaterial = holo({ color: COLOR.amber, highlight: hex(0xefd5a4), base: 0.2, fresnelPow: 1.3, strength: 0.46, levelPow: 1.3, lines: 0, selMix: 0.3 });
  const skinMaterial = holo({ color: COLOR.teal, highlight: COLOR.tealPale, base: 0.055, fresnelPow: 2.3, strength: 0.95, levelPow: 1, lines: 1, selMix: 0.75 });

  body.add(new Mesh(track(buildSkeleton()), boneMaterial));
  const organs = buildOrgans();
  body.add(new Mesh(track(organs.lungs), lungMaterial));
  body.add(new Mesh(track(organs.abdomen), organMaterial));
  const heart = new Mesh(track(organs.heart), heartMaterial);
  heart.position.set(...HEART_POSITION);
  body.add(heart);

  const meshes = await meshesReady;
  body.add(new Mesh(fromData(meshes.skull), boneMaterial));
  body.add(new Mesh(fromData(meshes.brain), organMaterial));
  body.add(new Mesh(fromData(meshes.skin), skinMaterial));

  // Hotspot anchors on the skin.
  const anchors = HOTSPOT_RAYS.map(({ start, dir }) => {
    const p = surfacePoint(start, dir);
    const n = sdfNormal(p[0], p[1], p[2]);
    return { p: new Vector3(...p).addScaledVector(new Vector3(...n), 0.004), n: new Vector3(...n) };
  });
  const hotspotEls = new Map<number, HTMLElement>();
  opts.hotspots.forEach((el) => hotspotEls.set(Number(el.dataset.region), el));
  const hotspotState = new Map<number, { hidden: boolean; flip: boolean }>();

  /* ---------------------------------------------------------------- state */

  let width = 1;
  let height = 1;
  let yaw = reducedMotion ? 0 : -0.5;
  let yawTarget = 0;
  let yawVelocity = 0;
  let selected: number | null = null;
  let canvasHover: number | null = null;
  let externalHover: number | null = null;
  let dragging = false;
  let dragMoved = false;
  let draggedOnce = false;
  let pointerId = -1;
  let downX = 0;
  let downY = 0;
  let lastX = 0;
  let lastMoveTime = 0;
  let pendingHover: { x: number; y: number } | null = null;
  let time = 0;
  let animTime = 0;
  let lastInteraction = 0;
  let introStart = -1;
  let introDone = reducedMotion;
  let running = false;
  let inView = true;
  let lastFrame = performance.now();
  let disposed = false;

  const goal = { target: FULL_VIEW.target.clone(), h: FULL_VIEW.h, w: FULL_VIEW.w };
  const view = { target: FULL_VIEW.target.clone(), h: FULL_VIEW.h * (reducedMotion ? 1 : 1.12), w: FULL_VIEW.w };
  const worldTarget = new Vector3();
  const tmp = new Vector3();
  const tmpN = new Vector3();
  const toCam = new Vector3();
  const rayO = new Vector3();
  const rayD = new Vector3();
  const inverse = new Matrix4();

  function fitDistance(h: number, w: number): number {
    const tanHalf = Math.tan(MathUtils.degToRad(camera.fov) / 2);
    return Math.max(h / 2 / tanHalf, w / 2 / (tanHalf * camera.aspect));
  }

  function updateLevelTargets() {
    for (let i = 0; i < REGION_COUNT; i++) {
      let t = selected === null ? 1 : i === selected ? 1.6 : 0.4;
      if (i === canvasHover || i === externalHover) t += i === selected ? 0.1 : 0.35;
      levelTargets[i] = t;
    }
  }

  function pick(clientX: number, clientY: number): number | null {
    const rect = canvas.getBoundingClientRect();
    if (!rect.width || !rect.height) return null;
    tmp.set(((clientX - rect.left) / rect.width) * 2 - 1, -((clientY - rect.top) / rect.height) * 2 + 1, 0.5);
    camera.updateMatrixWorld();
    body.updateMatrixWorld();
    rayD.copy(tmp).unproject(camera).sub(camera.position).normalize();
    inverse.copy(body.matrixWorld).invert();
    rayO.copy(camera.position).applyMatrix4(inverse);
    rayD.transformDirection(inverse);
    const [t0, t1] = rayBox(rayO, rayD, BOX_MIN, BOX_MAX);
    if (t1 < 0 || t0 > t1) return null;
    let t = Math.max(t0, 0);
    for (let i = 0; i < 180 && t <= t1; i++) {
      const x = rayO.x + rayD.x * t;
      const y = rayO.y + rayD.y * t;
      const z = rayO.z + rayD.z * t;
      const d = sdf(x, y, z);
      if (d < 0.0012) return regionAt(x, y, z);
      t += Math.max(d * 0.85, 0.0008);
    }
    return null;
  }

  function setCanvasHover(region: number | null) {
    if (region === canvasHover) return;
    canvasHover = region;
    canvas.style.cursor = dragging ? 'grabbing' : region !== null ? 'pointer' : 'grab';
    updateLevelTargets();
    opts.onHover?.(region);
  }

  /* ---------------------------------------------------------------- loop */

  function wake() {
    if (running || disposed || !inView || document.hidden) return;
    running = true;
    lastFrame = performance.now();
    renderer.setAnimationLoop(tick);
  }

  function sleep() {
    if (!running) return;
    running = false;
    renderer.setAnimationLoop(null);
  }

  function updateHotspots() {
    for (const [region, el] of hotspotEls) {
      const anchor = anchors[region];
      if (!anchor) continue;
      tmp.copy(anchor.p).applyMatrix4(body.matrixWorld);
      tmpN.copy(anchor.n).transformDirection(body.matrixWorld);
      toCam.copy(camera.position).sub(tmp).normalize();
      const facing = tmpN.dot(toCam);
      tmp.project(camera);
      const x = (tmp.x * 0.5 + 0.5) * width;
      const y = (-tmp.y * 0.5 + 0.5) * height;
      const hidden = !introDone || facing < 0.12 || tmp.z > 1 || x < 14 || x > width - 14 || y < 14 || y > height - 14;
      el.style.transform = `translate3d(${x.toFixed(1)}px, ${y.toFixed(1)}px, 0)`;
      const flip = x > width * 0.58;
      const prev = hotspotState.get(region);
      if (!prev || prev.hidden !== hidden) el.toggleAttribute('data-hidden', hidden);
      if (!prev || prev.flip !== flip) el.classList.toggle('is-flip', flip);
      hotspotState.set(region, { hidden, flip });
    }
  }

  function tick() {
    const now = performance.now();
    const dt = Math.min((now - lastFrame) / 1000, 1 / 20);
    lastFrame = now;
    time += dt;
    if (!reducedMotion) animTime += dt;

    // Intro: the hologram builds up from the feet.
    if (introStart < 0) introStart = time;
    if (!reducedMotion) {
      const p = Math.min((time - introStart) / 1.9, 1);
      shared.uIntro.value = MathUtils.lerp(-0.1, 2.4, 1 - (1 - p) ** 3);
      if (p > 0.7) introDone = true;
    }

    // Rotation: drag, inertia, gentle idle spin.
    if (!dragging) {
      const idle = time - lastInteraction;
      if (!reducedMotion && selected === null && idle > 2.5) {
        yawTarget += dt * 0.2 * MathUtils.smoothstep(idle, 2.5, 4.5);
      }
      if (Math.abs(yawVelocity) > 1e-3) {
        yawTarget += yawVelocity * dt;
        yawVelocity *= Math.exp(-4.5 * dt);
      } else {
        yawVelocity = 0;
      }
      yaw += (yawTarget - yaw) * damp(reducedMotion ? 60 : 6.5, dt);
    }
    body.rotation.y = yaw;
    body.position.y = reducedMotion ? 0 : Math.sin(animTime * 0.9) * 0.006;
    body.updateMatrixWorld();

    // Camera framing.
    const kc = damp(reducedMotion ? 60 : 3.2, dt);
    view.target.lerp(goal.target, kc);
    view.h += (goal.h - view.h) * kc;
    view.w += (goal.w - view.w) * kc;
    const distance = fitDistance(view.h, view.w);
    worldTarget.copy(view.target).applyAxisAngle(UP, yaw);
    worldTarget.y += body.position.y;
    camera.position.set(worldTarget.x, worldTarget.y + distance * 0.07, worldTarget.z + distance);
    camera.lookAt(worldTarget);
    camera.updateMatrixWorld();

    // Region brightness.
    const kl = damp(reducedMotion ? 60 : 6, dt);
    let levelsMoving = false;
    for (let i = 0; i < REGION_COUNT; i++) {
      const delta = levelTargets[i] - levels[i];
      if (Math.abs(delta) > 1e-3) levelsMoving = true;
      levels[i] += delta * kl;
    }

    shared.uTime.value = animTime;
    shared.uScanY.value = reducedMotion ? -10 : scanHeight(animTime);
    heart.scale.setScalar(1 + (reducedMotion ? 0 : heartbeat(animTime) * 0.07));

    if (pendingHover && !dragging) {
      setCanvasHover(pick(pendingHover.x, pendingHover.y));
      pendingHover = null;
    }

    updateHotspots();
    renderer.render(scene, camera);

    // With reduced motion nothing animates on its own, so stop rendering once settled.
    if (reducedMotion && !dragging && !pendingHover && !levelsMoving) {
      const settled =
        Math.abs(yawTarget - yaw) < 1e-4 &&
        view.target.distanceToSquared(goal.target) < 1e-8 &&
        Math.abs(goal.h - view.h) < 1e-5 &&
        Math.abs(goal.w - view.w) < 1e-5;
      if (settled) sleep();
    }
  }

  /* ---------------------------------------------------------------- events */

  function resize() {
    width = Math.max(stage.clientWidth, 1);
    height = Math.max(stage.clientHeight, 1);
    renderer.setSize(width, height, false);
    camera.aspect = width / height;
    camera.updateProjectionMatrix();
    bgUniforms.uRes.value.set(width, height);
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
    lastInteraction = time;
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
        yawVelocity = MathUtils.lerp(yawVelocity, delta / seconds, 0.35);
        lastMoveTime = now;
      }
      lastX = e.clientX;
      lastInteraction = time;
      wake();
    } else if (!dragging && e.pointerType === 'mouse') {
      pendingHover = { x: e.clientX, y: e.clientY };
      wake();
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
    if (!dragMoved && !cancelled) opts.onPick(pick(e.clientX, e.clientY));
    if (performance.now() - lastMoveTime > 90 || cancelled) yawVelocity = 0;
    yawVelocity = MathUtils.clamp(yawVelocity, -6, 6);
    lastInteraction = time;
    wake();
  };
  const onPointerUp = (e: PointerEvent) => endDrag(e, false);
  const onPointerCancel = (e: PointerEvent) => endDrag(e, true);
  const onPointerLeave = () => {
    if (!dragging) {
      pendingHover = null;
      setCanvasHover(null);
    }
  };

  canvas.style.cursor = 'grab';
  canvas.addEventListener('pointerdown', onPointerDown);
  canvas.addEventListener('pointermove', onPointerMove);
  canvas.addEventListener('pointerup', onPointerUp);
  canvas.addEventListener('pointercancel', onPointerCancel);
  canvas.addEventListener('pointerleave', onPointerLeave);

  const onContextLost = (e: Event) => {
    e.preventDefault();
    sleep();
  };
  const onContextRestored = () => wake();
  canvas.addEventListener('webglcontextlost', onContextLost);
  canvas.addEventListener('webglcontextrestored', onContextRestored);

  const resizeObserver = new ResizeObserver(resize);
  resizeObserver.observe(stage);

  const visibilityObserver = new IntersectionObserver(
    (entries) => {
      inView = entries.some((entry) => entry.isIntersecting);
      if (inView) wake();
      else sleep();
    },
    { threshold: 0 },
  );
  visibilityObserver.observe(stage);

  const onVisibility = () => (document.hidden ? sleep() : wake());
  document.addEventListener('visibilitychange', onVisibility);

  resize();
  updateLevelTargets();
  wake();

  return {
    select(region) {
      if (region !== null && !REGION_VIEWS[region]) return;
      selected = region;
      const v = region === null ? FULL_VIEW : REGION_VIEWS[region];
      goal.target.copy(v.target);
      goal.h = v.h;
      goal.w = v.w;
      if (region !== null) {
        yawVelocity = 0;
        yawTarget = yaw + wrapPi(v.yaw - yaw);
      }
      lastInteraction = time;
      updateLevelTargets();
      wake();
    },
    setHover(region) {
      if (region === externalHover) return;
      externalHover = region;
      updateLevelTargets();
      wake();
    },
    dispose() {
      disposed = true;
      sleep();
      resizeObserver.disconnect();
      visibilityObserver.disconnect();
      document.removeEventListener('visibilitychange', onVisibility);
      canvas.removeEventListener('pointerdown', onPointerDown);
      canvas.removeEventListener('pointermove', onPointerMove);
      canvas.removeEventListener('pointerup', onPointerUp);
      canvas.removeEventListener('pointercancel', onPointerCancel);
      canvas.removeEventListener('pointerleave', onPointerLeave);
      canvas.removeEventListener('webglcontextlost', onContextLost);
      canvas.removeEventListener('webglcontextrestored', onContextRestored);
      geometries.forEach((g) => g.dispose());
      materials.forEach((m) => m.dispose());
      renderer.dispose();
      canvas.remove();
    },
  };
}
