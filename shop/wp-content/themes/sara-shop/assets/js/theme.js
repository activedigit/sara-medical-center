/**
 * Sara Shop theme script (vanilla, deferred, no dependencies).
 *
 * 1. Language switcher        port of the site's LanguageSwitcher.astro script
 * 2. Mobile drawer            port of MobileMenu.astro (focus trap, Escape, backdrop)
 * 3. Sticky header            port of Header.astro (scrolled shadow, --header-h)
 * 4. Motion runtime           port of src/scripts/motion.ts (footer and section reveals)
 * 5. Language preference      store port of the site's redirect (Polylang URLs, never on cart or checkout)
 * 6. Cart link                accessible name follows the count that WooCommerce's cart fragments update
 * 7. Quick contact guard      the floating buttons and the bottom bar step aside while they would cover a store
 *                             button or field
 * 8. Notice scrolling         WooCommerce's scroll to notices, kept clear of the sticky header
 *
 * Animations touch only transform and opacity, and every part honors prefers-reduced-motion.
 */
(function () {
  'use strict';

  var root = document.documentElement;
  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

  function run(name, fn) {
    try {
      fn();
    } catch (e) {
      if (window.console && console.error) console.error('[sara-shop] ' + name, e);
    }
  }

  /* 1. Language switcher: disclosure pattern (a button and a plain list of links, no arrow-key contract). */
  function initLanguageSwitcher() {
    document.querySelectorAll('[data-lang-switcher]').forEach(function (switcher) {
      var toggle = switcher.querySelector('[data-lang-toggle]');
      var menu = switcher.querySelector('[data-lang-menu]');
      if (!toggle || !menu) return;
      var isOpen = function () {
        return !menu.classList.contains('hidden');
      };
      var close = function () {
        menu.classList.add('hidden');
        toggle.setAttribute('aria-expanded', 'false');
      };
      var open = function () {
        menu.classList.remove('hidden');
        toggle.setAttribute('aria-expanded', 'true');
      };
      toggle.addEventListener('click', function (e) {
        e.stopPropagation();
        if (isOpen()) close();
        else open();
      });
      document.addEventListener('click', function (e) {
        if (!switcher.contains(e.target)) close();
      });
      // Keyboard users tabbing past the last language link leave the switcher: close the list behind them.
      switcher.addEventListener('focusout', function (e) {
        var next = e.relatedTarget;
        if (next instanceof Node && !switcher.contains(next)) close();
      });
      document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || !isOpen()) return;
        var focusWasInside = switcher.contains(document.activeElement);
        close();
        if (focusWasInside) toggle.focus();
      });
      switcher.querySelectorAll('[data-lang-link]').forEach(function (link) {
        link.addEventListener('click', function () {
          try {
            var code = link.getAttribute('data-lang-link');
            if (code) {
              localStorage.setItem('saraLang', code);
              sessionStorage.setItem('langSwitchHandled', '1');
            }
          } catch (err) {
            /* storage unavailable */
          }
        });
      });
    });
  }

  /* 2. Mobile drawer: focus moves into it, Tab stays inside, Escape, the close button or the backdrop close it. */
  function initDrawer() {
    var toggle = document.querySelector('[data-mobile-toggle]');
    var menu = document.querySelector('[data-mobile-menu]');
    var panel = menu && menu.querySelector('[data-mobile-panel]');
    var closeButton = menu && menu.querySelector('[data-mobile-close]');
    var backdrop = menu && menu.querySelector('[data-mobile-backdrop]');
    if (!toggle || !menu || !panel) return;

    var isOpen = function () {
      return !menu.classList.contains('hidden');
    };
    var focusables = function () {
      return Array.prototype.filter.call(panel.querySelectorAll('a[href], button:not([disabled])'), function (el) {
        return el.getClientRects().length > 0;
      });
    };
    var open = function () {
      menu.classList.remove('hidden');
      toggle.setAttribute('aria-expanded', 'true');
      document.body.style.overflow = 'hidden';
      if (closeButton) closeButton.focus();
    };
    var dismiss = function (returnFocus) {
      if (!isOpen()) return;
      menu.classList.add('hidden');
      toggle.setAttribute('aria-expanded', 'false');
      document.body.style.overflow = '';
      if (returnFocus !== false) toggle.focus();
    };

    toggle.addEventListener('click', open);
    if (closeButton) closeButton.addEventListener('click', function () { dismiss(); });
    if (backdrop) backdrop.addEventListener('click', function () { dismiss(); });
    document.addEventListener('keydown', function (e) {
      if (!isOpen()) return;
      if (e.key === 'Escape') {
        e.preventDefault();
        dismiss();
        return;
      }
      if (e.key !== 'Tab') return;
      var items = focusables();
      if (!items.length) return;
      var first = items[0];
      var last = items[items.length - 1];
      var active = document.activeElement;
      var inside = active instanceof Node && panel.contains(active);
      if (e.shiftKey && (active === first || !inside)) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && (active === last || !inside)) {
        e.preventDefault();
        first.focus();
      }
    });
    // The drawer only exists below the lg breakpoint: close it if the window grows past it.
    var wide = window.matchMedia('(min-width: 1024px)');
    var onWide = function (mq) {
      if (mq.matches) dismiss(false);
    };
    if (typeof wide.addEventListener === 'function') wide.addEventListener('change', onWide);
    else if (typeof wide.addListener === 'function') wide.addListener(onWide);
  }

  /* 3. Sticky header: shadow once the page scrolls, and its height for html { scroll-padding-top }. */
  function initHeader() {
    var header = document.querySelector('[data-site-header]');
    var sentinel = document.querySelector('[data-header-sentinel]');
    if (header && 'ResizeObserver' in window) {
      new ResizeObserver(function () {
        root.style.setProperty('--header-h', header.offsetHeight + 'px');
      }).observe(header);
    }
    if (header && sentinel && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (entries) {
        var latest = entries[entries.length - 1];
        header.classList.toggle('is-scrolled', !latest.isIntersecting);
      }).observe(sentinel);
    }
  }

  /* 4. Motion runtime: scroll reveals ([data-reveal], [data-reveal-stagger]) and in-view loops ([data-inview]). */
  function initMotion() {
    var STEP_MS = 80; // gap between items that reveal in the same batch
    var MAX_STAGGER_MS = 480; // cap, so long batches never feel sluggish
    var SAFETY_MS = 1500; // clear will-change even if animationend never fires
    var ROOT_MARGIN = '0px 0px -8% 0px'; // start a touch before the element is fully on screen
    // Inner-page bands have their own CSS-only entrance, so the observer skips them.
    var PAGE_BAND = 'main > section.bg-navy:first-child';

    function toMs(value, fallback) {
      var n = parseInt(value || '', 10);
      return isFinite(n) && n >= 0 ? n : fallback;
    }
    function byDocumentOrder(a, b) {
      if (a === b) return 0;
      return a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
    }
    function revealEverything() {
      root.classList.remove('motion-ok');
      document.querySelectorAll('[data-reveal]').forEach(function (el) {
        el.classList.add('is-revealed');
      });
    }
    function play(el, staggerMs) {
      if (el.classList.contains('is-revealed')) return;
      var delay = staggerMs + toMs(el.getAttribute('data-reveal-delay'), 0);
      el.style.setProperty('--rv-delay', delay + 'ms');
      el.style.willChange = 'opacity, translate, scale';
      var timer = 0;
      var finish = function (event) {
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
    function revealBatch(elements) {
      elements.sort(byDocumentOrder);
      var cursor = 0;
      elements.forEach(function (el) {
        play(el, Math.min(cursor, MAX_STAGGER_MS));
        var group = el.parentElement && el.parentElement.closest('[data-reveal-stagger]');
        cursor += group ? toMs(group.getAttribute('data-reveal-stagger'), STEP_MS) : STEP_MS;
      });
    }
    function initReveals() {
      var pending = new Set();
      var observer = new IntersectionObserver(
        function (entries) {
          var batch = [];
          entries.forEach(function (entry) {
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target);
            pending.delete(entry.target);
            batch.push(entry.target);
          });
          if (batch.length) revealBatch(batch);
        },
        { rootMargin: ROOT_MARGIN, threshold: 0 }
      );
      document.querySelectorAll('[data-reveal]').forEach(function (el) {
        if (el.classList.contains('is-revealed') || el.closest(PAGE_BAND)) return;
        pending.add(el);
        observer.observe(el);
      });
      if (!pending.size) return;

      var takeOver = function (el) {
        observer.unobserve(el);
        pending.delete(el);
      };
      // Bottom of the page: an element in the last few percent of the viewport can never cross the shrunken
      // root once the page cannot scroll further. When the document end is visible, reveal what is on screen.
      var end = document.createElement('div');
      end.setAttribute('aria-hidden', 'true');
      end.style.cssText = 'height:1px;margin-top:-1px;pointer-events:none';
      document.body.appendChild(end);
      new IntersectionObserver(function (entries) {
        if (!entries.some(function (entry) { return entry.isIntersecting; }) || !pending.size) return;
        var viewportHeight = window.innerHeight;
        var onScreen = Array.from(pending).filter(function (el) {
          var rect = el.getBoundingClientRect();
          return rect.top < viewportHeight && rect.bottom > 0;
        });
        onScreen.forEach(takeOver);
        if (onScreen.length) revealBatch(onScreen);
      }).observe(end);
      // Keyboard users must never land on something invisible: reveal on focus right away.
      document.addEventListener('focusin', function (event) {
        var target = event.target;
        if (!(target instanceof Element)) return;
        var host = target.closest('[data-reveal]:not(.is-revealed)');
        if (host && pending.has(host)) {
          takeOver(host);
          play(host, 0);
        }
      });
    }
    function initInViewLoops() {
      var loops = document.querySelectorAll('[data-inview]');
      if (!loops.length) return;
      var observer = new IntersectionObserver(
        function (entries) {
          entries.forEach(function (entry) {
            entry.target.classList.toggle('is-inview', entry.isIntersecting);
          });
        },
        { rootMargin: '80px 0px' }
      );
      loops.forEach(function (el) { observer.observe(el); });
    }
    function watchReducedMotion() {
      var onChange = function (event) {
        if (event.matches) revealEverything();
      };
      if (typeof reduceMotion.addEventListener === 'function') reduceMotion.addEventListener('change', onChange);
      else if (typeof reduceMotion.addListener === 'function') reduceMotion.addListener(onChange);
    }

    try {
      // Reduced motion or no IntersectionObserver: the head script never enabled the hidden states.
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
    } catch (e) {
      revealEverything();
    }
  }

  /*
   * 5. Language preference for return visits (store port of the site's script). The stored language is applied
   * through the switcher's Polylang URL, only when this page has a real translation in that language, never on
   * cart, checkout or account pages, and without the query string (which could repeat ?add-to-cart=).
   * An explicit link from the site wins over the remembered language (D1): the page's language is stored instead.
   */
  function fromSisterSite() {
    try {
      var body = document.body;
      var site = body.getAttribute('data-site-url');
      var own = body.getAttribute('data-store-url') || '';
      var ref = document.referrer;
      if (!site || !ref || (own && ref.indexOf(own + '/') === 0)) return false;
      var s = new URL(site);
      var r = new URL(ref);
      if (r.origin !== s.origin) return false;
      // Browsers send only the origin on cross-origin links, so a bare origin counts when the site has its own origin.
      if (r.pathname === '/' && s.origin !== window.location.origin) return true;
      var p = s.pathname.replace(/\/+$/, '');
      return r.pathname === p || r.pathname.indexOf(p + '/') === 0;
    } catch (e) {
      return false;
    }
  }

  function initLanguageRedirect() {
    try {
      var currentLang = (root.getAttribute('lang') || '').slice(0, 2); // ar-IL -> ar
      if (!/^(ar|he|en)$/.test(currentLang)) return;
      if (fromSisterSite()) {
        localStorage.setItem('saraLang', currentLang);
        return;
      }
      var stored = localStorage.getItem('saraLang');
      if (!stored) {
        localStorage.setItem('saraLang', currentLang);
        return;
      }
      if (stored === currentLang || sessionStorage.getItem('langSwitchHandled')) return;
      sessionStorage.setItem('langSwitchHandled', '1');
      if (document.body.hasAttribute('data-no-lang-redirect')) return;
      if (!/^(ar|he|en)$/.test(stored)) return;
      var link = document.querySelector('[data-lang-link="' + stored + '"][data-translated="1"]');
      if (link && link.href && link.href !== window.location.href) window.location.replace(link.href);
    } catch (e) {
      /* storage unavailable */
    }
  }

  /*
   * 6. Cart link. WooCommerce replaces the count badge (span.sara-cart-count) after every cart change; the link's
   * accessible name is rebuilt here in the page's language from the templates printed in data-cart-labels.
   */
  function initCartLink() {
    var link = document.querySelector('[data-cart-link]');
    if (!link) return;
    var labels = {};
    try {
      labels = JSON.parse(link.getAttribute('data-cart-labels') || '{}') || {};
    } catch (e) {
      return;
    }
    var lang = link.getAttribute('data-cart-lang') || 'ar';
    var category = function (n) {
      if (n === 0) return 'zero';
      if (n === 1) return 'one';
      if (n === 2) return 'two';
      if (lang === 'ar') {
        var rest = n % 100;
        if (rest >= 3 && rest <= 10) return 'few';
        if (rest >= 11) return 'many';
      }
      return 'other';
    };
    var update = function () {
      var badge = link.querySelector('.sara-cart-count');
      if (!badge) return;
      var n = parseInt(badge.getAttribute('data-count') || '0', 10) || 0;
      var template = labels[category(n)] || labels.other;
      if (template) {
        var label = template.replace('%d', String(n));
        if (link.getAttribute('aria-label') !== label) link.setAttribute('aria-label', label);
      }
    };
    new MutationObserver(update).observe(link, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-count'] });
    update();
  }

  /*
   * 7. Quick contact guard. The bottom bar (below md) and the floating buttons (md and up) are fixed over the page.
   * While a store control (button, field, place order) passes underneath, the visible one fades out and stops
   * taking clicks; it comes back once nothing is underneath for a moment. Below md the bar also steps aside while
   * a form field has focus (the on-screen keyboard is open). It never hides while it holds the focus itself.
   */
  function initCtaGuard() {
    if (!('IntersectionObserver' in window)) return;
    var guards = Array.prototype.slice.call(document.querySelectorAll('[data-cta-guard]'));
    var main = document.getElementById('main');
    if (!guards.length || !main) return;

    var TARGETS = [
      'button',
      '.button',
      'input:not([type="hidden"])',
      'select',
      'textarea',
      '.select2-container',
      '#place_order',
      '.added_to_cart',
      '.woocommerce-pagination a',
      '.reset_variations',
    ].join(',');
    // The floating buttons (md and up) also step aside for the cart and checkout totals rows, so the call button never
    // covers the order total (D5). The mobile bar keeps to controls.
    var DESKTOP_TARGETS = TARGETS + ',.woocommerce-checkout-review-order-table tr,.cart_totals tr';
    var SHOW_DELAY = 320;
    var PAD = 8;

    var observer = null;
    var active = null;
    var covered = new Set();
    var showTimer = 0;
    var fieldFocused = false;

    var visibleGuard = function () {
      for (var i = 0; i < guards.length; i++) {
        if (guards[i].offsetWidth > 0 && guards[i].offsetHeight > 0) return guards[i];
      }
      return null;
    };
    var setHidden = function (el, hidden) {
      if (!el) return;
      if (hidden && el.contains(document.activeElement)) return;
      el.classList.toggle('is-cta-hidden', hidden);
      if (hidden) el.setAttribute('inert', '');
      else el.removeAttribute('inert');
    };
    var evaluate = function () {
      window.clearTimeout(showTimer);
      if (!active) return;
      var mustHide = covered.size > 0 || (fieldFocused && active.hasAttribute('data-cta-bar'));
      if (mustHide) {
        setHidden(active, true);
      } else if (active.classList.contains('is-cta-hidden')) {
        showTimer = window.setTimeout(function () {
          setHidden(active, false);
        }, SHOW_DELAY);
      }
    };
    var observeTargets = function () {
      if (!observer) return;
      observer.disconnect();
      covered.clear();
      var selector = active && !active.hasAttribute('data-cta-bar') ? DESKTOP_TARGETS : TARGETS;
      main.querySelectorAll(selector).forEach(function (el) {
        observer.observe(el);
      });
    };
    var build = function () {
      if (observer) observer.disconnect();
      observer = null;
      covered.clear();
      guards.forEach(function (el) {
        if (el !== visibleGuard()) setHidden(el, false);
      });
      active = visibleGuard();
      if (!active) return;
      var rect = active.getBoundingClientRect();
      var vw = root.clientWidth;
      var vh = root.clientHeight;
      var margin = [
        -Math.max(0, Math.round(rect.top - PAD)),
        -Math.max(0, Math.round(vw - rect.right - PAD)),
        -Math.max(0, Math.round(vh - rect.bottom - PAD)),
        -Math.max(0, Math.round(rect.left - PAD)),
      ]
        .map(function (n) { return n + 'px'; })
        .join(' ');
      observer = new IntersectionObserver(
        function (entries) {
          entries.forEach(function (entry) {
            var el = entry.target;
            var shown = entry.isIntersecting && el.getClientRects().length > 0;
            if (shown) covered.add(el);
            else covered.delete(el);
          });
          evaluate();
        },
        { rootMargin: margin, threshold: 0 }
      );
      observeTargets();
    };

    var debounce = function (fn, wait) {
      var t = 0;
      return function () {
        window.clearTimeout(t);
        t = window.setTimeout(fn, wait);
      };
    };

    build();
    window.addEventListener('resize', debounce(build, 150));
    // WooCommerce replaces parts of the page (cart totals, order review, variation forms): observe the new controls.
    new MutationObserver(debounce(observeTargets, 150)).observe(main, { childList: true, subtree: true });

    var isField = function (el) {
      return el instanceof Element && el.matches('input:not([type="hidden"]):not([type="radio"]):not([type="checkbox"]):not([type="submit"]):not([type="button"]), select, textarea, [contenteditable="true"]');
    };
    document.addEventListener('focusin', function (e) {
      fieldFocused = isField(e.target);
      evaluate();
    });
    document.addEventListener('focusout', function () {
      window.setTimeout(function () {
        fieldFocused = isField(document.activeElement);
        evaluate();
      }, 0);
    });
  }

  /* 8. WooCommerce scrolls to new notices with a fixed 100px offset; scroll so the sticky header never covers them. */
  function initNoticeScroll() {
    var $ = window.jQuery;
    if (!$ || typeof $.scroll_to_notices !== 'function') return;
    $.scroll_to_notices = function (scrollElement) {
      var el = scrollElement && scrollElement.length ? scrollElement.get(0) : null;
      if (!el || typeof el.scrollIntoView !== 'function') return;
      el.scrollIntoView({ behavior: reduceMotion.matches ? 'auto' : 'smooth', block: 'start' });
    };
  }

  run('language switcher', initLanguageSwitcher);
  run('drawer', initDrawer);
  run('header', initHeader);
  run('motion', initMotion);
  run('language redirect', initLanguageRedirect);
  run('cart link', initCartLink);
  run('quick contact guard', initCtaGuard);
  // WooCommerce's scripts may be deferred too: replace its notice scrolling once every script has run.
  if (document.readyState === 'complete') run('notice scroll', initNoticeScroll);
  else window.addEventListener('load', function () { run('notice scroll', initNoticeScroll); });
})();
