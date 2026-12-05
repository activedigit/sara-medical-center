/**
 * Procedural skeleton and organs that sit inside the holographic skin: the bones, a four-chambered
 * heart with its coronary arteries, the lungs with the airway tree, the digestive tract and the
 * kidneys. Blood vessels and nerves are in vessels.ts.
 * Same coordinate system as sdf.ts (metres, y up, feet on y = 0, facing +z, person's left = +x).
 */
import { BufferGeometry, CapsuleGeometry, CatmullRomCurve3, Euler, Matrix4, Quaternion, SphereGeometry, TorusGeometry, TubeGeometry, Vector3 } from 'three';
import { growBranches, merge, normalize, random, shapedSphere, tree, tube, type Branch, type V3 } from './tube';

const UP = new Vector3(0, 1, 0);

function bone(a: V3, b: V3, radius: number, radial = 8): BufferGeometry {
  const va = new Vector3(...a);
  const vb = new Vector3(...b);
  const dir = vb.clone().sub(va);
  const length = Math.max(dir.length(), 1e-4);
  const geometry = new CapsuleGeometry(radius, length, 3, radial);
  const q = new Quaternion().setFromUnitVectors(UP, dir.normalize());
  geometry.applyMatrix4(new Matrix4().compose(va.add(vb).multiplyScalar(0.5), q, new Vector3(1, 1, 1)));
  return geometry;
}

function blob(c: V3, r: V3, segments = 16, rotation?: Euler): BufferGeometry {
  const geometry = new SphereGeometry(1, segments, Math.max(6, Math.round(segments * 0.7)));
  geometry.scale(r[0], r[1], r[2]);
  if (rotation) geometry.applyMatrix4(new Matrix4().makeRotationFromEuler(rotation));
  geometry.translate(c[0], c[1], c[2]);
  return geometry;
}

function curve(points: V3[], radius: number, segments = 24, radial = 5): BufferGeometry {
  const path = new CatmullRomCurve3(points.map((p) => new Vector3(...p)));
  return new TubeGeometry(path, segments, radius, radial, false);
}

const smoothstep = (a: number, b: number, x: number) => {
  const t = Math.min(Math.max((x - a) / (b - a), 0), 1);
  return t * t * (3 - 2 * t);
};

/* ------------------------------------------------------------------ skeleton */

/** Depth of the spine axis: lumbar curve forward, thoracic curve backward. */
export function spineZ(y: number): number {
  if (y < 1.15) return -0.038 + 0.01 * Math.sin((Math.PI * (y - 0.99)) / 0.16);
  return -0.038 - 0.016 * Math.sin((Math.PI * Math.min(y - 1.15, 0.36)) / 0.36);
}

/** Radius of the vertebral bodies at height y (thoracic and lumbar spine). */
export const vertebraRadius = (y: number) => 0.0172 - ((y - 0.995) / 0.455) * 0.0062;

const RIB_WIDTH = [0.62, 0.76, 0.86, 0.93, 0.98, 1, 1, 0.99, 0.96, 0.92, 0.86, 0.8];

/** Centre line of rib `i` (0 = top) on side `s`, from the spine round to the front. */
export function ribPath(i: number, s: number): V3[] {
  const w = RIB_WIDTH[i];
  const yb = 1.448 - i * 0.0215;
  const zb = spineZ(yb);
  const drop = 0.03 + i * 0.006;
  const front = i < 7 ? 1 : 0.9; // the lower ribs curve back under the chest muscles
  const pts: V3[] = [
    [s * 0.016, yb, zb - 0.004],
    [s * 0.07 * w, yb + 0.004, zb - 0.02],
    [s * 0.126 * w, yb - drop * 0.35, -0.012],
    [s * 0.116 * w, yb - drop * 0.75, 0.05 * w * front],
  ];
  if (i < 10) pts.push([s * (i < 7 ? 0.03 : 0.062) * w, yb - drop, 0.082 * w * front]);
  return pts;
}

export function buildSkeleton(): BufferGeometry {
  const parts: BufferGeometry[] = [];

  // The skull is meshed from a signed distance field (head-sdf.ts). Cervical spine:
  for (let i = 0; i < 7; i++) {
    const y = 1.462 + i * 0.0145;
    parts.push(bone([0, y, -0.016], [0, y + 0.005, -0.016], 0.0084));
    parts.push(bone([0, y + 0.004, -0.024], [0, y - 0.002, -0.036], 0.0032, 6));
  }

  // Thoracic and lumbar spine with spinous processes.
  for (let i = 0; i < 17; i++) {
    const t = i / 16;
    const y = 0.995 + t * 0.455;
    const z = spineZ(y);
    const r = 0.0172 - t * 0.0062;
    parts.push(bone([0, y, z], [0, y + 0.011, z], r));
    parts.push(bone([0, y + 0.006, z - r], [0, y - 0.006, z - r - 0.017], 0.0042, 6));
  }

  // Twelve pairs of ribs.
  for (let i = 0; i < 12; i++) {
    for (const s of [1, -1]) parts.push(curve(ribPath(i, s), i < 2 ? 0.0062 : 0.0055, 26, 5));
  }

  // Sternum and clavicles.
  parts.push(bone([0, 1.425, 0.058], [0, 1.25, 0.08], 0.0095));
  for (const s of [1, -1]) {
    parts.push(curve([[s * 0.018, 1.43, 0.05], [s * 0.06, 1.44, 0.036], [s * 0.11, 1.444, 0.024], [s * 0.15, 1.44, 0.006], [s * 0.172, 1.436, -0.004]], 0.0062, 20, 6));
    // Scapula: a thin plate lying on the back of the rib cage, its outer edge turned forward.
    parts.push(blob([s * 0.082, 1.36, -0.062], [0.042, 0.06, 0.006], 12, new Euler(0, -s * 0.4, s * 0.12)));
  }

  // Pelvis: iliac wings, pelvic ring, sacrum.
  for (const s of [1, -1]) {
    parts.push(blob([s * 0.08, 1.0, -0.016], [0.058, 0.05, 0.01], 16, new Euler(0.2, -s * 0.75, s * -0.28)));
  }
  const ring = new TorusGeometry(0.062, 0.0135, 8, 30);
  ring.rotateX(Math.PI / 2 - 0.35);
  ring.scale(1.25, 1, 0.85);
  ring.translate(0, 0.948, 0.004);
  parts.push(ring);
  parts.push(bone([0, 0.996, -0.042], [0, 0.93, -0.052], 0.016));

  // Arms and hands.
  for (const s of [1, -1]) {
    parts.push(blob([s * 0.186, 1.405, -0.008], [0.021, 0.021, 0.021], 12));
    parts.push(bone([s * 0.19, 1.39, -0.008], [s * 0.25, 1.15, -0.02], 0.0105));
    parts.push(blob([s * 0.253, 1.135, -0.02], [0.019, 0.012, 0.014], 12));
    parts.push(bone([s * 0.258, 1.12, -0.01], [s * 0.305, 0.9, 0.016], 0.0068));
    parts.push(bone([s * 0.25, 1.125, -0.03], [s * 0.297, 0.9, -0.004], 0.0062));
    parts.push(blob([s * 0.306, 0.882, 0.008], [0.012, 0.012, 0.02], 10));
    for (let j = 0; j < 4; j++) {
      const z = -0.006 + j * 0.0095;
      const len = 0.088 - Math.abs(j - 1.4) * 0.012;
      parts.push(bone([s * 0.31, 0.866, z], [s * 0.318, 0.866 - len, z * 1.18], 0.0042, 6));
    }
    parts.push(bone([s * 0.306, 0.866, 0.03], [s * 0.315, 0.812, 0.058], 0.0048, 6));
  }

  // Legs and feet.
  for (const s of [1, -1]) {
    parts.push(blob([s * 0.072, 0.935, 0], [0.02, 0.02, 0.02], 12));
    parts.push(bone([s * 0.072, 0.935, 0], [s * 0.11, 0.915, 0], 0.011));
    parts.push(bone([s * 0.108, 0.912, 0], [s * 0.1, 0.545, 0.002], 0.0135));
    parts.push(blob([s * 0.1, 0.53, 0], [0.026, 0.017, 0.022], 12));
    parts.push(blob([s * 0.1, 0.525, 0.034], [0.015, 0.019, 0.008], 10));
    parts.push(bone([s * 0.1, 0.505, 0.004], [s * 0.108, 0.098, -0.012], 0.0125));
    parts.push(bone([s * 0.123, 0.49, -0.012], [s * 0.128, 0.1, -0.02], 0.0065));
    parts.push(blob([s * 0.11, 0.075, -0.012], [0.016, 0.012, 0.02], 10));
    parts.push(blob([s * 0.11, 0.04, -0.034], [0.016, 0.018, 0.026], 10));
    for (let j = 0; j < 5; j++) {
      parts.push(bone([s * (0.094 + j * 0.0095), 0.052, 0], [s * (0.093 + j * 0.012), 0.023, 0.106 - j * 0.008], 0.0042, 6));
    }
  }

  return merge(parts, false);
}

/* ------------------------------------------------------------------ heart */

/** Centre of the ventricles. The heart meshes are built around it so they can beat in place. */
export const HEART_POSITION: V3 = [0.022, 1.292, 0.034];
const HEART_AXIS = normalize([0.55, -0.7, 0.45]); // from the base down to the apex: left, down, forward
const HEART_HALF_LENGTH = 0.054;
const HEART_RADIUS = 0.039;
// Frame of the ventricles: Y towards the base, Z the front (perpendicular to the axis), X = Y x Z.
const HY = new Vector3(-HEART_AXIS[0], -HEART_AXIS[1], -HEART_AXIS[2]);
const HZ = new Vector3(0, 0, 1).addScaledVector(HY, -HY.z).normalize();
const HX = new Vector3().crossVectors(HY, HZ);
const H = new Vector3(...HEART_POSITION);

/**
 * A point of the ventricles: u from -1 (apex) to 1 (base); theta round the long axis, 0 at the front,
 * positive towards the person's left; `scale` 1 on the surface.
 */
export function heartPoint(u: number, theta: number, scale = 1): V3 {
  const r = HEART_RADIUS * Math.sqrt(Math.max(0, 1 - u * u)) * (1 + 0.22 * u) * scale;
  const p = H.clone()
    .addScaledVector(HX, r * Math.sin(theta))
    .addScaledVector(HY, u * HEART_HALF_LENGTH)
    .addScaledVector(HZ, 0.82 * r * Math.cos(theta));
  return [p.x, p.y, p.z];
}

export interface HeartParts {
  /** ventricles, atria and auricles */
  chambers: BufferGeometry;
  /** coronary arteries on its surface, with aFlow */
  coronaries: BufferGeometry;
}

/** The heart, centred on HEART_POSITION (place the meshes there). */
export function buildHeart(): HeartParts {
  const ventricles = shapedSphere((x, y, z) => {
    const p = H.clone();
    const k = 1 + 0.22 * y;
    p.addScaledVector(HX, HEART_RADIUS * k * x).addScaledVector(HY, HEART_HALF_LENGTH * y).addScaledVector(HZ, 0.82 * HEART_RADIUS * k * z);
    return [p.x, p.y, p.z];
  }, 36, 26);
  const chambers = merge(
    [
      ventricles,
      blob([-0.034, 1.322, 0.024], [0.021, 0.024, 0.02], 20), // right atrium
      blob([0.0, 1.326, -0.012], [0.024, 0.017, 0.016], 20), // left atrium
      blob([-0.022, 1.346, 0.043], [0.012, 0.008, 0.01], 12, new Euler(0, 0.4, 0.3)), // right auricle
      blob([0.032, 1.342, 0.036], [0.012, 0.007, 0.009], 12, new Euler(0, -0.4, -0.3)), // left auricle
    ],
    false,
  );

  const groove = (u: number, from: number, to: number, n: number) =>
    Array.from({ length: n }, (_, i) => heartPoint(u, from + ((to - from) * i) / (n - 1), 1.03));
  const along = (theta: number, from: number, to: number, n: number) =>
    Array.from({ length: n }, (_, i) => heartPoint(from + ((to - from) * i) / (n - 1), theta, 1.03));
  const leftMain: Branch = {
    pts: [[-0.004, 1.338, 0.02], [0.006, 1.342, 0.03], heartPoint(0.72, 0.5, 1.03)],
    r: 0.0021,
    kids: [
      { pts: [heartPoint(0.72, 0.5, 1.03), ...along(0.3, 0.55, -0.95, 7)], r: [0.0019, 0.0011] }, // anterior descending
      { pts: [heartPoint(0.72, 0.5, 1.03), ...groove(0.66, 0.75, 2.6, 6)], r: [0.0018, 0.0011] }, // circumflex
      { pts: [heartPoint(0.5, 0.45, 1.03), heartPoint(0.1, 1.0, 1.03), heartPoint(-0.35, 1.35, 1.03)], r: [0.0013, 0.0009] }, // diagonal
    ],
  };
  const right: Branch = {
    pts: [[-0.016, 1.338, 0.026], ...groove(0.66, -0.25, -2.75, 7)],
    r: [0.002, 0.0014],
    kids: [{ pts: along(-2.85, 0.6, -0.75, 5), r: [0.0014, 0.001] }], // posterior descending
  };
  const coronaries = tree([leftMain, right], 1, 0.004);

  const toLocal = new Matrix4().makeTranslation(-H.x, -H.y, -H.z);
  chambers.applyMatrix4(toLocal);
  coronaries.applyMatrix4(toLocal);
  return { chambers, coronaries };
}

/* ------------------------------------------------------------------ lungs */

/** Pivot the lungs scale around when breathing. */
export const LUNG_CENTER: V3 = [0, 1.32, 0];

interface LungShape {
  side: 1 | -1;
  c: V3;
  /** half-widths: lateral, up, down, front-back */
  rx: number;
  up: number;
  down: number;
  rz: number;
}

const LUNG_SHAPES: LungShape[] = [
  { side: -1, c: [-0.07, 1.315, -0.002], rx: 0.058, up: 0.12, down: 0.1, rz: 0.064 },
  { side: 1, c: [0.072, 1.31, -0.004], rx: 0.055, up: 0.12, down: 0.1, rz: 0.062 },
];

/** Where the heart presses into the left lung (front, lower, inner part). */
const cardiacNotch = (sy: number, sz: number) => smoothstep(0.15, -0.45, sy) * smoothstep(-0.1, 0.5, sz);

/**
 * Unit sphere -> lung: narrower towards the apex, flatter on the inner (mediastinal) side and a
 * little thinner in front. sx is lateral (+ away from the midline), sy up, sz forward.
 */
function lungPoint(L: LungShape, sx: number, sy: number, sz: number): V3 {
  const w = 1 - 0.5 * ((sy + 1) / 2) ** 2.4;
  const fz = sz > 0 ? 0.88 : 1;
  let medial = 0.55;
  if (L.side > 0) medial *= 1 - 0.55 * cardiacNotch(sy, sz);
  const fx = sx < 0 ? medial : 1;
  return [L.c[0] + L.side * L.rx * w * fx * sx, L.c[1] + (sy > 0 ? L.up : L.down) * sy, L.c[2] + L.rz * w * fz * sz];
}

/** Whether a point is inside a lung (with `margin` < 1, comfortably inside). */
export function insideLung(p: V3, margin = 0.8): boolean {
  for (const L of LUNG_SHAPES) {
    const sy = (p[1] - L.c[1]) / (p[1] > L.c[1] ? L.up : L.down);
    if (Math.abs(sy) >= 1) continue;
    const w = 1 - 0.5 * ((sy + 1) / 2) ** 2.4;
    const dz = p[2] - L.c[2];
    const sz = dz / (L.rz * w * (dz > 0 ? 0.88 : 1));
    const lateral = L.side * (p[0] - L.c[0]);
    let medial = 0.55;
    if (L.side > 0) medial *= 1 - 0.55 * cardiacNotch(sy, sz);
    const sx = lateral / (L.rx * w * (lateral < 0 ? medial : 1));
    if (sx * sx + sy * sy + sz * sz < margin) return true;
  }
  return false;
}

/** A point on the surface of the right (-1) or left (1) lung, for hotspots. */
export function lungSurface(side: 1 | -1, sx: number, sy: number, sz: number): V3 {
  const L = LUNG_SHAPES.find((s) => s.side === side) ?? LUNG_SHAPES[0];
  const n = Math.hypot(sx, sy, sz) || 1;
  return lungPoint(L, sx / n, sy / n, sz / n);
}

export interface LungParts {
  /** the two lungs */
  surfaces: BufferGeometry;
  /** larynx, trachea with its cartilage rings, and the bronchial tree */
  airways: BufferGeometry;
}

export const CARINA: V3 = [0, 1.38, -0.004];
/** Where each main bronchus enters its lung (the hilum). */
export const HILUM: Record<'left' | 'right', V3> = { right: [-0.042, 1.356, -0.01], left: [0.048, 1.352, -0.012] };

/** Lobar bronchi (and, slightly offset, the pulmonary vessels that follow them): start, direction, length. */
export const LOBES: Array<{ side: 1 | -1; start: V3; dir: V3; length: number }> = [
  { side: -1, start: [-0.03, 1.366, -0.009], dir: [-0.55, 0.8, 0.1], length: 0.04 }, // right upper
  { side: -1, start: [-0.042, 1.356, -0.01], dir: [-0.45, -0.4, 0.8], length: 0.036 }, // right middle
  { side: -1, start: [-0.042, 1.356, -0.01], dir: [-0.35, -0.85, -0.35], length: 0.05 }, // right lower
  { side: 1, start: [0.048, 1.352, -0.012], dir: [0.5, 0.7, 0.45], length: 0.042 }, // left upper
  { side: 1, start: [0.048, 1.352, -0.012], dir: [0.4, -0.85, -0.3], length: 0.05 }, // left lower
];

/** The lungs and airways, centred on LUNG_CENTER (place the meshes there). */
export function buildLungs(): LungParts {
  const surfaces = merge(
    LUNG_SHAPES.map((L) => shapedSphere((x, y, z) => lungPoint(L, L.side * x, y, z), 40, 30)),
    false,
  );

  const parts: BufferGeometry[] = [];
  // Larynx and trachea.
  parts.push(tube([[0, 1.566, 0.027], [0, 1.548, 0.034], [0, 1.53, 0.034]], { radius: 0.0115, radial: 12 }).geometry);
  const trachea = tube([[0, 1.53, 0.033], [0, 1.49, 0.03], [0, 1.45, 0.022], [0, 1.41, 0.008], CARINA], { radius: 0.0085, radial: 12 });
  parts.push(trachea.geometry);
  // C-shaped cartilage rings, open at the back like the real ones.
  const p = new Vector3();
  const t = new Vector3();
  for (let k = 0; k < 13; k++) {
    const u = 0.04 + (k / 12) * 0.88;
    trachea.curve.getPointAt(u, p);
    trachea.curve.getTangentAt(u, t);
    const ring = new TorusGeometry(0.0094, 0.0011, 4, 18, Math.PI * 1.55);
    ring.rotateZ(Math.PI / 2 - Math.PI * 0.775); // centre the opening on -y
    ring.rotateX(Math.PI / 2); // ring round +y, opening towards -z
    // Ring axis along the trachea, opening towards the back of the body.
    const back = new Vector3(0, 0, -1).addScaledVector(t, t.z).normalize();
    const side = new Vector3().crossVectors(t, back).negate();
    ring.applyMatrix4(new Matrix4().makeBasis(side, t, back.clone().negate()));
    ring.translate(p.x, p.y, p.z);
    parts.push(ring);
  }
  // Bronchial tree: main bronchi, then the lobes, each forking three more times.
  const rand = random(7);
  const bronchi: Branch[] = [
    { pts: [CARINA, [-0.02, 1.37, -0.008], HILUM.right], r: [0.0062, 0.0056] },
    { pts: [CARINA, [0.022, 1.372, -0.008], HILUM.left], r: [0.006, 0.0054] },
  ];
  for (const lobe of LOBES) {
    const b = growBranches(lobe.start, lobe.dir, lobe.length, 0.0046, { inside: (q) => insideLung(q), depth: 3, spread: 0.55, rand });
    if (b) bronchi.push(b);
  }
  parts.push(tree(bronchi, 1, 0.004));
  const airways = merge(parts, false);

  const toLocal = new Matrix4().makeTranslation(-LUNG_CENTER[0], -LUNG_CENTER[1], -LUNG_CENTER[2]);
  surfaces.applyMatrix4(toLocal);
  airways.applyMatrix4(toLocal);
  return { surfaces, airways };
}

/* ------------------------------------------------------------------ digestive system */

export interface DigestiveParts {
  /** esophagus, stomach, intestines; aFlow runs from the mouth onwards */
  tract: BufferGeometry;
  /** liver, gallbladder, pancreas */
  organs: BufferGeometry;
}

/** Coils of the small intestine: rows across the belly, looping front to back as they go. */
function smallIntestinePath(): V3[] {
  const pts: V3[] = [[0.025, 1.058, 0.025]];
  const rows: Array<[number, number, number]> = [
    // y, from x, to x
    [1.066, 0.034, 0.064],
    [1.049, 0.064, -0.064],
    [1.032, -0.064, 0.064],
    [1.015, 0.064, -0.064],
    [0.998, -0.064, 0.062],
    [0.981, 0.062, -0.062],
  ];
  rows.forEach(([y, x0, x1], k) => {
    const n = Math.max(3, Math.round(Math.abs(x1 - x0) / 0.008));
    for (let i = 0; i <= n; i++) {
      const s = i / n;
      const x = x0 + (x1 - x0) * s;
      const phase = (Math.abs(x - x0) / 0.046) * Math.PI * 2 + k * 1.3;
      pts.push([x, y + 0.006 * Math.sin(phase), 0.04 + 0.016 * Math.cos(phase)]);
    }
  });
  pts.push([-0.07, 0.976, 0.032]); // ileocecal junction, on the side of the cecum
  return pts;
}

export function buildDigestive(): DigestiveParts {
  const tract: BufferGeometry[] = [];
  let flow = 0;
  const add = (points: V3[], radius: number | ((t: number) => number), radial = 10, step = 0.005) => {
    const t = tube(points, { radius, radial, step, flowStart: flow, flowSign: 1 });
    tract.push(t.geometry);
    flow += t.length;
  };
  // Rounded ends for closed tubes (stomach, cecum, pancreas).
  const closed = (r: number, u: number, ends: number, length: number) =>
    r * Math.sqrt(Math.min(1, (u * length) / ends, ((1 - u) * length) / ends));

  // Esophagus: behind the trachea and the heart, in front of the spine, then left through the diaphragm.
  add(
    [[0, 1.556, 0.004], [0, 1.5, 0.008], [-0.002, 1.45, -0.004], [-0.005, 1.4, -0.026], [-0.006, 1.33, -0.032], [-0.003, 1.27, -0.022], [0.006, 1.215, -0.006], [0.024, 1.186, 0.01], [0.04, 1.178, 0.017]],
    0.0058,
    8,
  );
  // Stomach: J-shaped, fundus under the left dome of the diaphragm, pylorus towards the midline.
  const stomachPts: V3[] = [[0.07, 1.204, 0.0], [0.076, 1.18, 0.016], [0.074, 1.148, 0.033], [0.062, 1.116, 0.046], [0.04, 1.098, 0.053], [0.014, 1.097, 0.053], [-0.008, 1.104, 0.046]];
  add(stomachPts, (u) => {
    const body = u < 0.45 ? 0.031 : 0.031 - (u - 0.45) * 0.038;
    return body * Math.sqrt(Math.min(1, u / 0.12)) * (u > 0.94 ? 0.6 + (1 - u) * 6.6 : 1);
  }, 18, 0.004);
  // Duodenum: a C round the head of the pancreas.
  add([[-0.008, 1.104, 0.046], [-0.03, 1.1, 0.038], [-0.042, 1.08, 0.03], [-0.04, 1.055, 0.03], [-0.02, 1.045, 0.03], [0.005, 1.048, 0.028], [0.025, 1.058, 0.025]], 0.0085, 8);
  // Small intestine.
  add(smallIntestinePath(), 0.0082, 8, 0.004);
  // Large intestine: cecum, ascending, transverse, descending and sigmoid colon, rectum. Haustra bulge.
  const colon: V3[] = [
    [-0.078, 0.964, 0.03], [-0.085, 0.985, 0.027], [-0.088, 1.02, 0.022], [-0.088, 1.06, 0.02], [-0.083, 1.096, 0.03],
    [-0.062, 1.106, 0.052], [-0.03, 1.088, 0.064], [0, 1.082, 0.066], [0.03, 1.086, 0.064], [0.062, 1.104, 0.05],
    [0.088, 1.124, 0.022], [0.096, 1.1, 0.008], [0.096, 1.045, 0.006], [0.092, 0.99, 0.012], [0.075, 0.962, 0.024],
    [0.045, 0.954, 0.038], [0.018, 0.95, 0.03], [0.004, 0.94, 0.006], [0, 0.92, -0.016], [0, 0.888, -0.026],
  ];
  const colonLength = new CatmullRomCurve3(colon.map((p) => new Vector3(...p)), false, 'centripetal').getLength();
  add(colon, (u) => {
    const s = u * colonLength;
    const base = 0.0165 - 0.0045 * u;
    const haustra = u < 0.9 ? 1 + 0.13 * Math.abs(Math.sin((s / 0.021) * Math.PI)) : 1;
    return base * haustra * Math.sqrt(Math.min(1, s / 0.012));
  }, 12, 0.0035);
  // Appendix, hanging from the cecum (no flow of its own).
  const appendix = tube([[-0.074, 0.968, 0.034], [-0.068, 0.95, 0.036], [-0.06, 0.94, 0.04], [-0.052, 0.936, 0.042]], {
    radius: (u) => 0.003 * Math.sqrt(Math.min(1, (1 - u) / 0.15)),
    radial: 6,
    step: 0.003,
    flowStart: flow,
  });
  tract.push(appendix.geometry);

  // Liver: a wedge under the right dome of the diaphragm, thick on the right, thin over the stomach.
  const liver = shapedSphere((x, y, z) => {
    const f = 0.68 - 0.32 * x;
    return [-0.036 + 0.082 * x, 1.152 + (y > 0 ? 0.05 : 0.036) * y * f + 0.01 * x, 0.016 + 0.058 * z * (0.75 + 0.25 * f)];
  }, 36, 24);
  const gallbladder = blob([-0.052, 1.112, 0.05], [0.009, 0.017, 0.009], 14, new Euler(0.5, 0, 0.3));
  const pancreasPts: V3[] = [[-0.03, 1.068, 0.03], [-0.012, 1.078, 0.02], [0.012, 1.09, 0.008], [0.04, 1.1, -0.004], [0.062, 1.11, -0.014], [0.08, 1.118, -0.02]];
  const pancreas = tube(pancreasPts, { radius: (u) => closed(0.012 - 0.0062 * u, u, 0.008, 0.12), radial: 10, step: 0.004 });

  return { tract: merge(tract), organs: merge([liver, gallbladder, pancreas.geometry], false) };
}

/* ------------------------------------------------------------------ kidneys */

/** Bean-shaped kidneys behind the abdomen, the hilum (dent) facing the spine. */
export function buildKidneys(): BufferGeometry {
  return merge(
    [1, -1].map((s) =>
      shapedSphere((x, y, z) => {
        // Push the middle of the inner side outwards, towards the kidney's own centre.
        const dent = 0.35 * Math.exp(-((y / 0.38) ** 2)) * Math.max(0, -x * s) ** 1.5;
        return [s * 0.058 + 0.019 * (x + s * dent), 1.092 + 0.033 * y, -0.045 + 0.015 * z];
      }, 20, 16),
    ),
    false,
  );
}
