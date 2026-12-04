/**
 * Visual identity of every medical service: one medical glyph + one hue.
 *
 * This is the single source of truth for service icons and colors. It is used by
 * ServiceIcon, ServiceCard, the home services grid, the services listing page and
 * the service detail pages, so a service always looks the same everywhere.
 *
 * Icons are Healthicons glyph names (https://healthicons.org, by Resolve to Save Lives),
 * rendered at build time by ServiceIcon.astro from @iconify-json/healthicons.
 *
 * Hues: seven tones with matched OKLCH lightness and chroma, so no service shouts louder
 * than another and all of them sit comfortably next to the brand navy, teal and cream.
 * General medicine uses the brand teal family. Site chrome (surfaces, headings, links)
 * stays in the brand palette; these hues are only used for the service icon tiles and
 * their soft tints.
 */

export interface ServiceTone {
  /** Light gradient stop (top-left of the icon tile). */
  from: string;
  /** Mid tone, used for tinted shadows, glows and hover washes. */
  mid: string;
  /** Deep gradient stop (bottom-right of the icon tile). */
  to: string;
  /** Very light tint (backgrounds of small tinted chips). */
  soft: string;
  /** Deep readable tone (at least 5.7:1 on white) for small glyphs such as check bullets. */
  ink: string;
}

export interface ServiceVisual {
  /** Iconify name, "healthicons:<glyph>". */
  icon: string;
  tone: ServiceTone;
}

const TONES = {
  coral: { from: '#FD9C5D', mid: '#E9693A', to: '#CF432C', soft: '#FEF2EE', ink: '#A73A1B' },
  teal: { from: '#54D9D1', mid: '#15B1B0', to: '#078588', soft: '#E5FAFA', ink: '#04686B' },
  amber: { from: '#FDC94B', mid: '#F2A119', to: '#E07A03', soft: '#FFF6E7', ink: '#995600' },
  indigo: { from: '#9FA5F9', mid: '#737CE8', to: '#4E5AC9', soft: '#F2F4FF', ink: '#4249AF' },
  rose: { from: '#F58393', mid: '#DA5475', to: '#B63360', soft: '#FEF1F3', ink: '#9F2D4D' },
  sky: { from: '#62C7FC', mid: '#269FE1', to: '#127BBA', soft: '#ECF7FF', ink: '#006096' },
  mint: { from: '#5BDCB1', mid: '#32B487', to: '#148D61', soft: '#E7FBF1', ink: '#0C6F4D' },
} satisfies Record<string, ServiceTone>;

/** Keyed by the service slug (src/content/services/*.json). */
export const SERVICE_VISUALS: Record<string, ServiceVisual> = {
  emergency: { icon: 'healthicons:ambulance', tone: TONES.coral },
  'general-medicine': { icon: 'healthicons:stethoscope', tone: TONES.teal },
  pediatrics: { icon: 'healthicons:child-care', tone: TONES.amber },
  xray: { icon: 'healthicons:xray', tone: TONES.indigo },
  'blood-tests': { icon: 'healthicons:blood-drop', tone: TONES.rose },
  'fractures-suturing': { icon: 'healthicons:cast', tone: TONES.sky },
  dental: { icon: 'healthicons:tooth', tone: TONES.mint },
};

/** Used for any service that has no entry above yet: a medical cross in the brand teal. */
export const DEFAULT_SERVICE_VISUAL: ServiceVisual = { icon: 'healthicons:health-alt', tone: TONES.teal };

export function getServiceVisual(slug: string): ServiceVisual {
  return SERVICE_VISUALS[slug] ?? DEFAULT_SERVICE_VISUAL;
}

/** "#RRGGBB" -> "R G B", so CSS can apply any alpha: rgb(var(--svc-glow) / 0.4). */
function toTriplet(hex: string): string {
  const value = hex.replace('#', '');
  return [0, 2, 4].map((i) => parseInt(value.slice(i, i + 2), 16)).join(' ');
}

/** Inline CSS custom properties for a tone (consumed by ServiceIcon and ServiceCard styles). */
export function toneVars(tone: ServiceTone): string {
  return [
    `--svc-from:${tone.from}`,
    `--svc-to:${tone.to}`,
    `--svc-soft:${tone.soft}`,
    `--svc-ink:${tone.ink}`,
    `--svc-glow:${toTriplet(tone.mid)}`,
    `--svc-shade:${toTriplet(tone.to)}`,
  ].join(';');
}

/* ------------------------------------------------------------------ */
/* Layout planning                                                     */
/* ------------------------------------------------------------------ */

/** The service shown as the large navy tile with the direct call button. */
export const FEATURED_SERVICE_SLUG = 'emergency';

export type ServiceCardVariant = 'feature' | 'banner' | 'wide' | 'compact' | 'detail';

interface ServiceLike {
  data: { slug: string; order: number };
}

export interface ServiceCell<T> {
  service: T;
  variant: ServiceCardVariant;
  /** Grid placement classes for the cell (written out in full so Tailwind can see them). */
  cellClass: string;
}

/** Display order: the `order` field, then the slug, so ties are always resolved the same way. */
export function sortServices<T extends ServiceLike>(services: T[]): T[] {
  return [...services].sort((a, b) => a.data.order - b.data.order || a.data.slug.localeCompare(b.data.slug));
}

const LG_SPAN: Record<number, string> = {
  1: 'lg:col-span-1',
  2: 'lg:col-span-2',
  4: 'lg:col-span-4',
};

/** Column spans that pack `count` items into full rows of 4 (the last row is filled by widening items). */
function fillRows(count: number): number[] {
  const spans = Array.from({ length: count }, () => 1);
  const tail = count % 4;
  const first = count - tail;
  if (tail === 1) spans[first] = 4;
  if (tail === 2) spans[first] = spans[first + 1] = 2;
  if (tail === 3) spans[first] = 2;
  return spans;
}

/**
 * Home page bento (exactly one cell per service, never an empty slot):
 *   < sm  : 1 column.
 *   sm-md : 2 columns; the featured tile spans both (an odd last item spans both too).
 *   lg    : 4 columns; the featured tile is 2x2, the next two services are wide tiles beside it,
 *           the rest fill complete rows below.
 * With today's 7 services: [E E P P] [E E G G] [X B F D].
 */
export function planHomeBento<T extends ServiceLike>(services: T[]): ServiceCell<T>[] {
  const featured = services.find((s) => s.data.slug === FEATURED_SERVICE_SLUG);
  const rest = services.filter((s) => s !== featured);
  const smTail = rest.length % 2 === 1 ? rest.length - 1 : -1;
  const cells: ServiceCell<T>[] = [];

  let lgSpans: number[];
  if (featured && rest.length >= 2) {
    cells.push({ service: featured, variant: 'feature', cellClass: 'sm:col-span-2 lg:row-span-2' });
    lgSpans = [2, 2, ...fillRows(rest.length - 2)];
  } else {
    if (featured) cells.push({ service: featured, variant: 'banner', cellClass: 'sm:col-span-2 lg:col-span-4' });
    lgSpans = fillRows(rest.length);
  }

  rest.forEach((service, i) => {
    const lg = lgSpans[i];
    cells.push({
      service,
      variant: lg > 1 ? 'wide' : 'compact',
      cellClass: [i === smTail && 'sm:col-span-2', LG_SPAN[lg]].filter(Boolean).join(' '),
    });
  });
  return cells;
}

/**
 * Services listing page: 1 column, then 2 columns from md. The featured service is a
 * full-width banner; an odd last card spans both columns, so the grid never has a hole.
 */
export function planServiceList<T extends ServiceLike>(services: T[]): ServiceCell<T>[] {
  const featured = services.find((s) => s.data.slug === FEATURED_SERVICE_SLUG);
  const rest = services.filter((s) => s !== featured);
  const cells: ServiceCell<T>[] = [];
  if (featured) cells.push({ service: featured, variant: 'banner', cellClass: 'md:col-span-2' });
  rest.forEach((service, i) => {
    const isOddTail = rest.length % 2 === 1 && i === rest.length - 1;
    cells.push({ service, variant: 'detail', cellClass: isOddTail ? 'md:col-span-2' : '' });
  });
  return cells;
}
