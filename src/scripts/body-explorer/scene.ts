/**
 * Interactive holographic human body for the home page "Explore the human body" section.
 *
 * Loaded lazily by BodyExplorer.astro when the section approaches the viewport. The skin, skull and
 * brain are meshed from signed distance fields in a Web Worker; the skeleton, organs, blood vessels
 * and nerves are procedural three.js geometry (anatomy.ts, vessels.ts). Everything is drawn with one
 * additive "hologram" shader. Each body system (systems.ts) has its own brightness, animated on the
 * CPU when a system is chosen or hovered; blood vessels, nerves and the gut also carry pulses of light
 * that travel the way blood, nerve signals and food move. The heart beats and the lungs breathe.
 *
 * Clicks are resolved on the GPU: the body is drawn once more into a tiny 17 x 17 target around the
 * pointer, each system in a flat id colour, and the nearest system to the pointer wins.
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
  Mesh,
  PerspectiveCamera,
  PlaneGeometry,
  Points,
  Scene,
  ShaderMaterial,
  Vector2,
  Vector3,
  WebGLRenderer,
  WebGLRenderTarget,
  type IUniform,
} from 'three';
import { buildDigestive, buildHeart, buildKidneys, buildLungs, buildSkeleton, heartPoint, HEART_POSITION, lungSurface, LUNG_CENTER } from './anatomy';
import { buildAllMeshes, type BodyMeshes } from './meshes';
import type { BodyMeshData } from './sdf';
import {
  breathing,
  CIRCULATION,
  DIGESTIVE,
  GROUP_COUNT,
  heartbeat,
  HEART,
  levelFor,
  LUNGS,
  NERVOUS,
  NEUTRAL,
  REST_LEVELS,
  separateHotspots,
  SKELETON,
  SKIN,
  SYSTEM_COUNT,
  type HotspotSpot,
} from './systems';
import { buildArteries, buildNerves, buildVeins } from './vessels';

export interface BodySceneOptions {
  /** The stage element; the scene sizes itself to it and watches its visibility. */
  stage: HTMLElement;
  /** Element the canvas is appended to. */
  canvasHost: HTMLElement;
  /** Hotspot buttons, each with data-system="0..5" (systems.ts). The scene only positions them. */
  hotspots: HTMLElement[];
  reducedMotion: boolean;
  /** Called when the user clicks a body system (its index) or empty space (null). Clicks on the bare skin are ignored. */
  onPick: (system: number | null) => void;
  /** Called when the mouse hovers a different body system (or leaves them). */
  onHover?: (system: number | null) => void;
  /** Called once, on the first drag. */
  onFirstDrag?: () => void;
}

export interface BodyScene {
  select(system: number | null): void;
  /** Highlight a system from outside the canvas (e.g. hovering a list button). */
  setHover(system: number | null): void;
  dispose(): void;
}

const hex = (h: number) => new Vector3(((h >> 16) & 255) / 255, ((h >> 8) & 255) / 255, (h & 255) / 255);

/** Brand palette (tailwind.config.mjs) as raw sRGB. */
const COLOR = {
  navyTop: hex(0x0f1c36), // navy-700
  navyBottom: hex(0x091224), // navy-800
  navyPale: hex(0xe8ebf2), // navy-50
  teal: hex(0x3fb5b5), // teal-500
  tealMid: hex(0x5fbdc0), // teal-300
  tealLight: hex(0x92d3d5), // teal-200
  tealPale: hex(0xc5e9ea), // teal-100
  tealWhite: hex(0xe8f6f6), // teal-50
  creamWhite: hex(0xfbf6ed), // cream-50
  creamLight: hex(0xf7eedb), // cream-100
  cream: hex(0xf4e3c2), // cream-200
  sand: hex(0xefd5a4), // cream-300
  gold: hex(0xe8c586), // cream-400
  amber: hex(0xe0b468), // cream-500
  white: hex(0xffffff),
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

/** One view per body system, in the order of systems.ts. */
const VIEWS: View[] = [
  { target: new Vector3(0.016, 1.305, 0.03), h: 0.34, w: 0.34, yaw: -0.4 }, // heart, turned to show its left side
  { target: new Vector3(0, 0.87, 0), h: 2.06, w: 1.05, yaw: 0 }, // blood circulation: the whole body
  { target: new Vector3(0, 1.33, 0), h: 0.5, w: 0.46, yaw: 0.3 }, // lungs
  { target: new Vector3(0, 1.38, -0.01), h: 0.98, w: 0.7, yaw: 0.6 }, // brain and nerves
  { target: new Vector3(0, 0.87, 0), h: 2.06, w: 1.05, yaw: 0.45 }, // skeleton
  { target: new Vector3(0, 1.16, 0.02), h: 0.76, w: 0.6, yaw: -0.3 }, // digestive system
];

const UP = new Vector3(0, 1, 0);
const ROTATE_SPEED = 0.0085; // radians per dragged pixel
const PICK_LAYER = 1;
const PICK_SIZE = 17; // css pixels around the pointer drawn by the pick pass
const PICK_RADIUS = 6; // a system this close to the pointer (css px) counts as hit
const HOVER_INTERVAL = 50; // ms between hover picks

/** Hotspot anchors (on or near the organ each system is known by) and the direction they face. */
function hotspotAnchors(): Array<{ p: Vector3; n: Vector3 }> {
  // On the heart's left flank, so the dot does not hide the beating heart in the full-body view. It
  // faces forward, not along the flank (which points mostly up), so it shows from the front.
  const heart = new Vector3(...heartPoint(0.1, 1.3, 1.02));
  const lung = new Vector3(...lungSurface(-1, 0.35, 0.15, 0.92));
  const list: Array<[Vector3, Vector3]> = [
    [heart, new Vector3(0.5, 0, 1)],
    [new Vector3(-0.08, 0.78, 0.042), new Vector3(0, 0, 1)], // femoral artery, right thigh
    [lung, new Vector3(-0.25, 0.1, 1)],
    [new Vector3(0.024, 1.706, 0.036), new Vector3(0.25, 0.55, 0.8)], // front of the brain
    [new Vector3(0.1, 0.526, 0.046), new Vector3(0, 0, 1)], // left kneecap
    [new Vector3(0.06, 1.12, 0.075), new Vector3(0.3, 0, 1)], // stomach
  ];
  return list.map(([p, n]) => ({ p, n: n.normalize() }));
}

/* ------------------------------------------------------------------ shaders */

const HOLO_VERT = /* glsl */ `
#ifdef FLOW
attribute float aFlow;
varying float vFlow;
#endif
varying vec3 vNormalW;
varying vec3 vPosW;
void main() {
  vec4 wp = modelMatrix * vec4(position, 1.0);
  vPosW = wp.xyz;
  vNormalW = normalize(mat3(modelMatrix) * normal);
  #ifdef FLOW
  vFlow = aFlow;
  #endif
  gl_Position = projectionMatrix * viewMatrix * wp;
}`;

const HOLO_FRAG = /* glsl */ `
uniform vec3 uColor;
uniform vec3 uHighlight;
uniform float uBase;
uniform float uFresnelPow;
uniform float uStrength;
uniform float uLevel;
uniform float uPulse;
uniform float uLines;
uniform float uSelMix;
uniform float uTime;
uniform float uScanY;
uniform float uIntro;
#ifdef FLOW
uniform float uFlowAmp;
uniform float uFlowFreq;
uniform float uFlowSpeed;
uniform float uFlowSharp;
varying float vFlow;
#endif
varying vec3 vNormalW;
varying vec3 vPosW;
void main() {
  vec3 n = normalize(vNormalW);
  vec3 v = normalize(cameraPosition - vPosW);
  float fres = pow(1.0 - abs(dot(n, v)), uFresnelPow);
  float sel = clamp(uLevel - 1.0, 0.0, 1.0);
  float lines = mix(1.0, 0.8 + 0.2 * sin(vPosW.y * 620.0 - uTime * 2.4), uLines);
  float band = exp(-pow((vPosW.y - uScanY) * 16.0, 2.0));
  float reveal = 1.0 - smoothstep(uIntro - 0.05, uIntro, vPosW.y);
  float edge = exp(-pow((vPosW.y - uIntro) * 42.0, 2.0));
  float flow = 0.0;
  #ifdef FLOW
  // A pulse with a sharp front and a fading tail, moving towards increasing aFlow.
  float ph = fract(vFlow * uFlowFreq - uTime * uFlowSpeed);
  flow = pow(ph, uFlowSharp) * (1.0 - smoothstep(0.96, 1.0, ph)) * uFlowAmp;
  #endif
  vec3 col = mix(uColor, uHighlight, clamp(sel * uSelMix + band * 0.45 + flow * 0.35, 0.0, 1.0));
  float k = (uBase + fres) * lines * uLevel * uPulse * (1.0 + flow) + band * (0.07 + 0.45 * fres);
  vec3 outColor = col * k * uStrength * reveal + uHighlight * edge * 0.55 * uStrength;
  gl_FragColor = vec4(outColor, 1.0);
}`;

/** Pick pass: each system in a flat grey (28 * (id + 1)), thin parts inflated so they are easier to hit. */
const PICK_VERT = /* glsl */ `
uniform float uInflate;
void main() {
  gl_Position = projectionMatrix * modelViewMatrix * vec4(position + normal * uInflate, 1.0);
}`;

const PICK_FRAG = /* glsl */ `
uniform float uId;
void main() { gl_FragColor = vec4(uId * 28.0 / 255.0, 0.0, 0.0, 1.0); }`;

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

interface Flow {
  /** extra brightness at the front of a pulse */
  amp: number;
  /** pulses per metre of vessel */
  freq: number;
  /** pulses passing a point per second */
  speed: number;
  /** how sharp the front of a pulse is */
  sharp: number;
}

interface HoloParams {
  /** body system (systems.ts), NEUTRAL or SKIN: sets the brightness the material follows */
  group: number;
  color: Vector3;
  highlight: Vector3;
  base: number;
  fresnelPow: number;
  strength: number;
  /** horizontal scan lines (the skin only) */
  lines?: number;
  /** how far a selected system shifts towards the highlight colour (0..1) */
  selMix?: number;
  /** travelling pulses of light along the geometry's aFlow attribute */
  flow?: Flow;
}

interface Part {
  mesh: Mesh;
  group: number;
  holo: ShaderMaterial;
  /** flat-colour material for the pick pass, or null if the part cannot be picked */
  pick: ShaderMaterial | null;
}

/* ------------------------------------------------------------------ scene */

export async function createBodyScene(opts: BodySceneOptions): Promise<BodyScene> {
  const { stage, canvasHost, reducedMotion } = opts;
  const coarse = window.matchMedia('(pointer: coarse)').matches;
  // Dev only: `?bx-capture` on `astro dev` lets scripts/capture-body-turntable.mjs render the
  // pre-rendered turntable (turntable.ts) from this exact scene. Always false in production builds.
  const capture = import.meta.env.DEV && new URLSearchParams(window.location.search).has('bx-capture');

  const canvas = document.createElement('canvas');
  let renderer: WebGLRenderer;
  try {
    // A software-only WebGL (no GPU) would crawl at a few frames per second; refusing it here sends
    // the visitor to the smooth pre-rendered turntable instead. The capture tool renders in software.
    renderer = new WebGLRenderer({
      canvas,
      antialias: true,
      alpha: false,
      powerPreference: 'high-performance',
      failIfMajorPerformanceCaveat: !capture,
    });
  } catch (error) {
    throw new Error(`WebGL unavailable: ${String(error)}`);
  }

  // Start meshing the skin now that WebGL is known to work; the rest is built while the worker runs.
  const meshesReady = buildMeshes(coarse ? 0.0095 : 0.0085);
  renderer.outputColorSpace = LinearSRGBColorSpace;
  const pixelRatio = () => Math.min(window.devicePixelRatio || 1, coarse ? 1.75 : 2);
  const dpr = pixelRatio();
  renderer.setPixelRatio(dpr);
  canvasHost.appendChild(canvas);

  const scene = new Scene();
  const camera = new PerspectiveCamera(30, 1, 0.05, 40);

  // Uniforms shared by every hologram material.
  const shared: Record<'uTime' | 'uScanY' | 'uIntro', IUniform<number>> = {
    uTime: { value: 0 },
    uScanY: { value: -10 },
    uIntro: { value: reducedMotion ? 2.4 : -0.1 },
  };
  // Brightness of each group (the body systems, the kidneys, the skin), shared by its materials.
  const levels: Array<IUniform<number>> = REST_LEVELS.map((value) => ({ value }));
  const levelTargets = REST_LEVELS.slice();

  const materials: ShaderMaterial[] = [];
  const geometries: BufferGeometry[] = [];
  const track = <T extends BufferGeometry>(g: T) => (geometries.push(g), g);

  const fromData = (data: BodyMeshData) => {
    const g = new BufferGeometry();
    g.setAttribute('position', new BufferAttribute(data.positions, 3));
    g.setAttribute('normal', new BufferAttribute(data.normals, 3));
    g.setIndex(new BufferAttribute(data.indices, 1));
    return g;
  };

  const flowMaterials: Array<{ material: ShaderMaterial; amp: number }> = [];
  const holo = (p: HoloParams) => {
    const uniforms: Record<string, IUniform> = {
      ...shared,
      uLevel: levels[p.group],
      uPulse: { value: 1 },
      uColor: { value: p.color },
      uHighlight: { value: p.highlight },
      uBase: { value: p.base },
      uFresnelPow: { value: p.fresnelPow },
      uStrength: { value: p.strength },
      uLines: { value: p.lines ?? 0 },
      uSelMix: { value: p.selMix ?? 0.4 },
    };
    if (p.flow) {
      Object.assign(uniforms, {
        // Nothing travels with reduced motion: the vessels are drawn evenly lit.
        uFlowAmp: { value: reducedMotion ? 0 : p.flow.amp },
        uFlowFreq: { value: p.flow.freq },
        uFlowSpeed: { value: p.flow.speed },
        uFlowSharp: { value: p.flow.sharp },
      });
    }
    const m = new ShaderMaterial({
      uniforms,
      defines: p.flow ? { FLOW: '' } : {},
      vertexShader: HOLO_VERT,
      fragmentShader: HOLO_FRAG,
      transparent: true,
      depthWrite: false,
      depthTest: false,
      blending: AdditiveBlending,
      side: FrontSide,
    });
    materials.push(m);
    if (p.flow) flowMaterials.push({ material: m, amp: p.flow.amp });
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
  const beam = new Mesh(beamGeometry, beamMaterial);
  scene.add(beam);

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

  /* ---------------------------------------------------------------- the body */

  const ARTERY_FLOW: Flow = { amp: 1.4, freq: 7, speed: 2.2, sharp: 3 };
  const mat = {
    skin: holo({ group: SKIN, color: COLOR.teal, highlight: COLOR.tealPale, base: 0.055, fresnelPow: 2.3, strength: 0.9, lines: 1, selMix: 0.75 }),
    kidney: holo({ group: NEUTRAL, color: COLOR.cream, highlight: COLOR.creamWhite, base: 0.12, fresnelPow: 1.4, strength: 0.25 }),
    bone: holo({ group: SKELETON, color: COLOR.navyPale, highlight: COLOR.white, base: 0.08, fresnelPow: 1.5, strength: 0.32 }),
    heart: holo({ group: HEART, color: COLOR.amber, highlight: COLOR.gold, base: 0.2, fresnelPow: 1.3, strength: 0.46 }),
    coronary: holo({ group: HEART, color: COLOR.gold, highlight: COLOR.creamLight, base: 0.6, fresnelPow: 1, strength: 0.42, flow: ARTERY_FLOW }),
    artery: holo({ group: CIRCULATION, color: COLOR.amber, highlight: COLOR.gold, base: 0.5, fresnelPow: 1.3, strength: 0.34, flow: ARTERY_FLOW }),
    vein: holo({ group: CIRCULATION, color: COLOR.tealMid, highlight: COLOR.tealLight, base: 0.5, fresnelPow: 1.3, strength: 0.32, flow: { amp: 1, freq: 6, speed: 1.1, sharp: 3 } }),
    lung: holo({ group: LUNGS, color: COLOR.tealPale, highlight: COLOR.tealWhite, base: 0.03, fresnelPow: 2, strength: 0.3 }),
    airway: holo({ group: LUNGS, color: COLOR.tealWhite, highlight: COLOR.white, base: 0.35, fresnelPow: 1.2, strength: 0.32 }),
    brain: holo({ group: NERVOUS, color: COLOR.tealWhite, highlight: COLOR.white, base: 0.12, fresnelPow: 1.5, strength: 0.42 }),
    nerve: holo({ group: NERVOUS, color: COLOR.tealWhite, highlight: COLOR.white, base: 0.4, fresnelPow: 1.2, strength: 0.3, flow: { amp: 2.5, freq: 1.6, speed: 2, sharp: 10 } }),
    gut: holo({ group: DIGESTIVE, color: COLOR.sand, highlight: COLOR.cream, base: 0.12, fresnelPow: 1.4, strength: 0.27, flow: { amp: 0.35, freq: 10, speed: 0.35, sharp: 2 } }),
    digestiveOrgan: holo({ group: DIGESTIVE, color: COLOR.sand, highlight: COLOR.cream, base: 0.1, fresnelPow: 1.4, strength: 0.26 }),
  };

  const body = new Group();
  scene.add(body);
  // The heart and the lungs sit in their own groups so they can beat and breathe in place.
  const heartGroup = new Group();
  heartGroup.position.set(...HEART_POSITION);
  const lungGroup = new Group();
  lungGroup.position.set(...LUNG_CENTER);
  body.add(heartGroup, lungGroup);

  const parts: Part[] = [];
  /**
   * Adds a mesh. `pickOrder` > 0 makes it pickable; where systems overlap on screen the one with the
   * higher order wins (organs over vessels over bones over nerves), and `inflate` (metres) widens
   * thin parts in the pick pass so they are easier to hit.
   */
  const add = (parent: Group, geometry: BufferGeometry, material: ShaderMaterial, group: number, pickOrder = 0, inflate = 0) => {
    track(geometry);
    geometry.computeBoundingSphere();
    const mesh = new Mesh(geometry, material);
    parent.add(mesh);
    let pick: ShaderMaterial | null = null;
    if (pickOrder > 0) {
      pick = new ShaderMaterial({
        uniforms: { uId: { value: group + 1 }, uInflate: { value: inflate } },
        vertexShader: PICK_VERT,
        fragmentShader: PICK_FRAG,
        depthTest: false,
        depthWrite: false,
        side: DoubleSide,
      });
      materials.push(pick);
      mesh.renderOrder = pickOrder; // harmless for the additive pass, decisive for the pick pass
      mesh.layers.enable(PICK_LAYER);
    }
    parts.push({ mesh, group, holo: material, pick });
    return mesh;
  };

  add(body, buildSkeleton(), mat.bone, SKELETON, 3);
  const heartParts = buildHeart();
  add(heartGroup, heartParts.chambers, mat.heart, HEART, 9);
  add(heartGroup, heartParts.coronaries, mat.coronary, HEART, 9, 0.002);
  add(body, buildArteries(), mat.artery, CIRCULATION, 5, 0.005);
  add(body, buildVeins(), mat.vein, CIRCULATION, 4, 0.005);
  const lungParts = buildLungs();
  add(lungGroup, lungParts.surfaces, mat.lung, LUNGS, 8);
  add(lungGroup, lungParts.airways, mat.airway, LUNGS, 8, 0.002);
  add(body, buildNerves(), mat.nerve, NERVOUS, 2, 0.004);
  const digestive = buildDigestive();
  add(body, digestive.tract, mat.gut, DIGESTIVE, 7, 0.002);
  add(body, digestive.organs, mat.digestiveOrgan, DIGESTIVE, 7);
  add(body, buildKidneys(), mat.kidney, NEUTRAL);

  const meshes = await meshesReady;
  add(body, fromData(meshes.skull), mat.bone, SKELETON, 3);
  add(body, fromData(meshes.brain), mat.brain, NERVOUS, 6);
  add(body, fromData(meshes.skin), mat.skin, SKIN, 1);

  const anchors = hotspotAnchors();
  const hotspotEls = new Map<number, HTMLElement>();
  opts.hotspots.forEach((el) => hotspotEls.set(Number(el.dataset.system), el));
  const hotspotState = new Map<number, { transform: string; hidden: boolean; flip: boolean; hover: boolean }>();

  const pickTarget = new WebGLRenderTarget(PICK_SIZE, PICK_SIZE);
  const pickPixels = new Uint8Array(PICK_SIZE * PICK_SIZE * 4);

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
  let lastHoverPick = 0;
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

  function fitDistance(h: number, w: number): number {
    const tanHalf = Math.tan(MathUtils.degToRad(camera.fov) / 2);
    return Math.max(h / 2 / tanHalf, w / 2 / (tanHalf * camera.aspect));
  }

  function updateLevelTargets() {
    const hovered = canvasHover ?? externalHover;
    for (let g = 0; g < GROUP_COUNT; g++) levelTargets[g] = levelFor(g, selected, hovered);
  }

  /** Draws the pickable parts in their id colours into `target` and reads back w x h pixels. */
  function renderIds(target: WebGLRenderTarget, pixels: Uint8Array, w: number, h: number) {
    for (const p of parts) if (p.pick) p.mesh.material = p.pick;
    camera.layers.set(PICK_LAYER);
    renderer.setRenderTarget(target);
    renderer.render(scene, camera);
    renderer.readRenderTargetPixels(target, 0, 0, w, h, pixels);
    renderer.setRenderTarget(null);
    camera.layers.set(0);
    for (const p of parts) p.mesh.material = p.holo;
  }

  /**
   * The body system under a viewport point: the nearest one within PICK_RADIUS pixels, else SKIN if
   * the pointer is on the body's outline, else null.
   */
  function pick(clientX: number, clientY: number): number | null {
    const rect = canvas.getBoundingClientRect();
    if (!rect.width || !rect.height) return null;
    const half = (PICK_SIZE - 1) / 2;
    camera.setViewOffset(rect.width, rect.height, clientX - rect.left - half - 0.5, clientY - rect.top - half - 0.5, PICK_SIZE, PICK_SIZE);
    renderIds(pickTarget, pickPixels, PICK_SIZE, PICK_SIZE);
    camera.clearViewOffset();
    let best: number | null = null;
    let bestDistance = Infinity;
    let onSkin = false;
    for (let j = 0; j < PICK_SIZE; j++) {
      for (let i = 0; i < PICK_SIZE; i++) {
        const value = pickPixels[(j * PICK_SIZE + i) * 4];
        if (!value) continue;
        const id = Math.round(value / 28) - 1;
        const d = Math.hypot(i - half, j - half);
        if (id === SKIN) onSkin ||= d <= 2;
        else if (id >= 0 && id < SYSTEM_COUNT && d <= PICK_RADIUS && d < bestDistance) {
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
    updateLevelTargets();
    opts.onHover?.(system);
  }

  /* ---------------------------------------------------------------- loop */

  // A plain requestAnimationFrame loop. (renderer.setAnimationLoop(null) called from inside its own
  // callback leaves three.js asking for frames, and the next wake would then run the loop twice.)
  let frameId = 0;
  function frame() {
    frameId = 0;
    if (!running) return;
    tick();
    if (running && !frameId) frameId = requestAnimationFrame(frame);
  }

  function wake() {
    if (running || disposed || !inView || document.hidden) return;
    running = true;
    lastFrame = performance.now();
    frameId = requestAnimationFrame(frame);
  }

  function sleep() {
    if (!running) return;
    running = false;
    if (frameId) cancelAnimationFrame(frameId);
    frameId = 0;
  }

  function updateHotspots() {
    const spots: (HotspotSpot & { el: HTMLElement })[] = [];
    for (const [system, el] of hotspotEls) {
      const anchor = anchors[system];
      if (!anchor) continue;
      tmp.copy(anchor.p).applyMatrix4(body.matrixWorld);
      tmpN.copy(anchor.n).transformDirection(body.matrixWorld);
      toCam.copy(camera.position).sub(tmp).normalize();
      const facing = tmpN.dot(toCam);
      tmp.project(camera);
      const x = (tmp.x * 0.5 + 0.5) * width;
      const y = (-tmp.y * 0.5 + 0.5) * height;
      const hidden = !introDone || facing < 0.12 || tmp.z > 1 || x < 14 || x > width - 14 || y < 14 || y > height - 14;
      spots.push({ system, el, x, y, facing, hidden });
    }
    // One hovered system, as for the brightness: the body under the pointer first, else the point or the list.
    const hovered = canvasHover ?? externalHover;
    separateHotspots(spots, selected, hovered);
    for (const { system, el, x, y, hidden } of spots) {
      const flip = x > width * 0.58;
      // Hovering a system (on the body, on its point or in the list) also enlarges its point and shows its name.
      const hover = system === hovered;
      const transform = `translate3d(${x.toFixed(1)}px, ${y.toFixed(1)}px, 0)`;
      // Touch the page only when something changed.
      const prev = hotspotState.get(system);
      if (!prev || prev.transform !== transform) el.style.transform = transform;
      if (!prev || prev.hidden !== hidden) el.toggleAttribute('data-hidden', hidden);
      if (!prev || prev.flip !== flip) el.classList.toggle('is-flip', flip);
      if (!prev || prev.hover !== hover) el.classList.toggle('is-hover', hover);
      hotspotState.set(system, { transform, hidden, flip, hover });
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

    // A hovered system (on the body, on its point or in the list) holds the idle spin: the hover is picked
    // only when the mouse moves, so the part under a still mouse has to stay there, together with its glow,
    // its name and the pointer cursor. The spin comes back 2.5 s after the hover ends.
    if (canvasHover !== null || externalHover !== null) lastInteraction = time;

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

    // Heartbeat and breathing.
    const beat = reducedMotion ? 0 : heartbeat(animTime);
    const breath = reducedMotion ? 0 : breathing(animTime);
    heartGroup.scale.setScalar(1 + beat * 0.07);
    lungGroup.scale.set(1 + 0.03 * breath, 1 + 0.015 * breath, 1 + 0.03 * breath);
    mat.heart.uniforms.uPulse.value = 1 + 0.35 * beat;
    mat.coronary.uniforms.uPulse.value = 0.75 + 0.45 * beat;
    mat.artery.uniforms.uPulse.value = 1 + 0.12 * beat;
    mat.lung.uniforms.uPulse.value = 1 + 0.15 * breath;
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

    // Hover, picked with this frame's camera and before the brightness below follows it.
    if (pendingHover && !dragging && now - lastHoverPick >= HOVER_INTERVAL) {
      const hit = pick(pendingHover.x, pendingHover.y);
      setCanvasHover(hit === SKIN ? null : hit);
      pendingHover = null;
      lastHoverPick = now;
    }

    // System brightness.
    const kl = damp(reducedMotion ? 60 : 6, dt);
    let levelsMoving = false;
    for (let g = 0; g < GROUP_COUNT; g++) {
      const delta = levelTargets[g] - levels[g].value;
      if (Math.abs(delta) > 1e-3) levelsMoving = true;
      levels[g].value += delta * kl;
    }

    shared.uTime.value = animTime;
    shared.uScanY.value = reducedMotion ? -10 : scanHeight(animTime);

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
    const ratio = pixelRatio();
    if (ratio !== renderer.getPixelRatio()) {
      renderer.setPixelRatio(ratio);
      bgUniforms.uDpr.value = ratio;
      dustMaterial.uniforms.uDpr.value = ratio;
    }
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
    if (!dragMoved && !cancelled) {
      const hit = pick(e.clientX, e.clientY);
      if (hit !== SKIN) opts.onPick(hit);
    }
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
      wake(); // the loop may be asleep (reduced motion); let the glow fade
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

  // Browser zoom or a move to another screen can change the pixel density without changing the
  // stage's size, which the ResizeObserver does not report.
  let densityQuery: MediaQueryList | null = null;
  const onDensityChange = () => {
    if (disposed) return;
    watchDensity();
    resize();
  };
  function watchDensity() {
    densityQuery?.removeEventListener('change', onDensityChange);
    densityQuery = window.matchMedia(`(resolution: ${window.devicePixelRatio || 1}dppx)`);
    densityQuery.addEventListener('change', onDensityChange);
  }
  watchDensity();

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

  if (capture) {
    // Freezes the hologram at rest (intro finished, no scan band, pulses, heartbeat or float) and
    // renders it on black, framed exactly as tick() frames FULL_VIEW, so the frames can be added back
    // over the stage background with 'lighter' blending. Positions are fractions of the frame size.
    const projectNow = (p: Vector3): [number, number] => {
      tmp.copy(p).project(camera);
      return [tmp.x * 0.5 + 0.5, -tmp.y * 0.5 + 0.5];
    };
    let frozen = false;
    const freeze = () => {
      if (frozen) return;
      frozen = true;
      sleep();
      disposed = true; // keep resize/visibility events from restarting the loop
      resizeObserver.disconnect();
      visibilityObserver.disconnect();
      renderer.setPixelRatio(1);
      renderer.setClearColor(0x000000, 1);
      background.visible = false;
      dust.visible = false;
      shared.uIntro.value = 2.4;
      shared.uScanY.value = -10;
      shared.uTime.value = 0;
      flowMaterials.forEach(({ material }) => (material.uniforms.uFlowAmp.value = 0));
      parts.forEach((p) => (p.holo.uniforms.uPulse.value = 1));
      heartGroup.scale.setScalar(1);
      lungGroup.scale.setScalar(1);
      body.position.y = 0;
    };
    Object.assign(window, {
      __bxCapture: {
        meta: () => ({
          fullView: { h: FULL_VIEW.h, w: FULL_VIEW.w },
          views: VIEWS.map((v) => ({ h: v.h, w: v.w, yaw: v.yaw })),
          restLevels: REST_LEVELS,
        }),
        /**
         * One frame of w x h pixels at body rotation `yaw`: 'composite' is every system at its resting
         * brightness with the skin; a number is that system alone at brightness 1; 'base' is the
         * platform and beam; 'ids' is the pick pass as a string of system ids ('.' for none, '7' for
         * the skin). `crop` ([x, y, width, height] in pixels of the frame) renders only that part.
         */
        frame(yaw: number, w: number, h: number, layer: 'composite' | 'base' | 'ids' | number, crop?: [number, number, number, number]) {
          freeze();
          const [cx, cy, cw, ch] = crop ?? [0, 0, w, h];
          renderer.setSize(cw, ch, false);
          camera.clearViewOffset();
          camera.aspect = w / h;
          camera.updateProjectionMatrix();
          const system = typeof layer === 'number' ? layer : null;
          platform.visible = layer === 'base';
          beam.visible = layer === 'base';
          body.visible = layer !== 'base';
          for (const p of parts) p.mesh.visible = system === null || p.group === system;
          for (let g = 0; g < GROUP_COUNT; g++) levels[g].value = system === null ? REST_LEVELS[g] : 1;
          body.rotation.y = yaw;
          body.updateMatrixWorld();
          const distance = fitDistance(FULL_VIEW.h, FULL_VIEW.w);
          worldTarget.copy(FULL_VIEW.target).applyAxisAngle(UP, yaw);
          camera.position.set(worldTarget.x, worldTarget.y + distance * 0.07, worldTarget.z + distance);
          camera.lookAt(worldTarget);
          camera.updateMatrixWorld();
          if (layer === 'ids') {
            // Without multisampling every pixel holds exactly one id (or none).
            const target = new WebGLRenderTarget(w, h);
            const pixels = new Uint8Array(w * h * 4);
            renderIds(target, pixels, w, h);
            target.dispose();
            let mask = '';
            for (let y = h - 1; y >= 0; y--) {
              for (let x = 0; x < w; x++) {
                const id = Math.round(pixels[(y * w + x) * 4] / 28) - 1;
                mask += id < 0 ? '.' : String(id);
              }
            }
            return { mask };
          }
          // Positions are fractions of the whole frame, so they are taken before any crop.
          const hotspots = anchors.map((anchor) => {
            tmp.copy(anchor.p).applyMatrix4(body.matrixWorld);
            tmpN.copy(anchor.n).transformDirection(body.matrixWorld);
            toCam.copy(camera.position).sub(tmp).normalize();
            const facing = tmpN.dot(toCam);
            return [...projectNow(tmp), facing];
          });
          const targets = VIEWS.map((v) => projectNow(v.target.clone().applyMatrix4(body.matrixWorld)));
          if (crop) camera.setViewOffset(w, h, cx, cy, cw, ch);
          renderer.render(scene, camera);
          const png = canvas.toDataURL('image/png');
          camera.clearViewOffset();
          return { png, hotspots, targets };
        },
      },
    });
  }

  return {
    select(system) {
      if (system !== null && !VIEWS[system]) return;
      selected = system;
      const v = system === null ? FULL_VIEW : VIEWS[system];
      goal.target.copy(v.target);
      goal.h = v.h;
      goal.w = v.w;
      if (system !== null) {
        yawVelocity = 0;
        yawTarget = yaw + wrapPi(v.yaw - yaw);
      }
      lastInteraction = time;
      updateLevelTargets();
      wake();
    },
    setHover(system) {
      if (system === externalHover) return;
      externalHover = system;
      updateLevelTargets();
      wake();
    },
    dispose() {
      disposed = true;
      sleep();
      resizeObserver.disconnect();
      densityQuery?.removeEventListener('change', onDensityChange);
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
      pickTarget.dispose();
      renderer.dispose();
      canvas.remove();
    },
  };
}
