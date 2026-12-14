<?php
/**
 * WooCommerce integration: content wrappers and page bands, breadcrumb, category chips, product cards, the product
 * page additions (VAT note, pickup badge, consult note), the cart count fragment, the order review quantity, the
 * store home queries and a few text fixes.
 *
 * WooCommerce adds its template hooks when the plugin loads (wc-template-hooks.php, front-end and AJAX requests),
 * before this file runs, so they can be removed right here.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------------------------------------------
 * Wrappers. header.php prints the page's only <main id="main">; WooCommerce's wrapper would add a second one.
 * ---------------------------------------------------------------------------------------------------------- */

remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
remove_action( 'woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header', 10 );

// The store notice is printed by header.php after the site header, in the normal flow (not on top of the chrome).
remove_action( 'wp_body_open', 'woocommerce_demo_store' );

add_action( 'woocommerce_before_main_content', 'sara_wc_before_main', 10 );
add_action( 'woocommerce_after_main_content', 'sara_wc_after_main', 10 );

/**
 * Opens a WooCommerce page: the navy band (breadcrumb, title, intro) and the content section.
 */
function sara_wc_before_main(): void {
	if ( is_product() ) {
		$product_id = get_queried_object_id();
		$category   = sara_product_primary_category( $product_id );
		get_template_part(
			'template-parts/page-band',
			null,
			array(
				'title'       => wp_strip_all_tags( get_the_title( $product_id ) ),
				'title_class' => 'text-3xl md:text-4xl product_title entry-title',
				'eyebrow'     => $category ? $category->name : sara_t( 'storeEyebrow' ),
				'breadcrumb'  => true,
				'padding'     => 'py-8 md:py-12',
			)
		);
		echo '<section class="section sara-product-section"><div class="container max-w-[1280px]">';
		return;
	}

	get_template_part(
		'template-parts/page-band',
		null,
		array(
			'title'         => wp_strip_all_tags( (string) woocommerce_page_title( false ) ),
			'eyebrow'       => sara_t( 'storeEyebrow' ),
			'subtitle_html' => sara_archive_intro(),
			'breadcrumb'    => true,
		)
	);
	echo '<section class="section sara-archive-section"><div class="container max-w-[1280px]">';
	if ( is_search() ) {
		// Product search results: the search field again (as on search.php), to refine the search or, when nothing
		// matched, to try another word instead of reaching a dead end.
		echo '<div class="max-w-xl mb-8">';
		get_search_form();
		echo '</div>';
	}
	sara_category_chips();
}

/**
 * Closes the content section opened by sara_wc_before_main().
 */
function sara_wc_after_main(): void {
	echo '</div></section>';
}

/**
 * Intro of a product archive: the term description, or the shop page content, or the store's own line.
 *
 * @return string Sanitized HTML.
 */
function sara_archive_intro(): string {
	if ( is_search() ) {
		return '';
	}
	if ( is_product_taxonomy() ) {
		$term = get_queried_object();
		$text = $term instanceof WP_Term ? trim( (string) $term->description ) : '';
		return '' !== $text ? wc_format_content( wp_kses_post( $text ) ) : '';
	}
	$shop = get_post( wc_get_page_id( 'shop' ) );
	$text = $shop instanceof WP_Post ? trim( wp_strip_all_tags( strip_shortcodes( $shop->post_content ) ) ) : '';
	return sara_nowrap_places( '<p>' . esc_html( '' !== $text ? $text : sara_t( 'shopSubtitle' ) ) . '</p>' );
}

/* -------------------------------------------------------------------------------------------------------------
 * Breadcrumb (printed inside the page band).
 * ---------------------------------------------------------------------------------------------------------- */

/**
 * Breadcrumb defaults: localized label, store home as the first crumb, caret separator.
 *
 * @param array $defaults Defaults.
 * @return array
 */
function sara_breadcrumb_defaults( $defaults ): array {
	$defaults                = is_array( $defaults ) ? $defaults : array();
	$defaults['delimiter']   = '<span class="sara-crumb-sep" aria-hidden="true">' . sara_icon( 'ph:caret-right-bold', 12, 'icon-flip-rtl' ) . '</span>';
	$defaults['wrap_before'] = '<nav class="woocommerce-breadcrumb" aria-label="' . esc_attr( sara_t( 'breadcrumb' ) ) . '">';
	$defaults['wrap_after']  = '</nav>';
	$defaults['home']        = sara_t( 'nav.shop' );
	return $defaults;
}
add_filter( 'woocommerce_breadcrumb_defaults', 'sara_breadcrumb_defaults' );

/**
 * The first crumb goes to the store home in the current language.
 *
 * @return string
 */
function sara_breadcrumb_home_url(): string {
	return sara_store_home_url();
}
add_filter( 'woocommerce_breadcrumb_home_url', 'sara_breadcrumb_home_url' );

/**
 * When the shop page carries the same name as the first crumb, call it "All products".
 *
 * @param array $crumbs Crumbs (label, URL).
 * @return array
 */
function sara_breadcrumb_crumbs( $crumbs ): array {
	$crumbs = is_array( $crumbs ) ? $crumbs : array();
	$home   = sara_t( 'nav.shop' );
	foreach ( $crumbs as $index => $crumb ) {
		if ( $index > 0 && isset( $crumb[0] ) && wp_strip_all_tags( (string) $crumb[0] ) === $home ) {
			$crumbs[ $index ][0] = sara_t( 'allProducts' );
		}
	}
	return $crumbs;
}
add_filter( 'woocommerce_get_breadcrumb', 'sara_breadcrumb_crumbs' );

/* -------------------------------------------------------------------------------------------------------------
 * Categories.
 * ---------------------------------------------------------------------------------------------------------- */

/**
 * Top-level product categories of the current language that have products, in the shop's order.
 *
 * @return WP_Term[]
 */
function sara_top_categories(): array {
	$default = (int) get_option( 'default_product_cat', 0 );
	$exclude = array( $default );
	if ( $default && function_exists( 'pll_get_term' ) ) {
		$exclude[] = (int) pll_get_term( $default );
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'product_cat',
			'parent'     => 0,
			'hide_empty' => true,
			'orderby'    => 'menu_order',
			'order'      => 'ASC',
			'exclude'    => array_values( array_filter( $exclude ) ),
		)
	);
	if ( ! is_array( $terms ) ) {
		return array();
	}
	return array_values(
		array_filter(
			$terms,
			static fn( $term ): bool => $term instanceof WP_Term && ! str_starts_with( $term->slug, 'uncategorized' )
		)
	);
}

/**
 * Main category of a product (the deepest one WooCommerce would show in the breadcrumb).
 *
 * @param int $product_id Product id.
 */
function sara_product_primary_category( int $product_id ): ?WP_Term {
	$terms = wc_get_product_terms(
		$product_id,
		'product_cat',
		array(
			'orderby' => 'parent',
			'order'   => 'DESC',
		)
	);
	return isset( $terms[0] ) && $terms[0] instanceof WP_Term ? $terms[0] : null;
}

/**
 * Category chips above the product grid (shop, category and search pages).
 */
function sara_category_chips(): void {
	$terms = sara_top_categories();
	if ( ! $terms ) {
		return;
	}

	$current = 0;
	if ( is_product_category() ) {
		$current   = get_queried_object_id();
		$ancestors = get_ancestors( $current, 'product_cat', 'taxonomy' );
		if ( $ancestors ) {
			$current = (int) end( $ancestors );
		}
	}
	$all_active = is_shop() && ! is_search();

	$chip   = 'inline-flex items-center gap-2 whitespace-nowrap rounded-full border px-4 py-2 text-sm font-semibold transition-colors';
	$idle   = 'border-surface-tint bg-white text-ink hover:border-navy/30 hover:text-navy';
	$active = 'border-navy bg-navy text-white';

	echo '<nav class="sara-chips mb-8" aria-label="' . esc_attr( sara_t( 'categoriesNav' ) ) . '">';
	echo '<ul class="flex gap-2 overflow-x-auto pb-2 -mx-4 px-4 sm:mx-0 sm:px-0 sm:flex-wrap sm:overflow-visible">';
	printf(
		'<li class="shrink-0"><a href="%1$s" class="%2$s"%3$s>%4$s</a></li>',
		esc_url( wc_get_page_permalink( 'shop' ) ),
		esc_attr( $chip . ' ' . ( $all_active ? $active : $idle ) ),
		$all_active ? ' aria-current="page"' : '',
		esc_html( sara_t( 'allProducts' ) )
	);
	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		if ( is_wp_error( $link ) ) {
			continue;
		}
		$is_current = $term->term_id === $current;
		printf(
			'<li class="shrink-0"><a href="%1$s" class="%2$s"%3$s>%4$s<span>%5$s</span></a></li>',
			esc_url( $link ),
			esc_attr( $chip . ' ' . ( $is_current ? $active : $idle ) ),
			$is_current ? ' aria-current="page"' : '',
			sara_icon( sara_category_icon_name( $term ), 18, $is_current ? 'text-teal-300' : 'text-teal-700' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( $term->name )
		);
	}
	echo '</ul></nav>';
}

/* -------------------------------------------------------------------------------------------------------------
 * Shop toolbar (result count and ordering in one row).
 * ---------------------------------------------------------------------------------------------------------- */

add_action(
	'woocommerce_before_shop_loop',
	static function (): void {
		echo '<div class="sara-toolbar">';
	},
	15
);
add_action(
	'woocommerce_before_shop_loop',
	static function (): void {
		echo '</div>';
	},
	40
);

/* -------------------------------------------------------------------------------------------------------------
 * Product cards (content-product.php). Same anatomy as the product cards on the site's home page.
 * ---------------------------------------------------------------------------------------------------------- */

remove_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_show_product_loop_sale_flash', 10 );
remove_action( 'woocommerce_before_shop_loop_item_title', 'woocommerce_template_loop_product_thumbnail', 10 );
remove_action( 'woocommerce_shop_loop_item_title', 'woocommerce_template_loop_product_title', 10 );

add_action( 'woocommerce_before_shop_loop_item_title', 'sara_loop_media', 10 );
add_action( 'woocommerce_before_shop_loop_item_title', 'sara_loop_body_open', 20 );
add_action( 'woocommerce_shop_loop_item_title', 'sara_loop_title', 10 );
add_action( 'woocommerce_after_shop_loop_item_title', 'sara_loop_body_close', 99 );
add_action( 'woocommerce_after_shop_loop_item', 'sara_loop_actions_open', 7 );
add_action( 'woocommerce_after_shop_loop_item', 'sara_loop_actions_close', 50 );

/**
 * Card media: square image box with the sale and stock badges, or a package icon when there is no image.
 */
function sara_loop_media(): void {
	global $product;
	if ( ! $product instanceof WC_Product ) {
		return;
	}

	echo '<div class="sara-card__media">';

	$badges = '';
	if ( $product->is_on_sale() ) {
		$badges .= '<span class="rounded-full bg-teal px-2.5 py-0.5 text-xs font-bold text-navy">' . esc_html( sara_t( 'sale' ) ) . '</span>';
	}
	if ( ! $product->is_in_stock() ) {
		$badges .= '<span class="rounded-full bg-navy px-2.5 py-0.5 text-xs font-bold text-white">' . esc_html( sara_t( 'outOfStock' ) ) . '</span>';
	}
	if ( '' !== $badges ) {
		echo '<span class="pointer-events-none absolute inset-x-0 top-0 z-[1] flex flex-wrap gap-2 p-3">' . $badges . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	if ( $product->get_image_id() ) {
		echo $product->get_image( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'woocommerce_thumbnail',
			array(
				'class'    => 'attachment-woocommerce_thumbnail size-woocommerce_thumbnail sara-card__img',
				'sizes'    => '(min-width: 1280px) 288px, (min-width: 1024px) calc(25vw - 34px), (min-width: 768px) calc(33vw - 30px), calc(50vw - 24px)',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		);
	} else {
		echo '<span class="absolute inset-0 flex items-center justify-center text-navy/40">' . sara_icon( 'ph:package', 48 ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	echo '</div>';
}

/**
 * Card body start, with the product's category.
 */
function sara_loop_body_open(): void {
	global $product;
	$category = $product instanceof WC_Product ? sara_product_primary_category( $product->get_id() ) : null;
	echo '<div class="sara-card__body"><p class="sara-card__cat">' . esc_html( $category ? $category->name : '' ) . '</p>';
}

/**
 * Card title: h2 under the page title of product archives, h3 inside sections that have their own h2.
 */
function sara_loop_title(): void {
	$tag = ( is_shop() || is_product_taxonomy() || is_search() ) && ! wc_get_loop_prop( 'is_shortcode' ) ? 'h2' : 'h3';
	printf(
		'<%1$s class="%2$s">%3$s</%1$s>',
		$tag, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		esc_attr( (string) apply_filters( 'woocommerce_product_loop_title_classes', 'woocommerce-loop-product__title' ) ),
		esc_html( wp_strip_all_tags( get_the_title() ) )
	);
}

/**
 * Card body end.
 */
function sara_loop_body_close(): void {
	echo '</div>';
}

/**
 * Card actions start (the add to cart or select options button).
 */
function sara_loop_actions_open(): void {
	echo '<div class="sara-card__actions">';
}

/**
 * Card actions end.
 */
function sara_loop_actions_close(): void {
	echo '</div>';
}

/**
 * Sale badge on the product page, worded like the cards.
 *
 * @return string
 */
function sara_sale_flash(): string {
	return '<span class="onsale">' . esc_html( sara_t( 'sale' ) ) . '</span>';
}
add_filter( 'woocommerce_sale_flash', 'sara_sale_flash' );

/* -------------------------------------------------------------------------------------------------------------
 * Product page.
 * ---------------------------------------------------------------------------------------------------------- */

// The product name is the h1 of the page band.
remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_title', 5 );
add_action( 'woocommerce_single_product_summary', 'sara_single_vat_note', 11 );
add_action( 'woocommerce_single_product_summary', 'sara_single_pickup_badge', 31 );
add_action( 'woocommerce_single_product_summary', 'sara_single_consult_note', 32 );

/**
 * Note under the price: prices are final and include VAT.
 */
function sara_single_vat_note(): void {
	global $product;
	if ( $product instanceof WC_Product && '' !== $product->get_price() ) {
		echo '<p class="sara-vat-note">' . esc_html( sara_store_string( 'vatNote' ) ) . '</p>';
	}
}

/**
 * Free pickup at the center.
 */
function sara_single_pickup_badge(): void {
	echo '<p class="sara-pickup">' . sara_icon( 'ph:storefront-bold', 20, 'shrink-0' ) . '<span>' . sara_esc_html_places( sara_store_string( 'pickupBadge' ) ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Advice to consult a doctor or physiotherapist.
 */
function sara_single_consult_note(): void {
	echo '<div class="sara-consult" role="note">' . sara_icon( 'ph:stethoscope-bold', 22, 'sara-consult__icon' ) . '<p>' . esc_html( sara_store_string( 'consultNote' ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * Related products: four, in the four-column grid.
 *
 * @param array $args Arguments.
 * @return array
 */
function sara_related_products_args( $args ): array {
	$args                   = is_array( $args ) ? $args : array();
	$args['posts_per_page'] = 4;
	$args['columns']        = 4;
	return $args;
}
add_filter( 'woocommerce_output_related_products_args', 'sara_related_products_args' );

/* -------------------------------------------------------------------------------------------------------------
 * Cart: header count fragment and the empty cart message.
 * ---------------------------------------------------------------------------------------------------------- */

/**
 * Cart fragments: the header count badge (no words, see sara_cart_count_badge()).
 *
 * @param array $fragments Fragments keyed by selector.
 * @return array
 */
function sara_cart_fragments( $fragments ): array {
	$fragments                     = is_array( $fragments ) ? $fragments : array();
	$fragments['span.sara-cart-count'] = sara_cart_count_badge();
	return $fragments;
}
add_filter( 'woocommerce_add_to_cart_fragments', 'sara_cart_fragments' );

/**
 * Fragments are kept in sessionStorage per language, so switching language never replays another language's
 * fragments first.
 *
 * @param string $name Storage key.
 * @return string
 */
function sara_cart_fragment_name( $name ): string {
	return (string) $name . '_' . sara_lang();
}
add_filter( 'woocommerce_cart_fragment_name', 'sara_cart_fragment_name' );

/**
 * Empty cart message in the store's own words.
 *
 * @return string
 */
function sara_empty_cart_message(): string {
	return '<span class="sara-empty__title">' . esc_html( sara_t( 'emptyCartTitle' ) ) . '</span> <span class="sara-empty__text">' . esc_html( sara_t( 'emptyCartText' ) ) . '</span>';
}
add_filter( 'wc_empty_cart_message', 'sara_empty_cart_message' );

/**
 * The empty cart's button speaks in the same voice as the message above it (WooCommerce's Hebrew "Return to shop"
 * addresses a single man, while the store addresses everyone).
 *
 * @return string
 */
function sara_return_to_shop_text(): string {
	return sara_t( 'backToStore' );
}
add_filter( 'woocommerce_return_to_shop_text', 'sara_return_to_shop_text' );

/* -------------------------------------------------------------------------------------------------------------
 * Checkout: the quantity in the order review stays on the line of the product name's last word.
 *
 * review-order.php prints the name, then whitespace, then the quantity ("× 1"), so a browser may wrap the quantity
 * onto a line of its own. While the review rows print, the name's last word (with a variation suffix such as " - S")
 * and the quantity go into one unbreakable span, and the quantity filter then prints nothing for that row. A name
 * that carries markup keeps WooCommerce's own output.
 * ---------------------------------------------------------------------------------------------------------- */

add_action(
	'woocommerce_review_order_before_cart_contents',
	static function (): void {
		add_filter( 'woocommerce_cart_item_name', 'sara_review_item_name', 20, 3 );
		add_filter( 'woocommerce_checkout_cart_item_quantity', 'sara_review_item_quantity', 20, 3 );
	}
);
add_action(
	'woocommerce_review_order_after_cart_contents',
	static function (): void {
		remove_filter( 'woocommerce_cart_item_name', 'sara_review_item_name', 20 );
		remove_filter( 'woocommerce_checkout_cart_item_quantity', 'sara_review_item_quantity', 20 );
	}
);

/**
 * Cart item keys of the review rows whose quantity already sits in the name.
 *
 * @param string|null $add   Key to record, or null to look one up.
 * @param string      $check Key to look up.
 */
function sara_review_joined_rows( ?string $add = null, string $check = '' ): bool {
	static $keys = array();
	if ( null !== $add ) {
		$keys[ $add ] = true;
		return true;
	}
	return isset( $keys[ $check ] );
}

/**
 * Order review row name: the last word and the quantity in one unbreakable span.
 *
 * @param string $name          Product name (plain text in the review).
 * @param array  $cart_item     Cart item.
 * @param string $cart_item_key Cart item key.
 * @return string
 */
function sara_review_item_name( $name, $cart_item = array(), $cart_item_key = '' ) {
	if ( ! is_string( $name ) || false !== strpos( $name, '<' ) || ! is_array( $cart_item ) || ! isset( $cart_item['quantity'] ) ) {
		return $name;
	}
	if ( ! preg_match( '/^(.*?)(\S+(?:\s+-\s+\S+)?)$/su', trim( $name ), $match ) ) {
		return $name;
	}
	sara_review_joined_rows( (string) $cart_item_key );
	$quantity = '<strong class="product-quantity">&times;&nbsp;' . esc_html( (string) $cart_item['quantity'] ) . '</strong>';
	return $match[1] . '<span class="whitespace-nowrap">' . $match[2] . '&nbsp;' . $quantity . '</span>';
}

/**
 * Order review row quantity: nothing when sara_review_item_name() already printed it.
 *
 * @param string $html          Quantity HTML.
 * @param array  $cart_item     Cart item (unused).
 * @param string $cart_item_key Cart item key.
 * @return string
 */
function sara_review_item_quantity( $html, $cart_item = array(), $cart_item_key = '' ) {
	unset( $cart_item );
	return sara_review_joined_rows( null, (string) $cart_item_key ) ? '' : $html;
}

/* -------------------------------------------------------------------------------------------------------------
 * Store home queries.
 * ---------------------------------------------------------------------------------------------------------- */

/**
 * Products for the store home: featured products of the current language, filled up with the newest in-stock ones.
 *
 * @param int $limit Number of products.
 * @return array{products: WC_Product[], featured: bool}
 */
function sara_home_products( int $limit = 8 ): array {
	$base = array(
		'status'     => 'publish',
		'visibility' => 'catalog',
		'limit'      => $limit,
		'orderby'    => 'date',
		'order'      => 'DESC',
	);
	if ( function_exists( 'pll_current_language' ) ) {
		$base['lang'] = sara_lang();
	}

	$featured = wc_get_products( $base + array( 'featured' => true ) );
	$featured = is_array( $featured ) ? $featured : array();
	$products = $featured;

	if ( count( $products ) < $limit ) {
		$exclude = array_map( static fn( WC_Product $product ): int => $product->get_id(), $products );
		$latest  = wc_get_products(
			array_merge(
				$base,
				array(
					'limit'        => $limit - count( $products ),
					'stock_status' => 'instock',
					'exclude'      => $exclude,
				)
			)
		);
		$products = array_merge( $products, is_array( $latest ) ? $latest : array() );
	}

	return array(
		'products' => array_values( array_filter( $products, static fn( $product ): bool => $product instanceof WC_Product && $product->is_visible() ) ),
		'featured' => count( $featured ) > 0,
	);
}

/**
 * Renders products with the standard loop templates (same cards as the shop).
 *
 * @param WC_Product[] $products Products.
 * @param string       $name     Loop name.
 * @return string HTML from WooCommerce templates.
 */
function sara_render_products( array $products, string $name ): string {
	if ( ! $products ) {
		return '';
	}

	global $post;
	$original = $post;

	wc_setup_loop(
		array(
			'name'         => $name,
			'columns'      => 4,
			'is_shortcode' => true,
			'is_paginated' => false,
			'total'        => count( $products ),
			'total_pages'  => 1,
			'per_page'     => count( $products ),
			'current_page' => 1,
		)
	);

	ob_start();
	woocommerce_product_loop_start();
	foreach ( $products as $product ) {
		$post = get_post( $product->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		wc_get_template_part( 'content', 'product' );
	}
	woocommerce_product_loop_end();
	$html = (string) ob_get_clean();

	$post = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	wp_reset_postdata();
	wc_reset_loop();

	return $html;
}

/*
 * WooCommerce wording, in one place: one callback for each gettext filter of the woocommerce text domain. WooCommerce
 * translates a few thousand strings on every page, so the usual path is a handful of string tests and no locale lookup:
 * 1. Exact fixes, keyed by the source text and then by the current translation. A corrected language pack wins, and
 *    the result stays right when WordPress switches the locale for an email.
 * 2. Word fixes, only in Hebrew or Arabic translations that contain one of the words: one word for the cart (D4),
 *    "יש ל..." instead of "עליך ל..." and gershayim instead of ASCII quotes in Hebrew, two Arabic spellings.
 * 3. The bidi embedding and override characters (U+202A to U+202E) and right-to-left marks (U+200F) that the packs
 *    carry are dropped. The isolates around numbers (U+2066 to U+2069) stay.
 * Only "Product Details", which both packs leave in English, needs the locale, and only inside its own branch.
 */

/**
 * Exact fixes: source text => current translation => text shown.
 *
 * @return array<string, array<string, string>>
 */
function sara_wc_exact_fixes(): array {
	return array(
		// Hebrew calls to action: plural imperative or an action noun, never singular or infinitive (D3).
		'Select options'                    => array( 'בחר אפשרויות' => 'בחרו אפשרויות' ),
		'Clear'                             => array( 'נקה' => 'ניקוי' ),
		'Clear options'                     => array( 'לנקות את אפשרויות' => 'ניקוי האפשרויות' ),
		'Please select some product options before adding this product to your cart.' => array(
			'בחר את אפשרות המוצר המתאימה לפני ההוספה לסל הקניות' => 'בחרו את אפשרויות המוצר לפני ההוספה לסל הקניות.',
		),
		'Update'                            => array( 'עדכן' => 'עדכון' ),
		'Update cart'                       => array( 'לעדכן סל קניות' => 'עדכון סל הקניות' ),
		'Update totals'                     => array( 'עדכן סכום' => 'עדכון הסכום' ),
		'Remember me'                       => array( 'זכור אותי' => 'זכרו אותי' ),
		'Remove item'                       => array( 'להסיר פריט' => 'הסרת פריט' ),
		'Remove %s from cart'               => array( 'להסיר את %s מעגלת הקניות' => 'הסרת %s מסל הקניות' ),
		'Undo?'                             => array( 'לבטל?' => 'ביטול ההסרה' ),
		'Show password'                     => array( 'להציג סיסמה' => 'הצגת הסיסמה' ),
		'Hide password'                     => array( 'להסתיר סיסמה' => 'הסתרת הסיסמה' ),
		'Sort by popularity'                => array( 'למיין לפי פופולריות' => 'מיון לפי פופולריות' ),
		'Sort by latest'                    => array( 'למיין לפי המעודכן ביותר' => 'מיון לפי החדשים ביותר' ),
		'Sort by price: low to high'        => array( 'למיין מהזול ליקר' => 'מיון מהזול ליקר' ),
		'Sort by price: high to low'        => array( 'למיין מהיקר לזול' => 'מיון מהיקר לזול' ),
		'Sort by average rating'            => array( 'למיין לפי דירוג ממוצע' => 'מיון לפי דירוג ממוצע' ),
		'Lost your password? Please enter your username or email address. You will receive a link to create a new password via email.' => array(
			'שכחת את הסיסמה? יש להזין את שם המשתמש או כתובת האימייל. הוראות איפוס הסיסמה ישלחו באימייל.' => 'שכחתם את הסיסמה? הזינו את שם המשתמש או את כתובת הדוא״ל, ונשלח אליכם בדוא״ל קישור ליצירת סיסמה חדשה.',
		),
		// The buttons of the product image gallery.
		'View full-screen image gallery'    => array( 'להציג את גלריית התמונות על מסך מלא' => 'הצגת גלריית התמונות במסך מלא' ),
		'Zoom in/out'                       => array( 'הגדל/הקטן' => 'הגדלה/הקטנה' ),
		'Share'                             => array( 'שתף' => 'שיתוף' ),
		'Close (Esc)'                       => array( 'סגור (Esc)' => 'סגירה (Esc)' ),
		// The checkbox and the page call the terms התקנון.
		'Please read and accept the terms and conditions to proceed with your order.' => array(
			'כדי להמשיך בהזמנה, יש לקרוא את תנאי השימוש ולקבל אותם.' => 'כדי להמשיך בהזמנה, קראו את התקנון ואשרו אותו.',
		),
		// The note shown without JavaScript names the button as the button reads; Arabic also had the typo "التتأكد".
		'Since your browser does not support JavaScript, or it is disabled, please ensure you click the %1$sUpdate Totals%2$s button before placing your order. You may be charged more than the amount stated above if you fail to do so.' => array(
			'הדפדפן אינו תומך ב JavaScript, או שהוא מכובה, נא לוודא שאתה לוחץ על %1$sעדכן סכום%2$s לפני ביצוע ההזמנה. אתה עשוי להיות מחויב יותר מהסכום האמור לעיל, אם לא תצליח לעשות זאת.' => 'JavaScript מושבת בדפדפן או שהדפדפן אינו תומך בו. לכן, לפני ביצוע ההזמנה, לחצו על הכפתור %1$sעדכון הסכום%2$s. אחרת ייתכן שתחויבו בסכום גבוה מהסכום שמופיע למעלה.',
			'بما أن متصفحك لا يدعم جافاسكربت أو أنها معطلة، يرجى التتأكد من الضغط على زرّ %1$sتحديث المجموع%2$s قبل تأكيد طلبك. قد يتم تحميلك أكثر من المبلغ المذكور أعلاه إذا لم تفعل ذلك.' => 'بما أن متصفحك لا يدعم جافاسكربت أو أنها معطلة، يرجى التأكد من الضغط على زرّ %1$sتحديث الإجمالي%2$s قبل تأكيد طلبك. إذا لم تفعل ذلك، فقد تدفع مبلغًا أكبر من المبلغ المذكور أعلاه.',
		),
		// The label of the sort menu: "store system" (ar) and "an order in the store" (he) in the packs.
		'Shop order'                        => array(
			'نظام المتجر' => 'ترتيب المنتجات',
			'הזמנה בחנות' => 'מיון המוצרים',
			'Shop order'  => 'Sort products',
		),
		// The store notice closes with إغلاق like the site, and with the action noun סגירה in Hebrew (D3). Arabic:
		// "showing 3 of all results" becomes "all results (3)".
		'Dismiss'                           => array(
			'تجاهل' => 'إغلاق',
			'סגור'  => 'סגירה',
		),
		'Showing all %1$d result'           => array( "عرض \u{2066}%1\$d\u{2069} من كل النتائج" => "عرض جميع النتائج (\u{2066}%1\$d\u{2069})" ),
		'%s in stock'                       => array( '%s متوفر في المخزون' => 'متوفر في المخزون: %s' ),
		// The postcode field: the Hebrew pack adds "post office box", the Arabic one repeats the field name in Latin.
		'Postcode / ZIP'                    => array(
			'מיקוד / תא דואר'     => 'מיקוד',
			'الرمز البريدي / ZIP' => 'الرمز البريدي',
		),
		'Postcode / ZIP:'                   => array( 'الرمز البريدي / ZIP:' => 'الرمز البريدي:' ),
		// Arabic: the imperative is انقر, and the new order email to the store says لديك طلب جديد, with a space before the number.
		'Click here to reset your password' => array( 'إضغط هنا لإعادة تعيين كلمة المرور' => 'انقر هنا لإعادة تعيين كلمة المرور' ),
		"[{site_title}]: You've got a new order: #{order_number}" => array(
			'[{site_title}]: لديك طلبًا جديدًا: رقم{order_number}' => '[{site_title}]: لديك طلب جديد: رقم {order_number}',
		),
	);
}

/**
 * Word fixes for one script, applied with strtr(), which tries the longest key first at each position.
 *
 * @param string $script 'he' or 'ar'.
 * @return array<string, string>
 */
function sara_wc_word_fixes( string $script ): array {
	static $maps = null;
	if ( null === $maps ) {
		$maps = array(
			// סל is masculine, so the words that agree with the cart change with it. The prefixes ל, מ, ב and ש stay.
			'he' => array(
				'עגלת הקניות שלך השתנתה'          => 'סל הקניות שלך השתנה',
				'עגלת הקניות שלך ריקה'            => 'סל הקניות שלך ריק',
				'עגלת הקניות ריקה'                => 'סל הקניות ריק',
				'עגלת הקניות מלאה'                => 'סל הקניות מלא',
				'עגלת הקניות מכילה'               => 'סל הקניות מכיל',
				'עגלת הקניות לא זמינה'            => 'סל הקניות לא זמין',
				'עגלת הקניות הקטנה ריקה'          => 'סל הקניות הקטן ריק',
				'עגלת הקניות הקטנה כוללת'         => 'סל הקניות הקטן כולל',
				'עגלת הקניות הקטנה'               => 'סל הקניות הקטן',
				'עגלת קניות ריקה'                 => 'סל קניות ריק',
				'עגלת קניות קטנה ריקה'            => 'סל קניות קטן ריק',
				'עגלת קניות קטנה מלאה'            => 'סל קניות קטן מלא',
				'עגלת קניות קטנה'                 => 'סל קניות קטן',
				'עגלת הקניות'                     => 'סל הקניות',
				'עגלת קניות'                      => 'סל קניות',
				// Impersonal, like the other validation messages (D3).
				'עליך ל'                          => 'יש ל',
				// Gershayim, as the site writes them.
				'סה"כ'                            => 'סה״כ',
				'מק"ט'                            => 'מק״ט',
				'מע"מ'                            => 'מע״מ',
				'דוא"ל'                           => 'דוא״ל',
				'ס"מ'                             => 'ס״מ',
				'מ"מ'                             => 'מ״מ',
				'ק"ג'                             => 'ק״ג',
				'ארה"ב'                           => 'ארה״ב',
				'כתובת האימייל'                   => 'כתובת הדוא״ל',
				'כתובת אימייל'                    => 'כתובת דוא״ל',
			),
			// سلة is feminine like عربة, so agreement stays right. تمت goes with the feminine إضافة and إزالة; the keys
			// that start with يتم or تتم keep the present tense ("لم يتم إضافة", "ستتم إزالة") from becoming "يتمت".
			'ar' => array(
				'عربة التسوق الخاصة بك'           => 'سلة التسوق',
				'عربة التسوق لديك'                => 'سلة التسوق',
				'عربة التسوق'                     => 'سلة التسوق',
				'سلة مشترياتك'                    => 'سلة التسوق',
				'سلة المشتريات'                   => 'سلة التسوق',
				'سلة مشتريات'                     => 'سلة تسوق',
				'عربة تسوق'                       => 'سلة تسوق',
				'يتم إضافة'                       => 'تتم إضافة',
				'يتم إزالة'                       => 'تتم إزالة',
				'تتم إضافة'                       => 'تتم إضافة',
				'تتم إزالة'                       => 'تتم إزالة',
				'تم إضافة'                        => 'تمت إضافة',
				'تم إزالة'                        => 'تمت إزالة',
				'أنقر'                            => 'انقر',
			),
		);
	}
	return $maps[ $script ];
}

/**
 * Applies the fixes to one WooCommerce translation.
 *
 * @param mixed  $translation Current translation.
 * @param string $text        Source text (the singular form for plural strings).
 * @return mixed
 */
function sara_wc_text( $translation, string $text ) {
	if ( ! is_string( $translation ) || '' === $translation ) {
		return $translation;
	}
	static $exact = null;
	if ( null === $exact ) {
		$exact = sara_wc_exact_fixes();
	}
	if ( isset( $exact[ $text ][ $translation ] ) ) {
		return $exact[ $text ][ $translation ];
	}
	if ( 'Product Details' === $text && $text === $translation ) {
		$locale = determine_locale();
		$lang   = 0 === strpos( $locale, 'ar' ) ? 'ar' : ( 0 === strpos( $locale, 'he' ) ? 'he' : '' );
		return '' === $lang ? $translation : sara_t( 'productDetails', $lang );
	}
	if ( false !== strpos( $translation, "\xD7" ) ) {
		// Hebrew: every Hebrew letter starts with this byte in UTF-8.
		if ( false !== strpos( $translation, 'עגל' ) || false !== strpos( $translation, 'עליך ל' ) || false !== strpos( $translation, '"' ) || false !== strpos( $translation, 'אימייל' ) ) {
			$translation = strtr( $translation, sara_wc_word_fixes( 'he' ) );
		}
	} elseif ( false !== strpbrk( $translation, "\xD8\xD9" ) ) {
		// Arabic letters start with one of these bytes.
		if ( false !== strpos( $translation, 'عربة' ) || false !== strpos( $translation, 'مشتريات' ) || false !== strpos( $translation, 'تم إ' ) || false !== strpos( $translation, 'أنقر' ) ) {
			$translation = strtr( $translation, sara_wc_word_fixes( 'ar' ) );
		}
	}
	if ( false !== strpos( $translation, "\xE2\x80" ) ) {
		$translation = str_replace( array( "\u{202A}", "\u{202B}", "\u{202C}", "\u{202D}", "\u{202E}", "\u{200F}" ), '', $translation );
	}
	return $translation;
}

/**
 * gettext_woocommerce.
 *
 * @param string $translation Translated text.
 * @param string $text        Source text.
 * @param string $domain      Text domain (unused).
 * @return string
 */
function sara_wc_gettext( $translation, $text, $domain ) {
	unset( $domain );
	return sara_wc_text( $translation, (string) $text );
}
add_filter( 'gettext_woocommerce', 'sara_wc_gettext', 10, 3 );

/**
 * ngettext_woocommerce.
 *
 * @param string $translation Translated text.
 * @param string $single      Singular source text.
 * @param string $plural      Plural source text (unused).
 * @param int    $number      Number (unused).
 * @param string $domain      Text domain (unused).
 * @return string
 */
function sara_wc_ngettext( $translation, $single, $plural, $number, $domain ) {
	unset( $plural, $number, $domain );
	return sara_wc_text( $translation, (string) $single );
}
add_filter( 'ngettext_woocommerce', 'sara_wc_ngettext', 10, 5 );

/**
 * gettext_with_context_woocommerce. Checkout errors name the field alone ("First name is a required field"), not
 * "Billing First name": a normal order has one address form, and "Shipping %s" still marks the other address.
 *
 * @param string $translation Translated text.
 * @param string $text        Source text.
 * @param string $context     Context.
 * @param string $domain      Text domain (unused).
 * @return string
 */
function sara_wc_gettext_with_context( $translation, $text, $context, $domain ) {
	unset( $domain );
	if ( 'Billing %s' === $text && 'checkout-validation' === $context ) {
		return '%s';
	}
	return sara_wc_text( $translation, (string) $text );
}
add_filter( 'gettext_with_context_woocommerce', 'sara_wc_gettext_with_context', 10, 4 );

/**
 * ngettext_with_context_woocommerce.
 *
 * @param string $translation Translated text.
 * @param string $single      Singular source text.
 * @param string $plural      Plural source text (unused).
 * @param int    $number      Number (unused).
 * @param string $context     Context (unused).
 * @param string $domain      Text domain (unused).
 * @return string
 */
function sara_wc_ngettext_with_context( $translation, $single, $plural, $number, $context, $domain ) {
	unset( $plural, $number, $context, $domain );
	return sara_wc_text( $translation, (string) $single );
}
add_filter( 'ngettext_with_context_woocommerce', 'sara_wc_ngettext_with_context', 10, 6 );

/**
 * The shipping row of the cart and checkout totals is named for what it offers (pickup or delivery) instead of
 * WooCommerce's "Shipment". Orders that split into several packages keep WooCommerce's numbered names.
 *
 * @param string $name           Package name.
 * @param mixed  $package_id     Package ID (unused).
 * @param array  $package        Package (unused).
 * @param int    $total_packages Number of packages.
 * @return string
 */
function sara_shipping_package_name( $name, $package_id = 0, $package = array(), $total_packages = 1 ) {
	unset( $package_id, $package );
	return (int) $total_packages > 1 ? $name : sara_t( 'shippingRow' );
}
add_filter( 'woocommerce_shipping_package_name', 'sara_shipping_package_name', 10, 4 );

/**
 * Pagination arrows of the shop with a name for screen readers; the arrow itself is hidden from them and keeps
 * WooCommerce's direction for the page's writing direction.
 *
 * @param array $args paginate_links() arguments.
 * @return array
 */
function sara_pagination_args( $args ): array {
	$args              = is_array( $args ) ? $args : array();
	$args['prev_text'] = '<span aria-hidden="true">' . ( is_rtl() ? '&rarr;' : '&larr;' ) . '</span><span class="screen-reader-text">' . esc_html( sara_t( 'prevPage' ) ) . '</span>';
	$args['next_text'] = '<span aria-hidden="true">' . ( is_rtl() ? '&larr;' : '&rarr;' ) . '</span><span class="screen-reader-text">' . esc_html( sara_t( 'nextPage' ) ) . '</span>';
	return $args;
}
add_filter( 'woocommerce_pagination_args', 'sara_pagination_args' );

/**
 * A product search without results shows the store's own text, as search.php does, instead of WooCommerce's
 * "no products match your selection", which speaks of filters.
 */
function sara_search_no_results(): void {
	echo '<p class="sara-empty-state">' . esc_html( sara_t( 'noResults' ) ) . '</p>';
}
add_action(
	'template_redirect',
	static function (): void {
		if ( is_search() ) {
			remove_action( 'woocommerce_no_products_found', 'wc_no_products_found' );
			add_action( 'woocommerce_no_products_found', 'sara_search_no_results' );
		}
	}
);

/**
 * Keeps number ranges such as 23-32 or 18-21, and phone numbers such as 04-884-8080, on one line in product texts.
 * Browsers may break a line right after a hyphen, which splits a size range in two on narrow screens. Only the text
 * between tags changes, and never the text inside script, style, textarea, pre or code elements.
 *
 * @param string $html Product description or short description HTML.
 */
function sara_keep_ranges_together( string $html ): string {
	if ( '' === $html || ! preg_match( '/\d-\d/', $html ) ) {
		return $html;
	}
	$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $html;
	}
	$raw = ''; // Element whose text stays as it is, while inside one.
	foreach ( $parts as $i => $part ) {
		if ( '' === $part ) {
			continue;
		}
		if ( '<' === $part[0] ) {
			if ( '' === $raw && preg_match( '/^<(script|style|textarea|pre|code)\b/i', $part, $match ) ) {
				$raw = strtolower( $match[1] );
			} elseif ( '' !== $raw && preg_match( '/^<\/' . $raw . '\s*>$/i', $part ) ) {
				$raw = '';
			}
			continue;
		}
		if ( '' !== $raw ) {
			continue;
		}
		$parts[ $i ] = (string) preg_replace( '/(?<![\w.,\-])(\d+(?:[.,]\d+)?(?:-\d+(?:[.,]\d+)?)+)(?![\w\-])/u', '<span class="whitespace-nowrap">$1</span>', $part );
	}
	return implode( '', $parts );
}

add_filter(
	'the_content',
	static function ( $content ) {
		return ( is_string( $content ) && is_singular( 'product' ) && in_the_loop() ) ? sara_keep_ranges_together( $content ) : $content;
	},
	20
);
add_filter(
	'woocommerce_short_description',
	static function ( $excerpt ) {
		return is_string( $excerpt ) ? sara_keep_ranges_together( $excerpt ) : $excerpt;
	},
	20
);
