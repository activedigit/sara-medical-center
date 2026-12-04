/**
 * Signed-distance description of a stylised human body, plus a Surface Nets mesher.
 *
 * Units are metres. y is up, the feet stand on y = 0 and the body faces +z,
 * so the person's left side is +x. The same SDF is used by the Web Worker (to build the
 * skin mesh) and by the main thread (to know which body area a click landed on).
 */

export const REGION_COUNT = 5;
export const HEAD = 0;
export const CHEST = 1;
export const ABDOMEN = 2;
export const ARMS = 3;
export const LEGS = 4;

type V3 = [number, number, number];

interface Prim {
  /** 0 = tapered capsule (a -> b, radius r1 -> r2), 1 = ellipsoid (centre a, radii b) */
  kind: 0 | 1;
  region: number;
  /** smooth-union blend radius used when this primitive joins the body */
  k: number;
  a: V3;
  b: V3;
  r1: number;
  r2: number;
}

const cap = (region: number, k: number, a: V3, b: V3, r1: number, r2: number): Prim => ({ kind: 0, region, k, a, b, r1, r2 });
const ell = (region: number, k: number, c: V3, r: V3): Prim => ({ kind: 1, region, k, a: c, b: r, r1: 0, r2: 0 });
const mirror = (p: Prim): Prim => ({
  ...p,
  a: [-p.a[0], p.a[1], p.a[2]],
  b: p.kind === 0 ? [-p.b[0], p.b[1], p.b[2]] : p.b,
});

const CENTER: Prim[] = [
  ell(HEAD, 0.03, [0, 1.655, -0.006], [0.076, 0.094, 0.09]), // cranium
  ell(HEAD, 0.035, [0, 1.588, 0.024], [0.058, 0.07, 0.068]), // face and jaw
  ell(HEAD, 0.012, [0, 1.612, 0.09], [0.011, 0.02, 0.016]), // nose
  cap(HEAD, 0.03, [0, 1.445, -0.012], [0, 1.57, -0.004], 0.054, 0.046), // neck
  ell(CHEST, 0.05, [0, 1.31, 0], [0.152, 0.165, 0.098]), // rib cage volume
  cap(CHEST, 0.045, [-0.15, 1.425, -0.012], [0.15, 1.425, -0.012], 0.052, 0.052), // shoulder line
  ell(ABDOMEN, 0.06, [0, 1.11, 0.006], [0.132, 0.15, 0.09]), // abdomen
  ell(ABDOMEN, 0.05, [0, 0.955, -0.004], [0.158, 0.098, 0.1]), // pelvis
];

/** Person's left side (+x). Mirrored for the right side. */
const SIDE: Prim[] = [
  ell(HEAD, 0.01, [0.077, 1.625, -0.006], [0.012, 0.027, 0.018]), // ear
  ell(CHEST, 0.04, [0.074, 1.334, 0.048], [0.072, 0.058, 0.048]), // pectoral
  ell(ARMS, 0.04, [0.188, 1.392, -0.006], [0.057, 0.066, 0.057]), // deltoid
  cap(ARMS, 0.03, [0.2, 1.375, -0.008], [0.255, 1.13, -0.02], 0.046, 0.036), // upper arm
  cap(ARMS, 0.025, [0.255, 1.13, -0.02], [0.305, 0.885, 0.01], 0.037, 0.025), // forearm
  ell(ARMS, 0.02, [0.318, 0.82, 0.018], [0.02, 0.056, 0.037]), // hand
  cap(ARMS, 0.012, [0.311, 0.852, 0.04], [0.316, 0.8, 0.062], 0.011, 0.0085), // thumb
  ell(ABDOMEN, 0.04, [0.066, 0.918, -0.048], [0.078, 0.08, 0.064]), // glute
  cap(LEGS, 0.035, [0.094, 0.905, 0], [0.1, 0.53, 0.008], 0.076, 0.05), // thigh
  ell(LEGS, 0.02, [0.1, 0.52, 0.012], [0.048, 0.05, 0.05]), // knee
  cap(LEGS, 0.025, [0.1, 0.5, 0], [0.11, 0.09, -0.018], 0.047, 0.03), // shin
  ell(LEGS, 0.03, [0.103, 0.37, -0.026], [0.045, 0.1, 0.045]), // calf
  ell(LEGS, 0.025, [0.112, 0.036, 0.046], [0.04, 0.034, 0.1]), // foot
  ell(LEGS, 0.02, [0.11, 0.046, -0.03], [0.032, 0.04, 0.034]), // heel
];

const PRIMS: Prim[] = [...CENTER, ...SIDE, ...SIDE.map(mirror)];
const N = PRIMS.length;

// Flattened, precomputed parameters for fast evaluation.
const KIND = new Uint8Array(N);
const REG = new Uint8Array(N);
const K = new Float64Array(N);
const P = new Float64Array(N * 9); // ax ay az | bx-ax by-ay bz-az (capsule) or rx ry rz (ellipsoid) | r1 r2 invLen2
const BOX = new Float64Array(N * 6); // min xyz, max xyz (expanded by k)

PRIMS.forEach((p, i) => {
  KIND[i] = p.kind;
  REG[i] = p.region;
  K[i] = p.k;
  const o = i * 9;
  P[o] = p.a[0];
  P[o + 1] = p.a[1];
  P[o + 2] = p.a[2];
  if (p.kind === 0) {
    const bx = p.b[0] - p.a[0];
    const by = p.b[1] - p.a[1];
    const bz = p.b[2] - p.a[2];
    P[o + 3] = bx;
    P[o + 4] = by;
    P[o + 5] = bz;
    P[o + 6] = p.r1;
    P[o + 7] = p.r2;
    P[o + 8] = 1 / (bx * bx + by * by + bz * bz);
    const r = Math.max(p.r1, p.r2) + p.k;
    for (let c = 0; c < 3; c++) {
      BOX[i * 6 + c] = Math.min(p.a[c], p.b[c]) - r;
      BOX[i * 6 + 3 + c] = Math.max(p.a[c], p.b[c]) + r;
    }
  } else {
    P[o + 3] = p.b[0];
    P[o + 4] = p.b[1];
    P[o + 5] = p.b[2];
    for (let c = 0; c < 3; c++) {
      BOX[i * 6 + c] = p.a[c] - p.b[c] - p.k;
      BOX[i * 6 + 3 + c] = p.a[c] + p.b[c] + p.k;
    }
  }
});

function primDist(i: number, x: number, y: number, z: number): number {
  const o = i * 9;
  const px = x - P[o];
  const py = y - P[o + 1];
  const pz = z - P[o + 2];
  if (KIND[i] === 0) {
    const bx = P[o + 3];
    const by = P[o + 4];
    const bz = P[o + 5];
    let h = (px * bx + py * by + pz * bz) * P[o + 8];
    h = h < 0 ? 0 : h > 1 ? 1 : h;
    const dx = px - bx * h;
    const dy = py - by * h;
    const dz = pz - bz * h;
    return Math.sqrt(dx * dx + dy * dy + dz * dz) - (P[o + 6] + (P[o + 7] - P[o + 6]) * h);
  }
  const rx = P[o + 3];
  const ry = P[o + 4];
  const rz = P[o + 5];
  const qx = px / rx;
  const qy = py / ry;
  const qz = pz / rz;
  const k0 = Math.sqrt(qx * qx + qy * qy + qz * qz);
  const sx = qx / rx;
  const sy = qy / ry;
  const sz = qz / rz;
  const k1 = Math.sqrt(sx * sx + sy * sy + sz * sz);
  if (k1 < 1e-9) return -Math.min(rx, ry, rz);
  return (k0 * (k0 - 1)) / k1;
}

function smin(a: number, b: number, k: number): number {
  if (k <= 0) return a < b ? a : b;
  const h = Math.max(k - Math.abs(a - b), 0) / k;
  return (a < b ? a : b) - h * h * k * 0.25;
}

const ALL = Array.from({ length: N }, (_, i) => i);

function evalList(list: ArrayLike<number>, x: number, y: number, z: number): number {
  let d = 1e9;
  for (let j = 0; j < list.length; j++) {
    const i = list[j];
    d = j === 0 ? primDist(i, x, y, z) : smin(d, primDist(i, x, y, z), K[i]);
  }
  return d;
}

/** Signed distance from a point to the body skin (negative inside). */
export function sdf(x: number, y: number, z: number): number {
  return evalList(ALL, x, y, z);
}

/** Index of the body area (HEAD..LEGS) whose primitives are closest to the point. */
export function regionAt(x: number, y: number, z: number): number {
  const best = new Float64Array(REGION_COUNT).fill(1e9);
  for (let i = 0; i < N; i++) {
    const d = primDist(i, x, y, z);
    if (d < best[REG[i]]) best[REG[i]] = d;
  }
  let r = 0;
  for (let i = 1; i < REGION_COUNT; i++) if (best[i] < best[r]) r = i;
  return r;
}

/** Walks from an inside point along a direction until it exits the skin. Returns the surface point. */
export function surfacePoint(start: V3, dir: V3): V3 {
  const len = Math.hypot(dir[0], dir[1], dir[2]) || 1;
  const d: V3 = [dir[0] / len, dir[1] / len, dir[2] / len];
  let lo = 0;
  let hi = 0.02;
  while (hi < 0.6 && sdf(start[0] + d[0] * hi, start[1] + d[1] * hi, start[2] + d[2] * hi) < 0) {
    lo = hi;
    hi += 0.02;
  }
  for (let i = 0; i < 24; i++) {
    const m = (lo + hi) / 2;
    if (sdf(start[0] + d[0] * m, start[1] + d[1] * m, start[2] + d[2] * m) < 0) lo = m;
    else hi = m;
  }
  const t = (lo + hi) / 2;
  return [start[0] + d[0] * t, start[1] + d[1] * t, start[2] + d[2] * t];
}

/** Outward unit normal of the skin at a point (central differences). */
export function sdfNormal(x: number, y: number, z: number, e = 0.0015): V3 {
  const nx = sdf(x + e, y, z) - sdf(x - e, y, z);
  const ny = sdf(x, y + e, z) - sdf(x, y - e, z);
  const nz = sdf(x, y, z + e) - sdf(x, y, z - e);
  const l = Math.hypot(nx, ny, nz) || 1;
  return [nx / l, ny / l, nz / l];
}

export interface BodyMeshData {
  positions: Float32Array;
  normals: Float32Array;
  regions: Float32Array;
  indices: Uint32Array;
  ms: number;
}

export interface Bounds {
  x0: number;
  x1: number;
  y0: number;
  y1: number;
  z0: number;
  z1: number;
}

type Field3 = (x: number, y: number, z: number) => number;

const now = () => (typeof performance !== 'undefined' ? performance.now() : Date.now());

function gridDims(b: Bounds, step: number) {
  return {
    nx: Math.ceil((b.x1 - b.x0) / step) + 1,
    ny: Math.ceil((b.y1 - b.y0) / step) + 1,
    nz: Math.ceil((b.z1 - b.z0) / step) + 1,
  };
}

function fieldNormal(f: Field3, x: number, y: number, z: number, e: number): V3 {
  const nx = f(x + e, y, z) - f(x - e, y, z);
  const ny = f(x, y + e, z) - f(x, y - e, z);
  const nz = f(x, y, z + e) - f(x, y, z - e);
  const l = Math.hypot(nx, ny, nz) || 1;
  return [nx / l, ny / l, nz / l];
}

/**
 * Naive Surface Nets on a sampled field: one vertex per surface-crossing cell, one quad per
 * crossing grid edge, then every vertex is projected onto the true surface of `f`.
 */
function extractSurface(
  field: Float32Array,
  nx: number,
  ny: number,
  nz: number,
  b: Bounds,
  step: number,
  f: Field3,
  region: Field3,
  normalEps: number,
  t0: number,
): BodyMeshData {
  const { x0, y0, z0 } = b;
  const idx = (x: number, y: number, z: number) => x + nx * (y + ny * z);

  const cellVert = new Int32Array(nx * ny * nz).fill(-1);
  const pos: number[] = [];
  const corner = [
    [0, 0, 0], [1, 0, 0], [0, 1, 0], [1, 1, 0],
    [0, 0, 1], [1, 0, 1], [0, 1, 1], [1, 1, 1],
  ];
  const edges = [
    [0, 1], [2, 3], [4, 5], [6, 7],
    [0, 2], [1, 3], [4, 6], [5, 7],
    [0, 4], [1, 5], [2, 6], [3, 7],
  ];
  const v = new Float64Array(8);
  for (let z = 0; z < nz - 1; z++) {
    for (let y = 0; y < ny - 1; y++) {
      for (let x = 0; x < nx - 1; x++) {
        let mask = 0;
        for (let c = 0; c < 8; c++) {
          const val = field[idx(x + corner[c][0], y + corner[c][1], z + corner[c][2])];
          v[c] = val;
          if (val < 0) mask |= 1 << c;
        }
        if (mask === 0 || mask === 255) continue;
        let sx = 0;
        let sy = 0;
        let sz = 0;
        let n = 0;
        for (let e = 0; e < 12; e++) {
          const a = edges[e][0];
          const c = edges[e][1];
          if ((v[a] < 0) === (v[c] < 0)) continue;
          const t = v[a] / (v[a] - v[c]);
          sx += corner[a][0] + t * (corner[c][0] - corner[a][0]);
          sy += corner[a][1] + t * (corner[c][1] - corner[a][1]);
          sz += corner[a][2] + t * (corner[c][2] - corner[a][2]);
          n++;
        }
        cellVert[idx(x, y, z)] = pos.length / 3;
        pos.push(x0 + (x + sx / n) * step, y0 + (y + sy / n) * step, z0 + (z + sz / n) * step);
      }
    }
  }

  const tri: number[] = [];
  const quad = (a: number, bq: number, c: number, d: number, flip: boolean) => {
    if (a < 0 || bq < 0 || c < 0 || d < 0) return;
    if (flip) tri.push(a, bq, c, a, c, d);
    else tri.push(a, c, bq, a, d, c);
  };
  for (let z = 0; z < nz; z++) {
    for (let y = 0; y < ny; y++) {
      for (let x = 0; x < nx; x++) {
        const inside = field[idx(x, y, z)] < 0;
        if (x < nx - 1 && y > 0 && z > 0 && inside !== field[idx(x + 1, y, z)] < 0) {
          quad(cellVert[idx(x, y - 1, z - 1)], cellVert[idx(x, y, z - 1)], cellVert[idx(x, y, z)], cellVert[idx(x, y - 1, z)], inside);
        }
        if (y < ny - 1 && x > 0 && z > 0 && inside !== field[idx(x, y + 1, z)] < 0) {
          quad(cellVert[idx(x - 1, y, z - 1)], cellVert[idx(x - 1, y, z)], cellVert[idx(x, y, z)], cellVert[idx(x, y, z - 1)], inside);
        }
        if (z < nz - 1 && x > 0 && y > 0 && inside !== field[idx(x, y, z + 1)] < 0) {
          quad(cellVert[idx(x - 1, y - 1, z)], cellVert[idx(x, y - 1, z)], cellVert[idx(x, y, z)], cellVert[idx(x - 1, y, z)], inside);
        }
      }
    }
  }

  const count = pos.length / 3;
  const positions = new Float32Array(count * 3);
  const normals = new Float32Array(count * 3);
  const regions = new Float32Array(count);
  for (let i = 0; i < count; i++) {
    let px = pos[i * 3];
    let py = pos[i * 3 + 1];
    let pz = pos[i * 3 + 2];
    let n = fieldNormal(f, px, py, pz, normalEps);
    const d = f(px, py, pz);
    px -= n[0] * d;
    py -= n[1] * d;
    pz -= n[2] * d;
    n = fieldNormal(f, px, py, pz, normalEps);
    positions[i * 3] = px;
    positions[i * 3 + 1] = py;
    positions[i * 3 + 2] = pz;
    normals[i * 3] = n[0];
    normals[i * 3 + 1] = n[1];
    normals[i * 3 + 2] = n[2];
    regions[i] = region(px, py, pz);
  }

  return { positions, normals, regions, indices: Uint32Array.from(tri), ms: Math.round(now() - t0) };
}

/** Meshes any small signed distance field (used for the skull and the brain). */
export function meshField(f: Field3, b: Bounds, step: number, region: number, normalEps = 0.0008): BodyMeshData {
  const t0 = now();
  const { nx, ny, nz } = gridDims(b, step);
  const field = new Float32Array(nx * ny * nz);
  let o = 0;
  for (let z = 0; z < nz; z++) {
    const pz = b.z0 + z * step;
    for (let y = 0; y < ny; y++) {
      const py = b.y0 + y * step;
      for (let x = 0; x < nx; x++) field[o++] = f(b.x0 + x * step, py, pz);
    }
  }
  return extractSurface(field, nx, ny, nz, b, step, f, () => region, normalEps, t0);
}

const BOUNDS: Bounds = { x0: -0.37, x1: 0.37, y0: -0.012, y1: 1.775, z0: -0.135, z1: 0.17 };

/**
 * Meshes the skin. The field is sampled bin by bin, and each bin only evaluates the
 * primitives whose bounding boxes reach it, which keeps a full body under half a second.
 */
export function buildBodyMesh(step = 0.0085): BodyMeshData {
  const t0 = now();
  const { x0, y0, z0 } = BOUNDS;
  const { nx, ny, nz } = gridDims(BOUNDS, step);
  const field = new Float32Array(nx * ny * nz);
  const idx = (x: number, y: number, z: number) => x + nx * (y + ny * z);

  const B = 8;
  const margin = 0.07;
  const list = new Int32Array(N);
  for (let bz = 0; bz < nz; bz += B) {
    for (let by = 0; by < ny; by += B) {
      for (let bx = 0; bx < nx; bx += B) {
        const ex = Math.min(bx + B, nx);
        const ey = Math.min(by + B, ny);
        const ez = Math.min(bz + B, nz);
        const minX = x0 + bx * step - margin;
        const minY = y0 + by * step - margin;
        const minZ = z0 + bz * step - margin;
        const maxX = x0 + (ex - 1) * step + margin;
        const maxY = y0 + (ey - 1) * step + margin;
        const maxZ = z0 + (ez - 1) * step + margin;
        let count = 0;
        for (let i = 0; i < N; i++) {
          const o = i * 6;
          if (BOX[o] > maxX || BOX[o + 3] < minX || BOX[o + 1] > maxY || BOX[o + 4] < minY || BOX[o + 2] > maxZ || BOX[o + 5] < minZ) continue;
          list[count++] = i;
        }
        const sub = list.subarray(0, count);
        for (let z = bz; z < ez; z++) {
          const pz = z0 + z * step;
          for (let y = by; y < ey; y++) {
            const py = y0 + y * step;
            let o = idx(bx, y, z);
            for (let x = bx; x < ex; x++, o++) {
              field[o] = count ? evalList(sub, x0 + x * step, py, pz) : 0.1;
            }
          }
        }
      }
    }
  }

  return extractSurface(field, nx, ny, nz, BOUNDS, step, sdf, regionAt, 0.0015, t0);
}
