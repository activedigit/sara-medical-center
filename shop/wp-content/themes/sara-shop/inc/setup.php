<?php
/**
 * Theme supports, document title, head details (description, social cards, canonical) and the plain-hyphen rule for
 * WooCommerce texts.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Theme supports. Product image sizes are left to WooCommerce's settings (300 px square thumbnails, 600 px single
 * images), so the theme never makes WooCommerce resize images on the fly.
 */
function sara_setup(): void {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ) );

	add_theme_support(
		'woocommerce',
		array(
			'product_grid' => array(
				'default_rows'    => 4,
				'min_rows'        => 1,
				'max_rows'        => 8,
				'default_columns' => 4,
				'min_columns'     => 2,
				'max_columns'     => 4,
			),
		)
	);
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );
}
add_action( 'after_setup_theme', 'sara_setup' );

/*
 * Rule: no en or em dashes in visible text. wptexturize turns " - " into an en dash in titles, content and excerpts.
 */
add_filter( 'run_wptexturize', '__return_false' );

/**
 * Document title: "{page} | {site name}" like the site; the store home shows the store name alone.
 */
add_filter(
	'document_title_separator',
	static function (): string {
		return '|';
	}
);

/**
 * Title parts.
 *
 * @param array $parts Title parts (title, page, tagline, site).
 * @return array
 */
function sara_document_title_parts( $parts ): array {
	$parts = is_array( $parts ) ? $parts : array();
	if ( is_front_page() && ! is_paged() ) {
		return array( 'title' => sara_t( 'storeTitle' ) );
	}
	if ( is_404() ) {
		// The same words as the page's heading (the WordPress packs word it differently).
		$parts['title'] = sara_t( 'notFoundTitle' );
	}
	unset( $parts['tagline'] );
	$parts['site'] = sara_t( 'siteName' );
	return $parts;
}
add_filter( 'document_title_parts', 'sara_document_title_parts' );

/**
 * Theme color and icons (the web manifest of the site does not cover the store, so there is none here), then the
 * description, the social cards and the canonical link of shop and category pages, in the markup of the site's
 * SEO component. An SEO plugin (Yoast SEO, Rank Math), when active, prints those itself.
 */
function sara_head_meta(): void {
	echo '<meta name="theme-color" content="#1A2E5A">' . "\n";
	if ( ! has_site_icon() ) {
		printf( '<link rel="icon" type="image/svg+xml" href="%s">' . "\n", esc_url( get_theme_file_uri( 'assets/images/favicon.svg' ) ) );
		printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( get_theme_file_uri( 'assets/images/apple-touch-icon.png' ) ) );
	}
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
		return;
	}

	$lang        = sara_lang();
	$title       = wp_get_document_title();
	$description = sara_meta_description();
	$canonical   = sara_canonical_url();
	$image       = sara_share_image();

	if ( '' !== $canonical && ! is_singular() ) {
		// WordPress prints the canonical link of single pages and products itself.
		printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $canonical ) );
	}
	printf( '<meta name="description" content="%s">' . "\n", esc_attr( $description ) );
	printf( '<meta property="og:type" content="%s">' . "\n", ( function_exists( 'is_product' ) && is_product() ) ? 'product' : 'website' );
	printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
	printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $description ) );
	printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image['url'] ) );
	if ( $image['width'] && $image['height'] ) {
		printf( '<meta property="og:image:width" content="%d">' . "\n", (int) $image['width'] );
		printf( '<meta property="og:image:height" content="%d">' . "\n", (int) $image['height'] );
	}
	if ( '' !== $canonical ) {
		printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $canonical ) );
	}
	printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( sara_t( 'siteName' ) ) );
	printf( '<meta property="og:locale" content="%s">' . "\n", esc_attr( str_replace( '-', '_', sara_lang_meta( $lang )['htmlLang'] ) ) );
	foreach ( sara_languages() as $other ) {
		if ( $other !== $lang ) {
			printf( '<meta property="og:locale:alternate" content="%s">' . "\n", esc_attr( str_replace( '-', '_', sara_lang_meta( $other )['htmlLang'] ) ) );
		}
	}
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
	printf( '<meta name="twitter:title" content="%s">' . "\n", esc_attr( $title ) );
	printf( '<meta name="twitter:description" content="%s">' . "\n", esc_attr( $description ) );
	printf( '<meta name="twitter:image" content="%s">' . "\n", esc_url( $image['url'] ) );
}
add_action( 'wp_head', 'sara_head_meta', 2 );

/**
 * Description of the current page: the product's short description (else its description), the category
 * description, the excerpt or text of a page, the shop page's text, else the store description. Plain text of
 * about 155 characters.
 */
function sara_meta_description(): string {
	$text = '';
	if ( function_exists( 'is_product' ) && is_product() ) {
		$product = wc_get_product( get_queried_object_id() );
		if ( $product ) {
			$text = $product->get_short_description();
			$text = '' !== trim( wp_strip_all_tags( $text ) ) ? $text : $product->get_description();
		}
	} elseif ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
		$term = get_queried_object();
		$text = $term instanceof WP_Term ? (string) $term->description : '';
	} elseif ( function_exists( 'is_shop' ) && is_shop() && ! is_search() ) {
		$shop = get_post( wc_get_page_id( 'shop' ) );
		$text = $shop instanceof WP_Post ? $shop->post_content : '';
	} elseif ( is_singular() ) {
		$post = get_queried_object();
		if ( $post instanceof WP_Post ) {
			// The store home describes the store; other pages describe themselves.
			$text = has_excerpt( $post ) ? $post->post_excerpt : ( is_front_page() ? '' : $post->post_content );
		}
	}
	$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
	if ( '' === $text ) {
		return sara_t( 'metaDescription' );
	}
	if ( mb_strlen( $text ) > 155 ) {
		// Cut at the last space before the limit and end with an ellipsis.
		$text = (string) preg_replace( '/\s+\S*$/u', '', mb_substr( $text, 0, 155 ) );
		$text = rtrim( $text, ' ,.;:-' ) . '…';
	}
	return $text;
}

/**
 * Canonical URL of the current page: WordPress's for single pages and products; the first page or the page number
 * of shop and category archives without sorting or filter arguments; none for searches and the 404 page.
 */
function sara_canonical_url(): string {
	if ( is_search() || is_404() ) {
		return '';
	}
	if ( is_singular() ) {
		$url = wp_get_canonical_url();
		return is_string( $url ) ? $url : '';
	}
	$base = '';
	if ( function_exists( 'is_shop' ) && is_shop() ) {
		$base = get_permalink( wc_get_page_id( 'shop' ) );
	} elseif ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
		$term = get_queried_object();
		$base = $term instanceof WP_Term ? get_term_link( $term ) : '';
	}
	if ( ! is_string( $base ) || '' === $base ) {
		return '';
	}
	$paged = max( 1, (int) get_query_var( 'paged' ) );
	if ( $paged < 2 ) {
		return $base;
	}
	global $wp_rewrite;
	if ( $wp_rewrite instanceof WP_Rewrite && $wp_rewrite->using_permalinks() ) {
		return user_trailingslashit( trailingslashit( $base ) . $wp_rewrite->pagination_base . '/' . $paged, 'paged' );
	}
	return add_query_arg( 'paged', $paged, $base );
}

/**
 * Share image: the product's main image on a product page, else the site's share image (1200 x 630).
 *
 * @return array{url: string, width: int, height: int}
 */
function sara_share_image(): array {
	if ( function_exists( 'is_product' ) && is_product() ) {
		$id  = (int) get_post_thumbnail_id( get_queried_object_id() );
		$src = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
		if ( is_array( $src ) && ! empty( $src[0] ) ) {
			return array(
				'url'    => (string) $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
			);
		}
	}
	return array(
		'url'    => get_theme_file_uri( 'assets/images/og-image.jpg' ),
		'width'  => 1200,
		'height' => 630,
	);
}

/**
 * Replaces en and em dashes (characters and entities) with a plain hyphen.
 *
 * @param string $text Text.
 */
function sara_plain_dashes( string $text ): string {
	if ( false === strpbrk( $text, "\xE2&" ) ) {
		return $text;
	}
	return str_replace(
		array( "\u{2013}", "\u{2014}", '&ndash;', '&mdash;', '&#8211;', '&#8212;', '&#x2013;', '&#x2014;' ),
		'-',
		$text
	);
}

/**
 * Text domains whose strings reach store pages and emails.
 *
 * @param string $domain Text domain.
 */
function sara_dash_domain( $domain ): bool {
	return in_array( $domain, array( 'woocommerce', 'default', 'woo-poly-integration', 'polylang' ), true );
}

/**
 * gettext and ngettext: hyphens instead of dashes ("Showing 1&ndash;12 of 23 results", notices, emails).
 *
 * @param string $translation Translated text.
 * @param string $text        Source text (unused).
 * @param string $domain      Text domain.
 * @return string
 */
function sara_gettext_dashes( $translation, $text, $domain ) {
	unset( $text );
	return is_string( $translation ) && sara_dash_domain( $domain ) ? sara_plain_dashes( $translation ) : $translation;
}
add_filter( 'gettext', 'sara_gettext_dashes', 20, 3 );

/**
 * ngettext variant.
 *
 * @param string $translation Translated text.
 * @param string $single      Singular source (unused).
 * @param string $plural      Plural source (unused).
 * @param int    $number      Number (unused).
 * @param string $domain      Text domain.
 * @return string
 */
function sara_ngettext_dashes( $translation, $single, $plural, $number, $domain ) {
	unset( $single, $plural, $number );
	return is_string( $translation ) && sara_dash_domain( $domain ) ? sara_plain_dashes( $translation ) : $translation;
}
add_filter( 'ngettext', 'sara_ngettext_dashes', 20, 5 );

/**
 * gettext with context. The price range format ("Price range: from-to") is left alone: the Sara Shop Core plugin
 * replaces that dash in woocommerce_format_price_range, and the theme must not do the same work twice.
 *
 * @param string $translation Translated text.
 * @param string $text        Source text (unused).
 * @param string $context     Context.
 * @param string $domain      Text domain.
 * @return string
 */
function sara_gettext_context_dashes( $translation, $text, $context, $domain ) {
	unset( $text );
	if ( 'Price range: from-to' === $context || ! is_string( $translation ) || ! sara_dash_domain( $domain ) ) {
		return $translation;
	}
	return sara_plain_dashes( $translation );
}
add_filter( 'gettext_with_context', 'sara_gettext_context_dashes', 20, 4 );

/**
 * ngettext with context ("Showing %1$d&ndash;%2$d of %3$d results" uses it).
 *
 * @param string $translation Translated text.
 * @param string $single      Singular source (unused).
 * @param string $plural      Plural source (unused).
 * @param int    $number      Number (unused).
 * @param string $context     Context (unused).
 * @param string $domain      Text domain.
 * @return string
 */
function sara_ngettext_context_dashes( $translation, $single, $plural, $number, $context, $domain ) {
	unset( $single, $plural, $number, $context );
	return is_string( $translation ) && sara_dash_domain( $domain ) ? sara_plain_dashes( $translation ) : $translation;
}
add_filter( 'ngettext_with_context', 'sara_ngettext_context_dashes', 20, 6 );
