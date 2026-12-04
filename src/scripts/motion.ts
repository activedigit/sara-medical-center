/**
 * Motion runtime: scroll reveals + in-view play/pause for decorative loops.
 *
 * Shared contract (any component can use it):
 *   data-reveal              "" | "up" | "fade" | "scale" | "start" | "end"   (start/end follow the text direction)
 *   data-reveal-delay="120"  extra delay in ms
 *   data-reveal-stagger      on a container: its [data-reveal] descendants that reveal together cascade in
 *                            DOM order (80ms steps by default, or the attribute value in ms; capped)
 *   Revealed elements get the class "is-revealed".
 *
 * Internal helper:
 *   data-inview              toggles "is-inview" while the element is near the viewport, so CSS can pause
 *                            infinite decorative animations when nobody can see them.
 *
 * Hidden states only exist while <html> has "motion-ok". An inline head script sets it when
 * IntersectionObserver exists and the visitor has not asked for reduced motion. This module confirms it
 * booted by adding "motion-ready"; if it never runs (blocked, failed, threw), the head script removes
 * "motion-ok" at DOMContentLoaded, so content can never stay hidden.
 */

const root = document.documentElement;

const STEP_MS = 80; // gap between items that reveal in the same batch
const MAX_STAGGER_MS = 480; // cap, so long batches never feel sluggish
const SAFETY_MS = 1500; // clear will-change even if animationend never fires
const ROOT_MARGIN = '0px 0px -8% 0px'; // start a touch before the element is fully on screen

/** Inner-page hero bands have their own CSS-only entrance (see global.css), so the observer skips them. */
const PAGE_BAND = 'main > section.bg-navy:first-child';

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

function toMs(value: string | undefined, fallback: number): number {
  const n = Number.parseInt(value ?? '', 10);
  return Number.isFinite(n) && n >= 0 ? n : fallback;
}

function byDocumentOrder(a: Element, b: Element): number {
  if (a === b) return 0;
  return a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
}

/** Show everything immediately (no animation). Used for reduced motion and as the failure path. */
function revealEverything(): void {
  root.classList.remove('motion-ok');
  document.querySelectorAll<HTMLElement>('[data-reveal]').forEach((el) => el.classList.add('is-revealed'));
}

/** Start one element's entrance. will-change lives only for the duration of the animation. */
function play(el: HTMLElement, staggerMs: number): void {
  if (el.classList.contains('is-revealed')) return;

  const delay = staggerMs + toMs(el.dataset.revealDelay, 0);
  el.style.setProperty('--rv-delay', `${delay}ms`);
  el.style.willChange = 'opacity, translate, scale';

  let timer = 0;
  const finish = (event?: Event) => {
    if (event && event.target !== el) return; // ignore animations bubbling up from children
    el.style.willChange = '';
    el.removeEventListener('animationend', finish);
    el.removeEventListener('animationcancel', finish);
    window.clearTimeout(timer);
  };
  el.addEventListener('animationend', finish);
  el.addEventListener('animationcancel', finish);
  timer = window.setTimeout(finish, delay + SAFETY_MS);

  el.classList.add('is-revealed');
}

/** Reveal a set of elements that became visible together, cascading them in DOM order. */
function revealBatch(elements: HTMLElement[]): void {
  elements.sort(byDocumentOrder);
  let cursor = 0;
  for (const el of elements) {
    play(el, Math.min(cursor, MAX_STAGGER_MS));
    const group = el.parentElement?.closest<HTMLElement>('[data-reveal-stagger]');
    cursor += group ? toMs(group.dataset.revealStagger, STEP_MS) : STEP_MS;
  }
}

function initReveals(): void {
  const pending = new Set<HTMLElement>();

  const observer = new IntersectionObserver(
    (entries) => {
      const batch: HTMLElement[] = [];
      for (const entry of entries) {
        if (!entry.isIntersecting) continue;
        const el = entry.target as HTMLElement;
        observer.unobserve(el);
        pending.delete(el);
        batch.push(el);
      }
      if (batch.length) revealBatch(batch);
    },
    { rootMargin: ROOT_MARGIN, threshold: 0 },
  );

  document.querySelectorAll<HTMLElement>('[data-reveal]').forEach((el) => {
    if (el.classList.contains('is-revealed') || el.closest(PAGE_BAND)) return;
    pending.add(el);
    observer.observe(el);
  });
  if (!pending.size) return;

  const takeOver = (el: HTMLElement) => {
    observer.unobserve(el);
    pending.delete(el);
  };

  // Safety net for the bottom of the page: an element sitting in the last few percent of the viewport can
  // never cross the observer's shrunken root once the page cannot scroll any further. When the document
  // end is visible, reveal whatever is pending and actually on screen.
  const end = document.createElement('div');
  end.setAttribute('aria-hidden', 'true');
  end.style.cssText = 'height:1px;margin-top:-1px;pointer-events:none';
  document.body.appendChild(end);
  const endObserver = new IntersectionObserver((entries) => {
    if (!entries.some((entry) => entry.isIntersecting) || !pending.size) return;
    const viewportHeight = window.innerHeight;
    const onScreen = Array.from(pending).filter((el) => {
      const rect = el.getBoundingClientRect();
      return rect.top < viewportHeight && rect.bottom > 0;
    });
    onScreen.forEach(takeOver);
    if (onScreen.length) revealBatch(onScreen);
  });
  endObserver.observe(end);

  // Keyboard users must never land on something invisible: reveal on focus right away.
  document.addEventListener('focusin', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const host = target.closest<HTMLElement>('[data-reveal]:not(.is-revealed)');
    if (host && pending.has(host)) {
      takeOver(host);
      play(host, 0);
    }
  });
}

function initInViewLoops(): void {
  const loops = document.querySelectorAll<HTMLElement>('[data-inview]');
  if (!loops.length) return;
  const observer = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) entry.target.classList.toggle('is-inview', entry.isIntersecting);
    },
    { rootMargin: '80px 0px' },
  );
  loops.forEach((el) => observer.observe(el));
}

function watchReducedMotion(): void {
  const onChange = (event: MediaQueryListEvent) => {
    if (event.matches) revealEverything();
  };
  if (typeof reduceMotion.addEventListener === 'function') reduceMotion.addEventListener('change', onChange);
  else reduceMotion.addListener(onChange); // Safari < 14
}

function boot(): void {
  // Reduced motion or no IntersectionObserver: the head script never enabled hidden states.
  if (!root.classList.contains('motion-ok')) {
    root.classList.add('motion-ready');
    return;
  }
  if (!('IntersectionObserver' in window) || reduceMotion.matches) {
    revealEverything();
    root.classList.add('motion-ready');
    return;
  }
  initReveals();
  initInViewLoops();
  watchReducedMotion();
  root.classList.add('motion-ready');
}

try {
  boot();
} catch {
  revealEverything();
}
