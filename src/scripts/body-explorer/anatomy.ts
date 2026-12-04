/**
 * Procedural skeleton and organs that sit inside the holographic skin.
 * Same coordinate system as sdf.ts (metres, y up, feet on y = 0, facing +z, person's left = +x).
 * Every geometry carries an `aRegion` attribute so the shared hologram shader can highlight body areas.
 */
import {
  BufferGeometry,
  CapsuleGeometry,
  CatmullRomCurve3,
  Euler,
  Float32BufferAttribute,
  Matrix4,
  Quaternion,
  SphereGeometry,
  TorusGeometry,
  TubeGeometry,
  Vector3,
} from 'three';
import { mergeGeometries } from 'three/examples/jsm/utils/BufferGeometryUtils.js';
import { ABDOMEN, ARMS, CHEST, HEAD, LEGS } from './sdf';

type V3 = [number, number, number];

const UP = new Vector3(0, 1, 0);

function tag(geometry: BufferGeometry, region: number): BufferGeometry {
  const count = geometry.getAttribute('position').count;
  geometry.setAttribute('aRegion', new Float32BufferAttribute(new Float32Array(count).fill(region), 1));
  return geometry;
}

function bone(a: V3, b: V3, radius: number, region: number, radial = 8): BufferGeometry {
  const va = new Vector3(...a);
  const vb = new Vector3(...b);
  const dir = vb.clone().sub(va);
  const length = Math.max(dir.length(), 1e-4);
  const geometry = new CapsuleGeometry(radius, length, 3, radial);
  const q = new Quaternion().setFromUnitVectors(UP, dir.normalize());
  geometry.applyMatrix4(new Matrix4().compose(va.add(vb).multiplyScalar(0.5), q, new Vector3(1, 1, 1)));
  return tag(geometry, region);
}

function blob(c: V3, r: V3, region: number, segments = 16, rotation?: Euler): BufferGeometry {
  const geometry = new SphereGeometry(1, segments, Math.max(6, Math.round(segments * 0.7)));
  geometry.scale(r[0], r[1], r[2]);
  if (rotation) geometry.applyMatrix4(new Matrix4().makeRotationFromEuler(rotation));
  geometry.translate(c[0], c[1], c[2]);
  return tag(geometry, region);
}

function curve(points: V3[], radius: number, region: number, segments = 24, radial = 5): BufferGeometry {
  const path = new CatmullRomCurve3(points.map((p) => new Vector3(...p)));
  return tag(new TubeGeometry(path, segments, radius, radial, false), region);
}

/** Depth of the spine axis: lumbar curve forward, thoracic curve backward. */
function spineZ(y: number): number {
  if (y < 1.15) return -0.038 + 0.01 * Math.sin((Math.PI * (y - 0.99)) / 0.16);
  return -0.038 - 0.016 * Math.sin((Math.PI * Math.min(y - 1.15, 0.36)) / 0.36);
}

const RIB_WIDTH = [0.62, 0.76, 0.86, 0.93, 0.98, 1, 1, 0.99, 0.96, 0.92, 0.86, 0.8];

export function buildSkeleton(): BufferGeometry {
  const parts: BufferGeometry[] = [];

  // The skull is meshed from a signed distance field (head-sdf.ts). Cervical spine:
  for (let i = 0; i < 7; i++) {
    const y = 1.462 + i * 0.0145;
    parts.push(bone([0, y, -0.016], [0, y + 0.005, -0.016], 0.0084, HEAD));
    parts.push(bone([0, y + 0.004, -0.024], [0, y - 0.002, -0.036], 0.0032, HEAD, 6));
  }

  // Thoracic and lumbar spine with spinous processes.
  for (let i = 0; i < 17; i++) {
    const t = i / 16;
    const y = 0.995 + t * 0.455;
    const z = spineZ(y);
    const r = 0.0172 - t * 0.0062;
    const region = y > 1.19 ? CHEST : ABDOMEN;
    parts.push(bone([0, y, z], [0, y + 0.011, z], r, region));
    parts.push(bone([0, y + 0.006, z - r], [0, y - 0.006, z - r - 0.017], 0.0042, region, 6));
  }

  // Twelve pairs of ribs.
  for (let i = 0; i < 12; i++) {
    const w = RIB_WIDTH[i];
    const yb = 1.448 - i * 0.0215;
    const zb = spineZ(yb);
    const drop = 0.03 + i * 0.006;
    for (const s of [1, -1]) {
      const pts: V3[] = [
        [s * 0.016, yb, zb - 0.004],
        [s * 0.07 * w, yb + 0.004, zb - 0.02],
        [s * 0.126 * w, yb - drop * 0.35, -0.012],
        [s * 0.116 * w, yb - drop * 0.75, 0.05 * w],
      ];
      if (i < 10) pts.push([s * (i < 7 ? 0.03 : 0.062) * w, yb - drop, 0.082 * w]);
      parts.push(curve(pts, i < 2 ? 0.0062 : 0.0055, CHEST, 26, 5));
    }
  }

  // Sternum and clavicles.
  parts.push(bone([0, 1.42, 0.086], [0, 1.255, 0.093], 0.0105, CHEST));
  for (const s of [1, -1]) {
    parts.push(curve([[s * 0.018, 1.438, 0.074], [s * 0.08, 1.448, 0.066], [s * 0.135, 1.446, 0.03], [s * 0.172, 1.44, 0]], 0.0062, CHEST, 20, 6));
    // Scapula (thin plate on the back).
    parts.push(blob([s * 0.09, 1.36, -0.072], [0.048, 0.064, 0.006], CHEST, 12, new Euler(0, s * 0.35, s * 0.12)));
  }

  // Pelvis: iliac wings, pelvic ring, sacrum.
  for (const s of [1, -1]) {
    parts.push(blob([s * 0.083, 1.002, -0.012], [0.064, 0.05, 0.011], ABDOMEN, 16, new Euler(0.2, s * 0.85, s * -0.28)));
  }
  const ring = new TorusGeometry(0.062, 0.0135, 8, 30);
  ring.rotateX(Math.PI / 2 - 0.35);
  ring.scale(1.25, 1, 0.85);
  ring.translate(0, 0.948, 0.004);
  parts.push(tag(ring, ABDOMEN));
  parts.push(bone([0, 0.996, -0.042], [0, 0.93, -0.052], 0.016, ABDOMEN));

  // Arms and hands.
  for (const s of [1, -1]) {
    parts.push(blob([s * 0.186, 1.405, -0.008], [0.021, 0.021, 0.021], ARMS, 12));
    parts.push(bone([s * 0.19, 1.39, -0.008], [s * 0.25, 1.15, -0.02], 0.0105, ARMS));
    parts.push(blob([s * 0.253, 1.135, -0.02], [0.019, 0.012, 0.014], ARMS, 12));
    parts.push(bone([s * 0.258, 1.12, -0.01], [s * 0.305, 0.9, 0.016], 0.0068, ARMS));
    parts.push(bone([s * 0.25, 1.125, -0.03], [s * 0.297, 0.9, -0.004], 0.0062, ARMS));
    parts.push(blob([s * 0.306, 0.882, 0.008], [0.012, 0.012, 0.02], ARMS, 10));
    for (let j = 0; j < 4; j++) {
      const z = -0.006 + j * 0.0095;
      const len = 0.088 - Math.abs(j - 1.4) * 0.012;
      parts.push(bone([s * 0.31, 0.866, z], [s * 0.318, 0.866 - len, z * 1.18], 0.0042, ARMS, 6));
    }
    parts.push(bone([s * 0.306, 0.866, 0.03], [s * 0.315, 0.812, 0.058], 0.0048, ARMS, 6));
  }

  // Legs and feet.
  for (const s of [1, -1]) {
    parts.push(blob([s * 0.072, 0.935, 0], [0.02, 0.02, 0.02], LEGS, 12));
    parts.push(bone([s * 0.072, 0.935, 0], [s * 0.11, 0.915, 0], 0.011, LEGS));
    parts.push(bone([s * 0.108, 0.912, 0], [s * 0.1, 0.545, 0.002], 0.0135, LEGS));
    parts.push(blob([s * 0.1, 0.53, 0], [0.026, 0.017, 0.022], LEGS, 12));
    parts.push(blob([s * 0.1, 0.525, 0.034], [0.015, 0.019, 0.008], LEGS, 10));
    parts.push(bone([s * 0.1, 0.505, 0.004], [s * 0.108, 0.098, -0.012], 0.0125, LEGS));
    parts.push(bone([s * 0.123, 0.49, -0.012], [s * 0.128, 0.1, -0.02], 0.0065, LEGS));
    parts.push(blob([s * 0.11, 0.075, -0.012], [0.016, 0.012, 0.02], LEGS, 10));
    parts.push(blob([s * 0.11, 0.04, -0.034], [0.016, 0.018, 0.026], LEGS, 10));
    for (let j = 0; j < 5; j++) {
      parts.push(bone([s * (0.094 + j * 0.0095), 0.052, 0], [s * (0.092 + j * 0.012), 0.02, 0.11 - j * 0.008], 0.0042, LEGS, 6));
    }
  }

  const merged = mergeGeometries(parts, false);
  parts.forEach((g) => g.dispose());
  if (!merged) throw new Error('skeleton merge failed');
  return merged;
}

/** The brain is meshed from a signed distance field (head-sdf.ts). */
export interface OrganSet {
  lungs: BufferGeometry;
  /** centred on its own origin so it can beat; place the mesh at HEART_POSITION */
  heart: BufferGeometry;
  abdomen: BufferGeometry;
}

export const HEART_POSITION: V3 = [0.022, 1.292, 0.034];

export function buildOrgans(): OrganSet {
  const lungs = mergeGeometries([
    blob([0.067, 1.322, -0.004], [0.052, 0.094, 0.058], CHEST, 22),
    blob([-0.066, 1.322, -0.004], [0.057, 0.094, 0.058], CHEST, 22),
  ]);

  const heart = mergeGeometries([
    blob([0, 0, 0], [0.032, 0.041, 0.029], CHEST, 22, new Euler(0.3, 0, -0.55)),
    curve([[0.004, 0.028, 0], [0, 0.058, -0.004], [-0.02, 0.068, -0.012], [-0.035, 0.052, -0.022]], 0.0085, CHEST, 18, 8),
  ]);

  // Serpentine intestines in the lower abdomen.
  const gut: V3[] = [];
  const rows = [1.062, 1.034, 1.006, 0.978];
  rows.forEach((y, r) => {
    const xs = r % 2 === 0 ? [-0.075, -0.025, 0.025, 0.075] : [0.075, 0.025, -0.025, -0.075];
    xs.forEach((x, i) => gut.push([x, y + (i % 2 === 0 ? 0.006 : -0.006), 0.04 + (i % 2 === 0 ? 0.008 : 0)]));
  });

  const abdomen = mergeGeometries([
    blob([-0.052, 1.142, 0.02], [0.082, 0.042, 0.058], ABDOMEN, 20, new Euler(0, 0, 0.28)), // liver
    blob([0.05, 1.126, 0.034], [0.042, 0.052, 0.032], ABDOMEN, 18, new Euler(0, 0, -0.5)), // stomach
    curve(gut, 0.0115, ABDOMEN, 140, 7), // intestines
    blob([0.058, 1.09, -0.045], [0.02, 0.034, 0.016], ABDOMEN, 14, new Euler(0, 0, 0.2)), // kidney
    blob([-0.058, 1.09, -0.045], [0.02, 0.034, 0.016], ABDOMEN, 14, new Euler(0, 0, -0.2)), // kidney
  ]);

  if (!lungs || !heart || !abdomen) throw new Error('organ merge failed');
  return { lungs, heart, abdomen };
}
