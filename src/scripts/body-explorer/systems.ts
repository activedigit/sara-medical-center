/**
 * Body systems shown by the 3D explorer, in the order of the picker buttons (src/data/bodySystems.ts),
 * and the brightness rules shared by the live scene (scene.ts) and the pre-rendered turntable
 * (turntable.ts), so both light the body the same way. No three.js here.
 */
export const HEART = 0;
export const CIRCULATION = 1;
export const LUNGS = 2;
export const NERVOUS = 3;
export const SKELETON = 4;
export const DIGESTIVE = 5;
export const SYSTEM_COUNT = 6;
/** Drawn faintly for context but not selectable (the kidneys). */
export const NEUTRAL = 6;
/** The skin, i.e. the outline of the body. A tap on it keeps the current selection. */
export const SKIN = 7;
export const GROUP_COUNT = 8;

/** Brightness of each group while nothing is selected: the heart and the blood vessels lead. */
export const REST_LEVELS = [1, 1, 0.62, 0.62, 0.55, 0.6, 0.5, 1];
/** While a system is selected, everything else fades to this share of its resting brightness. */
export const DIM = 0.35;
export const SELECTED_LEVEL = 1.5;
/** The heart and the blood vessels belong together: selecting one keeps the other lit. */
export const LINKED_LEVEL = 0.85;
export const HOVER_BOOST = 0.4;

export function linkedTo(system: number | null): number | null {
  if (system === HEART) return CIRCULATION;
  if (system === CIRCULATION) return HEART;
  return null;
}

/** Brightness of group `group` (a system, NEUTRAL or SKIN) for a selection and a hovered system. */
export function levelFor(group: number, selected: number | null, hovered: number | null): number {
  let level: number;
  if (selected === null) level = REST_LEVELS[group];
  else if (group === selected) level = SELECTED_LEVEL;
  else if (group === linkedTo(selected)) level = LINKED_LEVEL;
  else level = REST_LEVELS[group] * DIM;
  if (hovered !== null && group === hovered && group !== selected) level += HOVER_BOOST;
  return level;
}

/** Double-pulse "lub-dub" at about 69 beats per minute, 0..~1. */
export function heartbeat(t: number): number {
  const p = (t * 1.15) % 1;
  return Math.exp(-(((p - 0.08) / 0.045) ** 2)) + 0.55 * Math.exp(-(((p - 0.26) / 0.05) ** 2));
}

/** Breathing, 0 (out) .. 1 (in), about 13 breaths a minute. */
export function breathing(t: number): number {
  return 0.5 - 0.5 * Math.cos((t / 4.6) * Math.PI * 2);
}

/** A system's point as placed on the stage this frame. */
export interface HotspotSpot {
  system: number;
  x: number;
  y: number;
  /** How squarely the point faces the camera, -1..1. */
  facing: number;
  hidden: boolean;
}

/**
 * The closest two visible points may come, in CSS pixels: their 12 px dots (15 px when lit) still read as
 * two. Taps do not depend on it: BodyExplorer.astro answers a pointer on the points' buttons, which may
 * overlap, for the nearest visible point.
 */
export const HOTSPOT_MIN_GAP = 20;

/**
 * As the body turns, two points can pass in front of each other (the heart and the lungs do). Keeps only
 * one of any two that come closer than HOTSPOT_MIN_GAP: the chosen system's first, then the hovered one's,
 * then the one facing the camera more squarely. Hides the others in place.
 */
export function separateHotspots(spots: HotspotSpot[], chosen: number | null, hovered: number | null): void {
  const rank = (spot: HotspotSpot) => (spot.system === chosen ? 2 : spot.system === hovered ? 1 : 0);
  const order = spots.filter((spot) => !spot.hidden).sort((a, b) => rank(b) - rank(a) || b.facing - a.facing);
  const kept: HotspotSpot[] = [];
  for (const spot of order) {
    if (kept.some((k) => Math.hypot(k.x - spot.x, k.y - spot.y) < HOTSPOT_MIN_GAP)) spot.hidden = true;
    else kept.push(spot);
  }
}
