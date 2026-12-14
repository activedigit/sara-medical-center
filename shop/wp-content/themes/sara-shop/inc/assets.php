<?php
/**
 * Fonts, stylesheet and script.
 *
 * Fonts: the site loads Cairo, Heebo and Inter from Google Fonts (the repo has no font files). The store loads only
 * the families the current language needs: the body family of the language, plus Cairo, which leads the headings'
 * display stack on the site in every language. As soon as WOFF2 files are placed in assets/fonts (see the README
 * there), the theme serves them itself with @font-face and font-display: swap, and stops calling Google.
 *
 * WooCommerce's own stylesheets (layout, small screen, general) are replaced by assets/css/theme.css, which styles
 * every WooCommerce view with the site's tokens. The select2 and PhotoSwipe styles of WooCommerce stay.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Font families per language and the weights the site uses.
 *
 * @param string $lang Language slug.
 * @return array<string, string> Family name => file slug.
 */
function sara_font_families( string $lang ): array {
	$families = array(
		'ar' => array( 'Cairo' => 'cairo' ),
		'he' => array(
			'Heebo' => 'heebo',
			'Cairo' => 'cairo',
		),
		'en' => array(
			'Inter' => 'inter',
			'Cairo' => 'cairo',
		),
	);
	return $families[ $lang ] ?? $families['ar'];
}

/**
 * Font weights of the site (400 to 800).
 *
 * @return int[]
 */
function sara_font_weights(): array {
	return array( 400, 500, 600, 700, 800 );
}

/**
 * Self-hosted font files of a family, when every weight is present (assets/fonts/{slug}-{weight}.woff2).
 *
 * @param string $slug File slug, for example 'cairo'.
 * @return array<int, string> Weight => file URL, or an empty array.
 */
function sara_local_font_files( string $slug ): array {
	$files = array();
	foreach ( sara_font_weights() as $weight ) {
		$relative = 'assets/fonts/' . $slug . '-' . $weight . '.woff2';
		if ( ! is_readable( get_theme_file_path( $relative ) ) ) {
			return array();
		}
		$files[ $weight ] = get_theme_file_uri( $relative );
	}
	return $files;
}

/**
 * Whether the current page loads any family from Google Fonts.
 */
function sara_uses_google_fonts(): bool {
	foreach ( sara_font_families( sara_lang() ) as $slug ) {
		if ( ! sara_local_font_files( $slug ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Stylesheets and script.
 */
function sara_enqueue_assets(): void {
	$lang   = sara_lang();
	$google = array();
	$local  = '';

	foreach ( sara_font_families( $lang ) as $family => $slug ) {
		$files = sara_local_font_files( $slug );
		if ( ! $files ) {
			$google[] = 'family=' . rawurlencode( $family ) . ':wght@' . implode( ';', sara_font_weights() );
			continue;
		}
		foreach ( $files as $weight => $url ) {
			$local .= sprintf(
				"@font-face{font-family:\"%s\";font-style:normal;font-weight:%d;font-display:swap;src:url(\"%s\") format(\"woff2\");}\n",
				$family,
				$weight,
				esc_url_raw( $url )
			);
		}
	}

	$deps = array();
	if ( $google ) {
		// No version argument: WordPress would rebuild the query string and drop the repeated family parameter.
		wp_enqueue_style( 'sara-fonts', 'https://fonts.googleapis.com/css2?' . implode( '&', $google ) . '&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		$deps[] = 'sara-fonts';
	}

	$css = get_theme_file_path( 'assets/css/theme.css' );
	wp_enqueue_style( 'sara-shop', get_theme_file_uri( 'assets/css/theme.css' ), $deps, is_readable( $css ) ? (string) filemtime( $css ) : SARA_SHOP_VERSION );
	if ( '' !== $local ) {
		wp_add_inline_style( 'sara-shop', $local );
	}

	$js = get_theme_file_path( 'assets/js/theme.js' );
	wp_enqueue_script(
		'sara-shop',
		get_theme_file_uri( 'assets/js/theme.js' ),
		array(),
		is_readable( $js ) ? (string) filemtime( $js ) : SARA_SHOP_VERSION,
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);

	// The header cart count is a cart fragment, so the fragments script runs on every page (woo-poly replaces it
	// with its own copy on wp_enqueue_scripts at priority 100, under the same handle).
	if ( function_exists( 'WC' ) && wp_script_is( 'wc-cart-fragments', 'registered' ) ) {
		wp_enqueue_script( 'wc-cart-fragments' );
	}
}
add_action( 'wp_enqueue_scripts', 'sara_enqueue_assets', 20 );

/**
 * woo-poly-integration's copy of the cart fragments script reads the Polylang language cookie with $.cookie, which
 * nothing loads any more: it threw and fetched the fragments again on every page view. A $.cookie on top of
 * js-cookie (a dependency of that script) lets it reuse the stored fragments and fetch them only after a change of
 * language or cart. The script remembers the language of its stored fragments only when it compares them, so after
 * every fetch the language of the page is remembered too; otherwise the next page would fetch them once more.
 * Runs after woo-poly registers its copy under the same handle (priority 100).
 */
function sara_cart_fragments_cookie(): void {
	if ( ! wp_script_is( 'wc-cart-fragments', 'enqueued' ) ) {
		return;
	}
	$script = 'window.jQuery&&(function($){'
		. 'if(!$.cookie){$.cookie=function(k){return window.Cookies?Cookies.get(k):undefined;};}'
		. '$(document).on("wc_fragments_refreshed",function(){try{var l=$.cookie("pll_language");if(l){sessionStorage.setItem("pll_language",l);}}catch(e){}});'
		. '})(jQuery);';
	wp_add_inline_script( 'wc-cart-fragments', $script, 'before' );
}
add_action( 'wp_enqueue_scripts', 'sara_cart_fragments_cookie', 101 );

/**
 * Preconnect to Google Fonts while the fonts come from there.
 *
 * @param array  $urls          Hints.
 * @param string $relation_type Hint type.
 * @return array
 */
function sara_resource_hints( $urls, $relation_type ) {
	if ( 'preconnect' === $relation_type && sara_uses_google_fonts() ) {
		$urls[] = 'https://fonts.googleapis.com';
		$urls[] = array(
			'href'        => 'https://fonts.gstatic.com',
			'crossorigin' => 'anonymous',
		);
	}
	return $urls;
}
add_filter( 'wp_resource_hints', 'sara_resource_hints', 10, 2 );

/*
 * WooCommerce's layout, small screen and general stylesheets are replaced by the theme stylesheet.
 */
add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );
