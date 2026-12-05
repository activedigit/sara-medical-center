/**
 * Geometry helpers for the anatomy: tubes swept along smooth curves (blood vessels, nerves, airways,
 * the gut) whose radius may change along the way, branching trees of them, and deformed spheres for
 * organs. Tubes carry an `aFlow` attribute: the distance in metres along the direction things move
 * (blood, nerve signals, food), which the hologram shader turns into travelling pulses of light.
 *
 * Coordinates as in sdf.ts: metres, y up, feet on y = 0, facing +z, the person's left is +x.
 */
import { BufferAttribute, BufferGeometry, CatmullRomCurve3, SphereGeometry, Vector3 } from 'three';
import { mergeGeometries, mergeVertices } from 'three/examples/jsm/utils/BufferGeometryUtils.js';

export type V3 = [number, number, number];

export interface TubeOptions {
  /** radius in metres, constant or a function of the position along the curve (0..1) */
  radius: number | ((t: number) => number);
  /** sides around the tube */
  radial?: number;
  /** distance between rings along the curve, in metres */
  step?: number;
  /** aFlow at the start of the curve */
  flowStart?: number;
  /** +1 if the flow runs from the first point to the last, -1 the other way */
  flowSign?: number;
}

export interface Tube {
  geometry: BufferGeometry;
  curve: CatmullRomCurve3;
  length: number;
}

export function tube(points: V3[], o: TubeOptions): Tube {
  const curve = new CatmullRomCurve3(
    points.map((p) => new Vector3(p[0], p[1], p[2])),
    false,
    'centripetal',
  );
  const length = curve.getLength();
  const segments = Math.max(2, Math.ceil(length / (o.step ?? 0.007)));
  const radial = o.radial ?? 6;
  const radiusAt = typeof o.radius === 'number' ? () => o.radius as number : o.radius;
  const frames = curve.computeFrenetFrames(segments, false);
  const ring = radial + 1;
  const position = new Float32Array((segments + 1) * ring * 3);
  const normal = new Float32Array((segments + 1) * ring * 3);
  const flow = new Float32Array((segments + 1) * ring);
  const p = new Vector3();
  const n = new Vector3();
  const h = 0.5 / segments;
  for (let i = 0; i <= segments; i++) {
    const u = i / segments;
    curve.getPointAt(u, p);
    const r = radiusAt(u);
    // How fast the radius changes, so the normals of a widening or closing tube tilt with it.
    const a = Math.max(u - h, 0);
    const b = Math.min(u + h, 1);
    const slope = (radiusAt(b) - radiusAt(a)) / ((b - a) * length);
    const T = frames.tangents[i];
    const N = frames.normals[i];
    const B = frames.binormals[i];
    const f = (o.flowStart ?? 0) + (o.flowSign ?? 1) * u * length;
    for (let j = 0; j <= radial; j++) {
      const v = (j / radial) * Math.PI * 2;
      const sin = Math.sin(v);
      const cos = -Math.cos(v);
      n.set(cos * N.x + sin * B.x, cos * N.y + sin * B.y, cos * N.z + sin * B.z);
      const k = i * ring + j;
      position[k * 3] = p.x + n.x * r;
      position[k * 3 + 1] = p.y + n.y * r;
      position[k * 3 + 2] = p.z + n.z * r;
      n.addScaledVector(T, -slope).normalize();
      normal[k * 3] = n.x;
      normal[k * 3 + 1] = n.y;
      normal[k * 3 + 2] = n.z;
      flow[k] = f;
    }
  }
  const index: number[] = [];
  for (let i = 0; i < segments; i++) {
    for (let j = 0; j < radial; j++) {
      const a0 = i * ring + j;
      const b0 = (i + 1) * ring + j;
      index.push(a0, b0, a0 + 1, b0, b0 + 1, a0 + 1);
    }
  }
  const geometry = new BufferGeometry();
  geometry.setAttribute('position', new BufferAttribute(position, 3));
  geometry.setAttribute('normal', new BufferAttribute(normal, 3));
  geometry.setAttribute('aFlow', new BufferAttribute(flow, 1));
  geometry.setIndex(index);
  return { geometry, curve, length };
}

/** A vessel or nerve: a curve through `pts` and the branches leaving it. */
export interface Branch {
  pts: V3[];
  /** radius at the start and at the end (or one radius throughout) */
  r: number | [number, number];
  kids?: Branch[];
}

function nearestU(curve: CatmullRomCurve3, point: V3): number {
  const q = new Vector3(point[0], point[1], point[2]);
  const p = new Vector3();
  let best = 0;
  let bestD = Infinity;
  for (let i = 0; i <= 120; i++) {
    curve.getPointAt(i / 120, p);
    const d = p.distanceToSquared(q);
    if (d < bestD) {
      bestD = d;
      best = i / 120;
    }
  }
  return best;
}

/**
 * Sweeps a tree of branches. Each branch's aFlow carries on from the point of its parent nearest to
 * where it starts, so pulses run on from a trunk into its branches. `sign` +1: the flow runs from the
 * roots outwards (arteries, nerves); -1: towards the roots (veins).
 */
export function tree(roots: Branch[], sign: 1 | -1, step?: number): BufferGeometry {
  const parts: BufferGeometry[] = [];
  const grow = (b: Branch, start: number) => {
    const [r0, r1] = typeof b.r === 'number' ? [b.r, b.r] : b.r;
    const big = Math.max(r0, r1);
    const t = tube(b.pts, {
      radius: (u) => r0 + (r1 - r0) * u,
      radial: big > 0.007 ? 12 : big > 0.0035 ? 8 : 6,
      step,
      flowStart: start,
      flowSign: sign,
    });
    parts.push(t.geometry);
    for (const kid of b.kids ?? []) grow(kid, start + sign * nearestU(t.curve, kid.pts[0]) * t.length);
  };
  roots.forEach((root) => grow(root, 0));
  return merge(parts);
}

/** The same branch on the other side of the body. */
export function mirror(b: Branch): Branch {
  return { pts: b.pts.map(([x, y, z]) => [-x, y, z] as V3), r: b.r, kids: b.kids?.map(mirror) };
}

/** Points given for the person's left side (+x), placed on side `s` (1 left, -1 right). */
export const onSide = (s: number, pts: V3[]): V3[] => pts.map(([x, y, z]) => [s * x, y, z] as V3);

/**
 * Merges parts into one geometry with position, normal and, if `flow`, aFlow (zero where a part has
 * none). Texture coordinates and anything else are dropped.
 */
export function merge(parts: BufferGeometry[], flow = true): BufferGeometry {
  for (const g of parts) {
    for (const name of Object.keys(g.attributes)) {
      if (name !== 'position' && name !== 'normal' && name !== 'aFlow') g.deleteAttribute(name);
    }
    const hasFlow = Boolean(g.getAttribute('aFlow'));
    if (flow && !hasFlow) g.setAttribute('aFlow', new BufferAttribute(new Float32Array(g.getAttribute('position').count), 1));
    if (!flow && hasFlow) g.deleteAttribute('aFlow');
  }
  const merged = mergeGeometries(parts, false);
  parts.forEach((g) => g.dispose());
  if (!merged) throw new Error('geometry merge failed');
  return merged;
}

/**
 * A unit sphere reshaped point by point (organs). `shape` maps a point of the unit sphere to the
 * organ's surface; normals are recomputed with the seams welded, so the shading has no creases.
 */
export function shapedSphere(shape: (x: number, y: number, z: number) => V3, widthSegments = 32, heightSegments = 22): BufferGeometry {
  const sphere = new SphereGeometry(1, widthSegments, heightSegments);
  sphere.deleteAttribute('normal');
  sphere.deleteAttribute('uv');
  const welded = mergeVertices(sphere, 1e-5);
  sphere.dispose();
  const pos = welded.getAttribute('position');
  for (let i = 0; i < pos.count; i++) {
    const [x, y, z] = shape(pos.getX(i), pos.getY(i), pos.getZ(i));
    pos.setXYZ(i, x, y, z);
  }
  welded.computeVertexNormals();
  return welded;
}

/* ------------------------------------------------------------------ branching (lungs) */

/** Small deterministic random generator, so the generated trees look the same on every visit. */
export function random(seed: number): () => number {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

const sub = (a: V3, b: V3): V3 => [a[0] - b[0], a[1] - b[1], a[2] - b[2]];
const addScaled = (a: V3, d: V3, s: number): V3 => [a[0] + d[0] * s, a[1] + d[1] * s, a[2] + d[2] * s];
const cross = (a: V3, b: V3): V3 => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
export function normalize(a: V3): V3 {
  const l = Math.hypot(a[0], a[1], a[2]) || 1;
  return [a[0] / l, a[1] / l, a[2] / l];
}

export interface GrowOptions {
  /** whether a point lies where the branches may go (e.g. inside a lung) */
  inside: (p: V3) => boolean;
  /** generations of forks after this branch */
  depth: number;
  /** half-angle between the two children, radians */
  spread?: number;
  rand: () => number;
}

/**
 * A forking tree (bronchi, pulmonary vessels): a branch from `start` along `dir`, then two children
 * at each generation, the plane of each fork turned a quarter turn from the last, shortened where
 * they would leave the allowed volume.
 */
export function growBranches(start: V3, dir: V3, length: number, radius: number, o: GrowOptions, plane?: V3): Branch | null {
  const d = normalize(dir);
  let len = length;
  let end = addScaled(start, d, len);
  for (let k = 0; k < 5 && !o.inside(end); k++) {
    len *= 0.7;
    end = addScaled(start, d, len);
  }
  if (!o.inside(end) || len < 0.004) return null;
  const bend: V3 = [(o.rand() - 0.5) * len * 0.16, (o.rand() - 0.5) * len * 0.16, (o.rand() - 0.5) * len * 0.16];
  const mid: V3 = [(start[0] + end[0]) / 2 + bend[0], (start[1] + end[1]) / 2 + bend[1], (start[2] + end[2]) / 2 + bend[2]];
  const branch: Branch = { pts: [start, mid, end], r: [radius, radius * 0.85] };
  if (o.depth > 0) {
    let n = plane ? cross(d, plane) : cross(d, [0, 1, 0]);
    if (Math.hypot(...n) < 1e-3) n = cross(d, [1, 0, 0]);
    n = normalize(n);
    const spread = o.spread ?? 0.5;
    const kids: Branch[] = [];
    for (const s of [1, -1]) {
      const a = spread * (0.7 + 0.6 * o.rand());
      const kd = normalize(addScaled(addScaled([0, 0, 0], d, Math.cos(a)), n, s * Math.sin(a)));
      const kid = growBranches(end, kd, len * (0.7 + 0.15 * o.rand()), radius * 0.74, { ...o, depth: o.depth - 1 }, n);
      if (kid) kids.push(kid);
    }
    if (kids.length) branch.kids = kids;
  }
  return branch;
}

export const direction = (from: V3, to: V3): V3 => normalize(sub(to, from));
