<?php
/**
 * Icons: inline SVG from the installed iconify sets, extracted at build time by tools/build-icons.mjs into
 * assets/icons/icons.php. The markup equals what @iconify/utils iconToHTML() produces, as on the site.
 *
 * @package SaraShop
 */

defined( 'ABSPATH' ) || exit;

/**
 * The generated icon data.
 *
 * @return array{icons: array<string, array{viewBox: string, body: string}>, categories: array<string, string>}
 */
function sara_icon_data(): array {
	static $data = null;
	if ( null === $data ) {
		$file = __DIR__ . '/../assets/icons/icons.php';
		$data = is_readable( $file ) ? include $file : array();
		$data = array(
			'icons'      => isset( $data['icons'] ) && is_array( $data['icons'] ) ? $data['icons'] : array(),
			'categories' => isset( $data['categories'] ) && is_array( $data['categories'] ) ? $data['categories'] : array(),
		);
	}
	return $data;
}

/**
 * Whether an icon name (for example 'ph:phone-bold') is available.
 *
 * @param string $name Iconify name.
 */
function sara_has_icon( string $name ): bool {
	return isset( sara_icon_data()['icons'][ $name ] );
}

/**
 * SVG markup of an icon. Decorative by default (aria-hidden, not focusable); with a label it becomes role="img".
 *
 * @param string $name  Iconify name, for example 'ph:phone-bold' or 'healthicons:joints'.
 * @param int    $size  Width and height in px.
 * @param string $class Classes for the svg element.
 * @param string $label Accessible name; empty for decorative icons.
 * @return string Safe HTML (the body is trusted build output, attributes are escaped).
 */
function sara_icon( string $name, int $size = 24, string $class = '', string $label = '' ): string {
	$icons = sara_icon_data()['icons'];
	if ( empty( $icons[ $name ]['body'] ) ) {
		return '';
	}

	$attributes = sprintf(
		'xmlns="http://www.w3.org/2000/svg" viewBox="%1$s" width="%2$d" height="%2$d"',
		esc_attr( $icons[ $name ]['viewBox'] ),
		$size
	);
	if ( '' !== $class ) {
		$attributes .= ' class="' . esc_attr( $class ) . '"';
	}
	$attributes .= '' !== $label
		? ' role="img" aria-label="' . esc_attr( $label ) . '"'
		: ' aria-hidden="true" focusable="false"';

	return '<svg ' . $attributes . '>' . $icons[ $name ]['body'] . '</svg>';
}

/**
 * Icon name of a product category: the term meta sara_icon when that icon exists, else the catalog icon of the
 * category slug (translated slugs may end in -ar, -he or -en), else a generic package icon.
 *
 * @param WP_Term $term Product category.
 */
function sara_category_icon_name( WP_Term $term ): string {
	$meta = get_term_meta( $term->term_id, 'sara_icon', true );
	if ( is_string( $meta ) && '' !== $meta && sara_has_icon( $meta ) ) {
		return $meta;
	}

	$map = sara_icon_data()['categories'];
	foreach ( array( $term->slug, (string) preg_replace( '/-(?:ar|he|en)(?:-\d+)?$/', '', $term->slug ) ) as $slug ) {
		if ( isset( $map[ $slug ] ) && sara_has_icon( $map[ $slug ] ) ) {
			return $map[ $slug ];
		}
	}

	// Translations created by Polylang may have a localized slug: use the Arabic (default language) term's slug.
	if ( function_exists( 'pll_get_term' ) ) {
		$source = pll_get_term( $term->term_id, 'ar' );
		if ( $source && (int) $source !== (int) $term->term_id ) {
			$source_term = get_term( (int) $source, $term->taxonomy );
			if ( $source_term instanceof WP_Term ) {
				$source_meta = get_term_meta( $source_term->term_id, 'sara_icon', true );
				if ( is_string( $source_meta ) && sara_has_icon( $source_meta ) ) {
					return $source_meta;
				}
				if ( isset( $map[ $source_term->slug ] ) && sara_has_icon( $map[ $source_term->slug ] ) ) {
					return $map[ $source_term->slug ];
				}
			}
		}
	}

	return 'ph:package';
}
