<?php
/**
 * Chrome helpers: links to the site, navigation items and classes, language switcher data, buttons, cart link,
 * store policy links and contact data. Markup and classes follow the built site (chrome spec, sections 6 and 7).
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Contact data shared by every language (src/config/site.ts of the site).
 *
 * @return array<string, string>
 */
function sara_contact(): array {
	return array(
		'phone'    => '04-884-8080',
		'tel'      => 'tel:+97248848080',
		'email'    => 'info@saramedical.co.il',
		'facebook' => 'https://www.facebook.com/SarahMCenter/',
		'whatsapp' => 'https://wa.me/97248848080',
		'waze'     => 'https://www.waze.com/ul?ll=32.532028,35.1514998&navigate=yes',
	);
}

/**
 * WhatsApp link with the prefilled message of the language (rawurlencode gives the bytes of encodeURIComponent).
 *
 * @param string|null $lang Language slug; the current language when null.
 */
function sara_whatsapp_url( ?string $lang = null ): string {
	return sara_contact()['whatsapp'] . '?text=' . rawurlencode( sara_t( 'whatsappPrefill', $lang ) );
}

/**
 * URL of a site page: SARA_SITE_URL/{lang}/{path}. Paths use the site's canonical trailing slash ('about/').
 *
 * @param string      $path Path below the language root, '' for the language home.
 * @param string|null $lang Language slug; the current language when null.
 */
function sara_site_url( string $path = '', ?string $lang = null ): string {
	$lang = $lang ?? sara_lang();
	return untrailingslashit( (string) SARA_SITE_URL ) . '/' . $lang . '/' . ltrim( $path, '/' );
}

/**
 * Store home of a language ({SHOP_URL}/{lang}/ through Polylang), or the WordPress home without Polylang.
 *
 * @param string|null $lang Language slug; the current language when null.
 */
function sara_store_home_url( ?string $lang = null ): string {
	$lang = $lang ?? sara_lang();
	if ( function_exists( 'pll_home_url' ) ) {
		$url = pll_home_url( $lang );
		if ( is_string( $url ) && '' !== $url ) {
			return $url;
		}
	}
	return home_url( '/' );
}

/**
 * Classes of the site's Button component (src/components/ui/Button.astro): base, variant, size, extra.
 *
 * @param string $variant primary, secondary, outline, ghost, emergency or teal.
 * @param string $size    sm, md or lg.
 * @param string $extra   Extra classes, appended last.
 */
function sara_button_classes( string $variant = 'primary', string $size = 'md', string $extra = '' ): string {
	$base     = 'inline-flex items-center justify-center gap-2 font-semibold rounded-xl whitespace-nowrap transition-[color,background-color,border-color,box-shadow,transform] duration-200 ease-out-quint active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:opacity-50 disabled:cursor-not-allowed disabled:active:scale-100';
	$variants = array(
		'primary'   => 'bg-navy text-white hover:bg-navy-600 shadow-card hover:shadow-cardHover',
		'secondary' => 'bg-white text-navy border-2 border-navy hover:bg-navy hover:text-white',
		'outline'   => 'bg-transparent text-navy border-2 border-navy/20 hover:border-navy hover:bg-navy/5',
		'ghost'     => 'bg-transparent text-navy hover:bg-navy/5',
		'emergency' => 'bg-accent-emergency text-white hover:bg-teal-800 shadow-emergency',
		'teal'      => 'bg-teal text-navy hover:bg-teal-700 hover:text-white shadow-card hover:shadow-cardHover',
	);
	$sizes    = array(
		'sm' => 'px-3 py-2 text-sm',
		'md' => 'px-5 py-3 text-base',
		'lg' => 'px-7 py-4 text-lg',
	);
	return trim( $base . ' ' . ( $variants[ $variant ] ?? $variants['primary'] ) . ' ' . ( $sizes[ $size ] ?? $sizes['md'] ) . ' ' . $extra );
}

/**
 * Navigation items in the site's order. The Shop item sits after Health Funds and before Contact, as on the site.
 *
 * @param string $lang Language slug.
 * @return array<int, array{key: string, url: string, shop: bool}>
 */
function sara_nav_items( string $lang ): array {
	$items = array(
		array( 'nav.home', sara_site_url( '', $lang ) ),
		array( 'nav.about', sara_site_url( 'about/', $lang ) ),
		array( 'nav.services', sara_site_url( 'services/', $lang ) ),
		array( 'nav.doctors', sara_site_url( 'doctors/', $lang ) ),
		array( 'nav.news', sara_site_url( 'news/', $lang ) ),
		array( 'nav.insurance', sara_site_url( 'insurance/', $lang ) ),
		array( 'nav.shop', sara_store_home_url( $lang ) ),
		array( 'nav.contact', sara_site_url( 'contact/', $lang ) ),
	);
	return array_map(
		static fn( array $item ): array => array(
			'key'  => $item[0],
			'url'  => $item[1],
			'shop' => 'nav.shop' === $item[0],
		),
		$items
	);
}

/**
 * Classes of a navigation link (src/components/layout/Navigation.astro with the Shop item present). The drawer links
 * are the site's; the horizontal links are 2px narrower on each side than the site's, see below.
 *
 * @param string $orientation horizontal or vertical (drawer).
 * @param bool   $active      Current page.
 */
function sara_nav_link_classes( string $orientation, bool $active ): string {
	if ( 'vertical' === $orientation ) {
		return 'block font-semibold text-lg transition-colors px-2 py-3.5 border-b border-surface-tint last:border-0 '
			. ( $active ? 'text-navy bg-navy/5 font-bold' : 'text-ink hover:text-navy hover:bg-surface-tint' );
	}
	// The site's eight-link bar (px-2, current page px-3) plus the store's cart link does not fit one line in English
	// at 1280 to 1366px: the store bar gives up 2px more side padding per link (px-1.5, current page px-2.5).
	return 'relative font-medium transition-colors duration-200 py-2 rounded-lg '
		. ( $active
			? 'px-2.5 text-navy bg-navy/5 font-bold after:absolute after:inset-x-2.5 after:bottom-1 after:h-0.5 after:rounded-full after:bg-teal'
			: 'px-1.5 text-ink hover:text-navy hover:bg-surface-tint' );
}

/**
 * Value of aria-current for the Shop item: every store page belongs to it, the store home is the page itself.
 */
function sara_nav_shop_current(): string {
	return is_front_page() ? 'page' : 'true';
}

/**
 * Language switcher entries in the order ar, he, en. URLs come from Polylang (translation of the current page,
 * or the language home when there is none); without Polylang each language points to the store home.
 *
 * @return array<int, array{code: string, url: string, current: bool, translated: bool, htmlLang: string, dir: string, name: string}>
 */
function sara_language_links(): array {
	$current = sara_lang();
	$raw     = function_exists( 'pll_the_languages' )
		? pll_the_languages(
			array(
				'raw'           => 1,
				'hide_if_empty' => 0,
			)
		)
		: array();
	$raw     = is_array( $raw ) ? $raw : array();

	$links = array();
	foreach ( sara_languages() as $code ) {
		$item       = isset( $raw[ $code ] ) && is_array( $raw[ $code ] ) ? $raw[ $code ] : array();
		$url        = isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '';
		$translated = '' !== $url && empty( $item['no_translation'] );
		$links[]    = array(
			'code'       => $code,
			'url'        => '' !== $url ? $url : sara_store_home_url( $code ),
			'current'    => $code === $current,
			'translated' => $translated,
		) + sara_lang_meta( $code );
	}
	return $links;
}

/**
 * Number of items in the cart (sum of quantities), 0 when the cart is not loaded.
 */
function sara_cart_count(): int {
	if ( ! function_exists( 'WC' ) ) {
		return 0;
	}
	$cart = WC()->cart;
	return $cart ? (int) $cart->get_cart_contents_count() : 0;
}

/**
 * Count badge of the header cart link. It is also the cart fragment (inc/woocommerce.php) and carries no words, so
 * a fragment rendered for another language never changes the page's labels; assets/js/theme.js updates the link's
 * accessible name from the new count.
 *
 * @param int|null $count Items in the cart; the current cart when null.
 * @return string Safe HTML.
 */
function sara_cart_count_badge( ?int $count = null ): string {
	$count = $count ?? sara_cart_count();
	return sprintf(
		'<span class="sara-cart-count absolute -top-0.5 -end-0.5 min-w-[1.25rem] h-5 px-1 rounded-full bg-accent-emergency text-white text-xs font-bold leading-5 text-center" data-count="%1$d" aria-hidden="true"%2$s>%3$s</span>',
		$count,
		$count > 0 ? '' : ' hidden',
		esc_html( $count > 99 ? '99+' : (string) $count )
	);
}

/**
 * Accessible names of the cart link for every plural category, with %d for the number (read by theme.js).
 *
 * @return array<string, string>
 */
function sara_cart_label_templates(): array {
	$samples   = array(
		'zero'  => 0,
		'one'   => 1,
		'two'   => 2,
		'few'   => 3,
		'many'  => 11,
		'other' => 100,
	);
	$templates = array();
	foreach ( $samples as $category => $number ) {
		$templates[ $category ] = str_replace( (string) $number, '%d', sara_cart_label( $number ) );
	}
	return $templates;
}

/**
 * Header cart link (built like the menu toggle, 44x44) with its item count.
 *
 * @return string Safe HTML.
 */
function sara_cart_link(): string {
	if ( ! function_exists( 'wc_get_cart_url' ) ) {
		return '';
	}
	$count   = sara_cart_count();
	$current = function_exists( 'is_cart' ) && is_cart();
	return sprintf(
		'<a href="%1$s" class="sara-cart-link relative inline-flex items-center justify-center w-11 lg:w-10 h-11 rounded-lg text-navy hover:bg-surface-tint" aria-label="%2$s"%3$s data-cart-link data-cart-lang="%4$s" data-cart-labels="%5$s">%6$s%7$s</a>',
		esc_url( wc_get_cart_url() ),
		esc_attr( sara_cart_label( $count ) ),
		$current ? ' aria-current="page"' : '',
		esc_attr( sara_lang() ),
		esc_attr( (string) wp_json_encode( sara_cart_label_templates() ) ),
		sara_icon( 'ph:handbag-simple-bold', 24 ),
		sara_cart_count_badge( $count )
	);
}

/**
 * The store's own policy pages (terms, shipping, returns) in the current language. Pages that are missing,
 * unpublished or untranslated are left out.
 *
 * @return array<int, array{url: string, title: string}>
 */
function sara_store_policy_links(): array {
	$links = array();
	foreach ( array( 'sara_page_terms', 'sara_page_shipping', 'sara_page_returns' ) as $option ) {
		$id = absint( get_option( $option ) );
		if ( $id && function_exists( 'pll_get_post' ) ) {
			$id = absint( pll_get_post( $id, sara_lang() ) );
		}
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			continue;
		}
		$links[] = array(
			'url'   => (string) get_permalink( $id ),
			'title' => wp_strip_all_tags( get_the_title( $id ) ),
		);
	}
	return $links;
}

/**
 * Extra attributes of <body>: cart, checkout and account pages opt out of the language preference redirect, so it
 * never interrupts a purchase (chrome spec 10.6). The base URLs of the site and of the store let theme.js tell a link
 * from the site apart, so an explicit link from the site wins over the remembered language (D1).
 */
function sara_body_attributes(): string {
	$no_redirect = function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() );
	$attributes  = $no_redirect ? ' data-no-lang-redirect' : '';
	$attributes .= ' data-site-url="' . esc_url( untrailingslashit( (string) SARA_SITE_URL ) ) . '"';
	$attributes .= ' data-store-url="' . esc_url( untrailingslashit( (string) get_option( 'home' ) ) ) . '"';
	return $attributes;
}

/**
 * Keeps hyphenated place names (Umm al-Fahm, אום אל-פחם, A-Kuds and the like) in an HTML fragment on one line (D12).
 * The Sara Shop Core plugin wraps them at render time with sara_shop_nowrap_places(); without the plugin the HTML
 * stays as it is.
 *
 * @param string $html HTML fragment.
 * @return string HTML.
 */
function sara_nowrap_places( string $html ): string {
	return function_exists( 'sara_shop_nowrap_places' ) ? (string) sara_shop_nowrap_places( $html ) : $html;
}

/**
 * A plain text escaped for HTML, with hyphenated place names kept on one line (D12).
 *
 * @param string $text Plain text.
 * @return string HTML.
 */
function sara_esc_html_places( string $text ): string {
	return sara_nowrap_places( esc_html( $text ) );
}

/**
 * Section heading in the markup of the site's Heading component (src/components/ui/Heading.astro).
 *
 * @param array $args {
 *     @type string $title         Heading text (plain text).
 *     @type int    $level         1 to 6. Default 2.
 *     @type string $size          sm, md, lg, xl or 2xl. Default xl.
 *     @type string $title_class   Classes that replace the size classes of the title (for example the product title).
 *     @type string $eyebrow       Small label above the title (plain text).
 *     @type string $subtitle      Text under the title (plain text).
 *     @type string $subtitle_html Text under the title as trusted, already sanitized HTML (wrapped in a div).
 *     @type string $align         start or center. Default start.
 *     @type string $reveal        Scroll reveal variant; false for none. Default 'up'.
 *     @type bool   $accent        Teal rule under the title. Default: on when there is no eyebrow.
 *     @type string $class         Extra classes.
 *     @type string $id            Id of the heading element (for aria-labelledby).
 * }
 * @return string Safe HTML.
 */
function sara_heading( array $args ): string {
	$args = wp_parse_args(
		$args,
		array(
			'title'         => '',
			'level'         => 2,
			'size'          => 'xl',
			'title_class'   => '',
			'eyebrow'       => '',
			'subtitle'      => '',
			'subtitle_html' => '',
			'align'         => 'start',
			'reveal'        => 'up',
			'accent'        => null,
			'class'         => '',
			'id'            => '',
		)
	);

	$sizes    = array(
		'sm'  => 'text-2xl',
		'md'  => 'text-3xl',
		'lg'  => 'text-4xl',
		'xl'  => 'text-4xl md:text-5xl',
		'2xl' => 'text-5xl md:text-6xl',
	);
	$level    = max( 1, min( 6, (int) $args['level'] ) );
	$centered = 'center' === $args['align'];
	$accent   = null === $args['accent'] ? '' === $args['eyebrow'] : (bool) $args['accent'];
	$classes  = trim( 'ui-heading space-y-3 max-w-3xl' . ( $centered ? ' ui-heading--center text-center mx-auto' : '' ) . ' ' . $args['class'] );

	$html = '<div class="' . esc_attr( $classes ) . '"' . ( false === $args['reveal'] ? '' : ' data-reveal="' . esc_attr( (string) $args['reveal'] ) . '"' ) . '>';
	if ( '' !== $args['eyebrow'] ) {
		$html .= '<p class="eyebrow">' . esc_html( $args['eyebrow'] ) . '</p>';
	}
	$html .= sprintf(
		'<h%1$d%2$s class="ui-heading__title %3$s font-bold text-navy text-balance">%4$s</h%1$d>',
		$level,
		'' !== $args['id'] ? ' id="' . esc_attr( $args['id'] ) . '"' : '',
		esc_attr( '' !== $args['title_class'] ? $args['title_class'] : ( $sizes[ $args['size'] ] ?? $sizes['xl'] ) ),
		esc_html( $args['title'] )
	);
	if ( $accent ) {
		$html .= '<span class="ui-heading__accent block h-[3px] w-12 rounded-full bg-teal' . ( $centered ? ' mx-auto' : '' ) . '" aria-hidden="true"></span>';
	}
	if ( '' !== $args['subtitle'] ) {
		$html .= '<p class="ui-heading__subtitle text-lg md:text-xl text-ink-muted text-pretty">' . esc_html( $args['subtitle'] ) . '</p>';
	} elseif ( '' !== $args['subtitle_html'] ) {
		$html .= '<div class="ui-heading__subtitle text-lg md:text-xl text-ink-muted text-pretty">' . $args['subtitle_html'] . '</div>';
	}
	return $html . '</div>';
}

/**
 * Logo image (the site's logo, served from the 160 px and 320 px copies).
 *
 * @param string $class   Classes of the img element.
 * @param string $sizes   sizes attribute.
 * @param string $loading eager or lazy.
 * @return string Safe HTML.
 */
function sara_logo_img( string $class, string $sizes, string $loading = 'lazy' ): string {
	$small = get_theme_file_uri( 'assets/images/sara-logo-160.jpg' );
	$large = get_theme_file_uri( 'assets/images/sara-logo-320.jpg' );
	return sprintf(
		'<img src="%1$s" srcset="%1$s 160w, %2$s 320w" sizes="%3$s" alt="%4$s" width="80" height="80" class="%5$s" loading="%6$s" decoding="async">',
		esc_url( $small ),
		esc_url( $large ),
		esc_attr( $sizes ),
		esc_attr( sara_t( 'siteName' ) ),
		esc_attr( $class ),
		'eager' === $loading ? 'eager' : 'lazy'
	);
}
