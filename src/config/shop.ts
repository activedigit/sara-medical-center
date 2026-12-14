import type { LanguageCode } from '@i18n/languages';

/**
 * Online store (WooCommerce) link-up, switched on at build time.
 *
 * PUBLIC_SHOP_URL is the store's base URL, the same as its WordPress home URL: an absolute https URL without user
 * name, query or fragment, e.g. PUBLIC_SHOP_URL=https://saramedical.co.il/shop (a trailing slash is dropped).
 * Unset or invalid, the link-up stays off: the Shop menu item, the footer link and the home page products section
 * render nothing, and the site builds exactly as before.
 *
 * Development addresses (plain http, localhost, *.local, raw IP addresses, host names without a dot) are accepted
 * only when both the bundle and the Vite mode are development, which is what `astro dev` runs. It reads the local
 * store's address from .env.development.local (ignored by git), a file that a plain `astro build` does not read.
 * A build refuses such an address with a warning wherever it comes from (an .env file, the shell), also with
 * --mode development, --devOutput or NODE_ENV=development on their own, so it cannot ship by mistake. Only a
 * deliberate development build that combines --mode development with --devOutput or NODE_ENV=development keeps it,
 * since components cannot tell such a build from the dev server. An https page could not call an http store anyway.
 */

/** Vite's dev flag together with the development mode: what `astro dev` runs with, and no plain build does. */
const DEV_SERVER = import.meta.env.DEV === true && import.meta.env.MODE === 'development';

function rejectShopUrl(value: string, reason: string): string {
  console.warn(`[shop] PUBLIC_SHOP_URL "${value}" ${reason}; the shop link-up stays off.`);
  return '';
}

/** Hosts that only exist on a developer's machine or local network. */
function isLocalHost(hostname: string): boolean {
  const host = hostname.toLowerCase().replace(/\.$/, '');
  return (
    !host.includes('.') || // localhost, intranet names, IPv6 addresses such as [::1]
    host.endsWith('.localhost') ||
    host.endsWith('.local') || // LocalWP sites, mDNS
    host.endsWith('.internal') ||
    host.endsWith('.home.arpa') ||
    /^\d+(\.\d+){3}$/.test(host) // IPv4 address, e.g. 127.0.0.1
  );
}

function normalizeShopUrl(value: unknown): string {
  if (typeof value !== 'string') return '';
  const trimmed = value.trim();
  if (!trimmed) return '';
  let url: URL;
  try {
    url = new URL(trimmed);
  } catch {
    return rejectShopUrl(trimmed, 'is not an absolute http or https URL');
  }
  if ((url.protocol !== 'https:' && url.protocol !== 'http:') || url.username || url.password || url.search || url.hash) {
    return rejectShopUrl(trimmed, 'must be an absolute http or https URL without user name, query or fragment');
  }
  if (!DEV_SERVER && (url.protocol !== 'https:' || isLocalHost(url.hostname))) {
    return rejectShopUrl(trimmed, 'is a development address, and builds need https on a public host');
  }
  // Origin plus path without trailing slashes: https://example.test/shop/ becomes https://example.test/shop
  return `${url.origin}${url.pathname.replace(/\/+$/, '')}`;
}

/** Store base URL without a trailing slash, or '' while the link-up is off. */
export const SHOP_URL: string = normalizeShopUrl(import.meta.env.PUBLIC_SHOP_URL);

/** True only when PUBLIC_SHOP_URL passed the checks above. */
export const shopEnabled: boolean = SHOP_URL !== '';

/** Store home page in the given language, e.g. https://example.test/shop/he/ ('' while off). */
export function shopHomeUrl(lang: LanguageCode): string {
  return shopEnabled ? `${SHOP_URL}/${lang}/` : '';
}

/** Featured products endpoint of the store plugin, limit clamped to 1-12 ('' while off). */
export function featuredEndpoint(lang: LanguageCode, limit = 8): string {
  if (!shopEnabled) return '';
  const n = Number.isFinite(limit) ? Math.min(12, Math.max(1, Math.round(limit))) : 8;
  return `${SHOP_URL}/wp-json/sara/v1/featured?lang=${lang}&limit=${n}`;
}
