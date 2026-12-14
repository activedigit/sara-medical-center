<?php
/**
 * Price text rules: ranges with a plain hyphen, amounts that read left to right, plain-text prices for the API, no
 * typographic dashes.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Replaces en and em dashes (characters and HTML entities) with a plain hyphen.
 *
 * @param string $text Text or HTML.
 */
function sara_shop_plain_dashes( string $text ): string {
	return str_replace(
		array( "\u{2013}", "\u{2014}", '&ndash;', '&mdash;', '&#8211;', '&#8212;', '&#x2013;', '&#x2014;', '&#X2013;', '&#X2014;' ),
		'-',
		$text
	);
}

/*
 * WooCommerce joins the two ends of a price range with an en dash (U+2013), also in the Arabic and Hebrew
 * language packs.
 * Store-wide rule: a plain hyphen. Runs late so it also covers formats changed by other code.
 */
add_filter(
	'woocommerce_format_price_range',
	static function ( $price ) {
		return is_string( $price ) ? sara_shop_plain_dashes( $price ) : $price;
	},
	99
);

/*
 * One left-to-right run for every amount. WooCommerce wraps the amount in <bdi>, but order totals go through
 * wp_kses_post(), which removes <bdi>: on the thank-you page, in the account and in emails the totals then read
 * "₪ 99" in Arabic and Hebrew, while the item rows above them read "99 ₪". The dir attribute survives
 * wp_kses_post(), so every amount reads the same way.
 */
add_filter(
	'wc_price',
	static function ( $html ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}
		$result = preg_replace( '/<span class="woocommerce-Price-amount amount"(?![^>]*\sdir=)/', '$0 dir="ltr"', $html, 1 );
		return is_string( $result ) ? $result : $html;
	}
);

/*
 * wptexturize turns " - " into an en dash and "--" into an em dash in titles and content
 * (for example the opening hours "19:00 - 01:00" on the shipping page). Keep the text as written.
 */
add_filter( 'run_wptexturize', '__return_false' );

/**
 * A price as plain text in the store format, for example "149" + U+00A0 + "₪". No HTML, no entities.
 * The amount sits between two left-to-right marks (U+200E, invisible). Plain text has no <bdi>, and without the
 * marks a right-to-left line shows "₪ 149" (in Arabic the digits also turn into Arabic numbers, rule W2 of the
 * Unicode bidi algorithm), while the store pages show "149 ₪". With them the amount reads the same everywhere, also
 * inside "ابتداءً من ..." and "החל מ־...", and nothing changes in English.
 *
 * @param float|int|string $amount Amount in the store currency.
 */
function sara_shop_price_text( $amount ): string {
	if ( ! function_exists( 'wc_price' ) ) {
		return '';
	}
	$html = wc_price( (float) $amount, array( 'in_span' => false ) );
	$text = trim( sara_shop_plain_dashes( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	return '' === $text ? '' : "\u{200E}" . $text . "\u{200E}";
}

/**
 * Current and regular price of a product, as numbers in the store's decimals.
 * For variable products: the variation with the lowest current price, plus whether prices differ.
 *
 * @param WC_Product $product Product.
 * @return array{price:string, regular:string, min:string, max:string}
 */
function sara_shop_product_prices( WC_Product $product ): array {
	$decimals = wc_get_price_decimals();
	if ( $product instanceof WC_Product_Variable ) {
		$prices = $product->get_variation_prices( false );
		$active = isset( $prices['price'] ) && is_array( $prices['price'] ) ? $prices['price'] : array();
		if ( $active ) {
			asort( $active );
			$min_id  = array_key_first( $active );
			$regular = $prices['regular_price'][ $min_id ] ?? $active[ $min_id ];
			return array(
				'price'   => wc_format_decimal( $active[ $min_id ], $decimals ),
				'regular' => wc_format_decimal( '' !== (string) $regular ? $regular : $active[ $min_id ], $decimals ),
				'min'     => wc_format_decimal( reset( $active ), $decimals ),
				'max'     => wc_format_decimal( end( $active ), $decimals ),
			);
		}
	}
	$price   = (string) $product->get_price();
	$regular = (string) $product->get_regular_price();
	$price   = wc_format_decimal( '' !== $price ? $price : $regular, $decimals );
	return array(
		'price'   => $price,
		'regular' => wc_format_decimal( '' !== $regular ? $regular : $price, $decimals ),
		'min'     => $price,
		'max'     => $price,
	);
}

/**
 * Plain-text price line of a product in a language: "149 ₪", or "From 99 ₪" when variation prices differ. The amount
 * is between left-to-right marks (see sara_shop_price_text()).
 *
 * @param WC_Product $product Product.
 * @param string     $lang    Language slug.
 */
function sara_shop_product_price_text( WC_Product $product, string $lang = '' ): string {
	$p = sara_shop_product_prices( $product );
	if ( '' === $p['price'] ) {
		return '';
	}
	if ( (float) $p['min'] !== (float) $p['max'] ) {
		return sprintf( sara_shop_string( 'price_from', $lang ), sara_shop_price_text( $p['min'] ) );
	}
	return sara_shop_price_text( $p['price'] );
}
