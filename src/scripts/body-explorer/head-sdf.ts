/**
 * Signed distance fields for the skull and the brain, meshed with the same Surface Nets
 * mesher as the skin. Same coordinate system as sdf.ts; both sit inside the head of the skin.
 */
import { HEAD, meshField, type BodyMeshData } from './sdf';

function ellipsoid(px: number, py: number, pz: number, cx: number, cy: number, cz: number, rx: number, ry: number, rz: number): number {
  const qx = (px - cx) / rx;
  const qy = (py - cy) / ry;
  const qz = (pz - cz) / rz;
  const k0 = Math.sqrt(qx * qx + qy * qy + qz * qz);
  const sx = qx / rx;
  const sy = qy / ry;
  const sz = qz / rz;
  const k1 = Math.sqrt(sx * sx + sy * sy + sz * sz);
  if (k1 < 1e-9) return -Math.min(rx, ry, rz);
  return (k0 * (k0 - 1)) / k1;
}

function capsule(px: number, py: number, pz: number, ax: number, ay: number, az: number, bx: number, by: number, bz: number, r: number): number {
  const pax = px - ax;
  const pay = py - ay;
  const paz = pz - az;
  const bax = bx - ax;
  const bay = by - ay;
  const baz = bz - az;
  let h = (pax * bax + pay * bay + paz * baz) / (bax * bax + bay * bay + baz * baz);
  h = h < 0 ? 0 : h > 1 ? 1 : h;
  const dx = pax - bax * h;
  const dy = pay - bay * h;
  const dz = paz - baz * h;
  return Math.sqrt(dx * dx + dy * dy + dz * dz) - r;
}

function smin(a: number, b: number, k: number): number {
  const h = Math.max(k - Math.abs(a - b), 0) / k;
  return Math.min(a, b) - h * h * k * 0.25;
}

/** Smooth subtraction of `hole` from `d`. */
function cut(d: number, hole: number, k: number): number {
  return -smin(-d, hole, k);
}

/** Skull: cranium, brow, cheekbones, upper jaw, orbits, nasal opening and a separate-reading mandible. */
export function skullSDF(x: number, y: number, z: number): number {
  const ax = Math.abs(x);
  let d = ellipsoid(x, y, z, 0, 1.664, -0.01, 0.066, 0.074, 0.078);
  d = smin(d, ellipsoid(x, y, z, 0, 1.615, 0.03, 0.055, 0.05, 0.05), 0.025);
  d = smin(d, ellipsoid(x, y, z, 0, 1.578, 0.045, 0.034, 0.021, 0.028), 0.02);
  d = smin(d, capsule(ax, y, z, 0.03, 1.606, 0.06, 0.058, 1.601, 0.018, 0.0085), 0.012);
  d = cut(d, ellipsoid(ax, y, z, 0.026, 1.628, 0.075, 0.0195, 0.0175, 0.02), 0.006);
  d = cut(d, ellipsoid(x, y, z, 0, 1.597, 0.08, 0.0085, 0.014, 0.016), 0.004);
  let jaw = capsule(ax, y, z, 0.046, 1.61, -0.002, 0.043, 1.566, 0.006, 0.0072);
  jaw = smin(jaw, capsule(ax, y, z, 0.043, 1.566, 0.006, 0.022, 1.549, 0.047, 0.0078), 0.008);
  jaw = smin(jaw, capsule(ax, y, z, 0.022, 1.549, 0.047, 0, 1.547, 0.053, 0.0088), 0.008);
  return smin(d, jaw, 0.004);
}

/** Brain: two folded hemispheres with a midline fissure, cerebellum and brainstem. */
export function brainSDF(x: number, y: number, z: number): number {
  const ax = Math.abs(x);
  let cerebrum = ellipsoid(ax, y, z, 0.027, 1.672, -0.012, 0.028, 0.05, 0.067);
  cerebrum = smin(cerebrum, ellipsoid(x, y, z, 0, 1.664, -0.012, 0.02, 0.04, 0.062), 0.01);
  const folds =
    Math.sin(x * 270 + Math.sin(z * 190) * 1.7) *
    Math.sin(y * 250 + Math.sin(x * 160) * 1.7) *
    Math.sin(z * 230 + Math.sin(y * 140) * 1.7);
  cerebrum += 0.0016 * folds;
  let d = smin(cerebrum, ellipsoid(x, y, z, 0, 1.628, -0.045, 0.038, 0.02, 0.024), 0.008);
  d = smin(d, capsule(x, y, z, 0, 1.632, -0.028, 0, 1.585, -0.02, 0.0105), 0.01);
  return d;
}

export function buildSkullMesh(step = 0.0028): BodyMeshData {
  return meshField(skullSDF, { x0: -0.08, x1: 0.08, y0: 1.52, y1: 1.75, z0: -0.1, z1: 0.1 }, step, HEAD);
}

export function buildBrainMesh(step = 0.0024): BodyMeshData {
  return meshField(brainSDF, { x0: -0.07, x1: 0.07, y0: 1.57, y1: 1.735, z0: -0.09, z1: 0.07 }, step, HEAD, 0.0006);
}
