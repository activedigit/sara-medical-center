<?php
/**
 * Hyphenated place names that never break at the hyphen (D12).
 *
 * A hyphen-minus is a line break opportunity, so "Umm al-Fahm" could end a line with "Umm al-" on a narrow screen
 * or in an email. The data keeps the plain hyphen (U+002D): the non-breaking hyphen U+2011 is missing from the web
 * fonts, so the browser would draw it from a fallback font. Instead the names are wrapped in a nowrap span when the
 * HTML is printed. The span has an inline style, so it also works in emails and needs no theme CSS.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pattern of the names that must stay on one line: Umm al-Fahm, A-Kuds, אום אל-פחם and אל-קודס (also with a
 * Hebrew prefix letter such as באום אל-פחם), and a Hebrew prefix joined to a Latin name with a hyphen (ב-Waze).
 */
function sara_shop_nowrap_pattern(): string {
	$prefix = '(?<![\p{L}\p{N}])[ובכלמשה]{0,2}';
	return '/(?:'
		. '(?<![\p{L}\p{N}])Umm[\s\x{00A0}]+(?:al|el)-Fahm(?![\p{L}\p{N}])'
		. '|(?<![\p{L}\p{N}])(?:A-Kuds|Al-Quds)(?![\p{L}\p{N}])'
		. '|' . $prefix . 'אום[\s\x{00A0}]+אל-פחם(?![\p{L}\p{N}])'
		. '|' . $prefix . 'אל-קודס(?![\p{L}\p{N}])'
		. '|(?<![\p{L}\p{N}])[ובכלמשה]{1,2}-[A-Za-z][A-Za-z0-9]*(?![\p{L}\p{N}])'
		. ')/iu';
}

/**
 * Wraps every hyphenated place name in the text of an HTML fragment in <span style="white-space:nowrap">.
 *
 * Tags, attribute values and comments are never changed, the contents of script, style, title and textarea are
 * skipped, and text already inside a nowrap span stays as it is, so running it twice changes nothing.
 * Theme usage: echo sara_shop_nowrap_places( esc_html( $text ) ); (behind function_exists).
 *
 * @param string $html HTML or plain text with HTML special characters escaped.
 * @return string
 */
function sara_shop_nowrap_places( string $html ): string {
	$pattern = sara_shop_nowrap_pattern();
	if ( '' === $html || 1 !== preg_match( $pattern, $html ) ) {
		return $html;
	}
	$parts = preg_split( '/(<!--.*?-->|<(?:[^>"\']|"[^"]*"|\'[^\']*\')*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( ! is_array( $parts ) ) {
		return $html;
	}

	$raw   = '';      // Raw text element we are inside: script, style, title or textarea.
	$spans = array(); // Open spans, true for a span that already keeps its text on one line.
	$out   = '';
	foreach ( $parts as $index => $part ) {
		if ( 1 === $index % 2 ) {
			// A tag or a comment.
			$out .= $part;
			if ( 0 === strpos( $part, '<!--' ) || ! preg_match( '/^<(\/?)([a-zA-Z][a-zA-Z0-9-]*)/', $part, $tag ) ) {
				continue;
			}
			$name    = strtolower( $tag[2] );
			$closing = '/' === $tag[1];
			if ( '' !== $raw ) {
				if ( $closing && $name === $raw ) {
					$raw = '';
				}
				continue;
			}
			if ( ! $closing && in_array( $name, array( 'script', 'style', 'title', 'textarea' ), true ) ) {
				$raw = $name;
			} elseif ( 'span' === $name ) {
				if ( $closing ) {
					array_pop( $spans );
				} elseif ( '/>' !== substr( $part, -2 ) ) {
					$spans[] = 1 === preg_match( '/white-space\s*:\s*nowrap|whitespace-nowrap/i', $part );
				}
			}
			continue;
		}
		if ( '' === $part || '' !== $raw || in_array( true, $spans, true ) ) {
			$out .= $part;
			continue;
		}
		$wrapped = preg_replace( $pattern, '<span style="white-space:nowrap">$0</span>', $part );
		$out    .= is_string( $wrapped ) ? $wrapped : $part;
	}
	return $out;
}

/**
 * Filter callback: wraps place names in a string of HTML.
 *
 * @param mixed $html Filtered value.
 * @return mixed
 */
function sara_shop_nowrap_places_filter( $html ) {
	return is_string( $html ) ? sara_shop_nowrap_places( $html ) : $html;
}

/*
 * Page and product texts, the terms shown inline at checkout (woocommerce_format_content), short descriptions and
 * the store notice. Late, after wpautop, shortcodes and the theme's own range wrapping.
 */
add_filter( 'the_content', 'sara_shop_nowrap_places_filter', 30 );
add_filter( 'woocommerce_format_content', 'sara_shop_nowrap_places_filter', 30 );
add_filter( 'woocommerce_short_description', 'sara_shop_nowrap_places_filter', 30 );
add_filter( 'woocommerce_demo_store', 'sara_shop_nowrap_places_filter', 30 );

/*
 * HTML emails, after WooCommerce inlined the CSS. The same filter carries plain text emails, which must stay free
 * of tags, so only a full HTML document is changed.
 */
add_filter(
	'woocommerce_mail_content',
	static function ( $content ) {
		if ( ! is_string( $content ) || ( false === stripos( $content, '<body' ) && false === stripos( $content, '<html' ) ) ) {
			return $content;
		}
		return sara_shop_nowrap_places( $content );
	},
	30
);
