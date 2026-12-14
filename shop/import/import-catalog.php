<?php
/**
 * shop/import/import-catalog.php: imports the real product catalog (shop/import/catalog.json) in ar, he and en.
 *
 * Usage on the server (or a local copy):
 *   wp eval-file shop/import/import-catalog.php <path/to/catalog.json> [remove-demo] [limit=N] --user=<admin>
 *
 * - Categories: three linked terms per catalog category (ar slug, he slug-he, en slug-en) with the sara_icon meta.
 * - Products: one product per language, linked as translations; ar is saved first (the woo-poly source).
 *   Found again by the meta _sara_import_key, so a second run updates in place and creates nothing twice.
 * - Images: downloaded once from their source URL (attachment meta _sara_import_src) and shared by the three
 *   languages. Images inside descriptions are downloaded too and their src rewritten to this site.
 * - Variations: pa_size (global, no language) for sizes; side and gender as local attributes with names and
 *   values in the product's language. he and en variations point to the ar variation (_point_to_variation).
 * - Stock: no quantities, only in stock or out of stock (the source has no quantities).
 * - remove-demo: deletes the demo products of the seed (meta _sara_seed_key), their variations and the demo
 *   product categories that are left empty.
 *
 * @package SaraShopImport
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$sara_imp_args  = $args ?? array();
$sara_imp_file  = (string) ( $sara_imp_args[0] ?? '' );
$sara_imp_flags = array_slice( $sara_imp_args, 1 );
if ( '' === $sara_imp_file || ! is_readable( $sara_imp_file ) ) {
	WP_CLI::error( 'Usage: wp eval-file import-catalog.php <catalog.json> [remove-demo] [limit=N]' );
}
$sara_imp_catalog = json_decode( (string) file_get_contents( $sara_imp_file ), true );
if ( ! is_array( $sara_imp_catalog ) || empty( $sara_imp_catalog['products'] ) || empty( $sara_imp_catalog['categories'] ) ) {
	WP_CLI::error( 'The catalog has no categories or products.' );
}
$sara_imp_limit = 0;
foreach ( $sara_imp_flags as $sara_imp_flag ) {
	if ( preg_match( '/^limit=(\d+)$/', (string) $sara_imp_flag, $m ) ) {
		$sara_imp_limit = (int) $m[1];
	}
}
if ( ! function_exists( 'PLL' ) || ! function_exists( 'pll_save_post_translations' ) || ! class_exists( 'WooCommerce' ) ) {
	WP_CLI::error( 'Polylang and WooCommerce must be active.' );
}

const SARA_IMP_LANGS = array( 'ar', 'he', 'en' );

/** Labels of the local attributes, per language. */
function sara_imp_attr_labels(): array {
	return array(
		'side' => array(
			'name'   => array( 'ar' => 'الجهة', 'he' => 'צד', 'en' => 'Side' ),
			'values' => array(
				'R' => array( 'ar' => 'يمين', 'he' => 'ימין', 'en' => 'Right' ),
				'L' => array( 'ar' => 'يسار', 'he' => 'שמאל', 'en' => 'Left' ),
			),
		),
		'sex'  => array(
			'name'   => array( 'ar' => 'الجنس', 'he' => 'מין', 'en' => 'Gender' ),
			'values' => array(
				'M' => array( 'ar' => 'رجال', 'he' => 'גברים', 'en' => 'Men' ),
				'W' => array( 'ar' => 'نساء', 'he' => 'נשים', 'en' => 'Women' ),
			),
		),
	);
}

/** Text added to products without a price (professional devices sold on quote). */
function sara_imp_quote_note( string $lang ): string {
	$notes = array(
		'ar' => 'للاستفسار عن السعر وتنسيق عرض للجهاز، اتصلوا بنا على 04-884-8080.',
		'he' => 'לבירור מחיר ותיאום הדגמה של המכשיר, התקשרו אלינו: 04-884-8080.',
		'en' => 'For a price quote or a demonstration of this device, call us at 04-884-8080.',
	);
	return '<p class="sara-quote-note"><strong>' . esc_html( $notes[ $lang ] ) . '</strong></p>';
}

function sara_imp_use_language( string $slug ): void {
	$lang = PLL()->model->languages->get( $slug );
	if ( ! $lang instanceof PLL_Language ) {
		WP_CLI::error( 'Unknown Polylang language: ' . $slug );
	}
	PLL()->pref_lang = $lang;
	PLL()->curlang   = null;
}

function sara_imp_reset_language(): void {
	$pll              = PLL();
	$pll->curlang     = null;
	$pll->filter_lang = null;
	$default          = $pll->model->languages->get_default();
	$pll->pref_lang   = $default instanceof PLL_Language ? $default : null;
}

function sara_imp_find_term( string $taxonomy, string $slug ): ?WP_Term {
	$terms = get_terms( array( 'taxonomy' => $taxonomy, 'slug' => $slug, 'hide_empty' => false, 'number' => 1, 'lang' => '' ) );
	return ( is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ) ? $terms[0] : null;
}

/** Creates or updates one product_cat term in one language. */
function sara_imp_term( string $lang, string $slug, string $name, int $order, string $icon ): int {
	sara_imp_use_language( $lang );
	$term = sara_imp_find_term( 'product_cat', $slug );
	if ( $term instanceof WP_Term ) {
		if ( $term->name !== $name ) {
			$r = wp_update_term( $term->term_id, 'product_cat', array( 'name' => $name, 'slug' => $slug ) );
			if ( is_wp_error( $r ) ) {
				WP_CLI::error( 'Category ' . $slug . ': ' . $r->get_error_message() );
			}
		}
		$id = (int) $term->term_id;
		if ( pll_get_term_language( $id ) !== $lang ) {
			pll_set_term_language( $id, $lang );
		}
	} else {
		$r = pll_insert_term( $name, 'product_cat', $lang, array( 'slug' => $slug, 'parent' => 0 ) );
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( 'Category ' . $slug . ': ' . $r->get_error_message() );
		}
		$id = (int) $r['term_id'];
	}
	update_term_meta( $id, 'sara_icon', $icon );
	update_term_meta( $id, 'order', $order );
	return $id;
}

/** Downloads an image once and returns its attachment ID (0 on failure, with a warning). */
function sara_imp_image( string $url, string $title ): int {
	static $done = array();
	if ( '' === $url ) {
		return 0;
	}
	if ( isset( $done[ $url ] ) ) {
		return $done[ $url ];
	}
	$found = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'inherit',
			'meta_key'         => '_sara_import_src', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'       => $url, // phpcs:ignore WordPress.DB.SlowDBQuery
			'numberposts'      => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
			'lang'             => '',
		)
	);
	if ( $found && is_readable( (string) get_attached_file( (int) $found[0] ) ) ) {
		return $done[ $url ] = (int) $found[0];
	}
	$tmp = download_url( $url, 60 );
	if ( is_wp_error( $tmp ) ) {
		WP_CLI::warning( 'Image ' . $url . ': ' . $tmp->get_error_message() );
		return $done[ $url ] = 0;
	}
	$name = sanitize_file_name( rawurldecode( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
	if ( ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $name ) ) {
		$name .= '.jpg';
	}
	$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), 0, $title );
	if ( is_wp_error( $id ) ) {
		wp_delete_file( $tmp );
		WP_CLI::warning( 'Image ' . $url . ': ' . $id->get_error_message() );
		return $done[ $url ] = 0;
	}
	update_post_meta( (int) $id, '_sara_import_src', $url );
	update_post_meta( (int) $id, '_wp_attachment_image_alt', $title );
	return $done[ $url ] = (int) $id;
}

/** Rewrites the src of images inside a description to copies on this site. */
function sara_imp_description_images( string $html, string $title ): string {
	return (string) preg_replace_callback(
		'/(<img\b[^>]*\bsrc=")([^"]+)(")/i',
		static function ( $m ) use ( $title ) {
			$src = html_entity_decode( $m[2] );
			if ( 0 === strpos( $src, home_url() ) ) {
				return $m[0];
			}
			$id  = sara_imp_image( $src, $title );
			$url = $id ? (string) wp_get_attachment_url( $id ) : '';
			return $url ? $m[1] . esc_url( $url ) . $m[3] : '';
		},
		$html
	);
}

/** Global pa_size term IDs by size name, created when missing. */
function sara_imp_size_term( string $size ): int {
	$slug = sanitize_title( $size );
	$term = sara_imp_find_term( 'pa_size', $slug );
	if ( $term instanceof WP_Term ) {
		$id = (int) $term->term_id;
	} else {
		$r = wp_insert_term( $size, 'pa_size', array( 'slug' => $slug ) );
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( 'pa_size ' . $size . ': ' . $r->get_error_message() );
		}
		$id = (int) $r['term_id'];
	}
	// Sizes sort from small to large everywhere (term meta "order", as the seed sets it).
	$order = array( 'XXS', 'XS', 'S', 'S/M', 'M', 'M/L', 'L', 'L/XL', 'XL', 'XXL', '2XL', 'XXXL', '3XL', '4XL', '5XL', 'ONE SIZE' );
	$rank  = array_search( strtoupper( $size ), $order, true );
	update_term_meta( $id, 'order', false !== $rank ? (int) $rank : 100 + (int) round( (float) $size * 10 ) );
	return $id;
}

function sara_imp_find_product( string $key, string $lang ): int {
	$ids = get_posts(
		array(
			'post_type'        => 'product',
			'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
			'meta_key'         => '_sara_import_key', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'       => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
			'lang'             => $lang,
			'numberposts'      => 1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/** Variation key that does not depend on the language, for example "size=m|side=R". */
function sara_imp_var_key( array $attrs ): string {
	ksort( $attrs );
	$parts = array();
	foreach ( $attrs as $k => $v ) {
		$parts[] = $k . '=' . ( 'size' === $k ? sanitize_title( (string) $v ) : (string) $v );
	}
	return implode( '|', $parts );
}

/**
 * WooCommerce attributes of one language version, and per variation key the variation attribute values.
 *
 * @return array{0: WC_Product_Attribute[], 1: array<string, array<string, string>>}
 */
function sara_imp_attributes( array $p, string $lang ): array {
	$labels     = sara_imp_attr_labels();
	$attributes = array();
	$position   = 0;
	foreach ( (array) $p['attributes'] as $a ) {
		$attribute = new WC_Product_Attribute();
		if ( 'size' === $a['kind'] ) {
			$attribute->set_id( (int) wc_attribute_taxonomy_id_by_name( 'pa_size' ) );
			$attribute->set_name( 'pa_size' );
			$attribute->set_options( array_map( 'sara_imp_size_term', array_map( 'strval', $a['values'] ) ) );
		} else {
			$l = $labels[ $a['kind'] ] ?? null;
			if ( ! $l ) {
				WP_CLI::error( 'Unknown attribute kind ' . $a['kind'] . ' in ' . $p['key'] );
			}
			$attribute->set_id( 0 );
			$attribute->set_name( $l['name'][ $lang ] );
			$attribute->set_options( array_map( static fn( $v ) => $l['values'][ $v ][ $lang ], $a['values'] ) );
		}
		$attribute->set_position( $position++ );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$attributes[] = $attribute;
	}
	$var_attrs = array();
	foreach ( (array) $p['variations'] as $v ) {
		$values = array();
		foreach ( $v['attrs'] as $kind => $value ) {
			if ( 'size' === $kind ) {
				$values['pa_size'] = sanitize_title( (string) $value );
			} else {
				$l = $labels[ $kind ];
				$values[ sanitize_title( $l['name'][ $lang ] ) ] = $l['values'][ $value ][ $lang ];
			}
		}
		$var_attrs[ sara_imp_var_key( $v['attrs'] ) ] = $values;
	}
	return array( $attributes, $var_attrs );
}

function sara_imp_price( $v ): string {
	return ( null === $v || '' === $v || 0.0 === (float) $v ) ? '' : wc_format_decimal( (string) $v );
}

/** Creates or updates one language version of a product. */
function sara_imp_product( array $p, string $lang, int $order, array $cat_ids, array $image_ids ): WC_Product {
	sara_imp_use_language( $lang );
	$variable = 'variable' === $p['type'];
	$id       = sara_imp_find_product( $p['key'], $lang );
	$product  = $id ? wc_get_product( $id ) : ( $variable ? new WC_Product_Variable() : new WC_Product_Simple() );
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) !== $variable ) {
		WP_CLI::error( 'Product ' . $p['key'] . ' (' . $lang . ') exists with another type.' );
	}
	$t           = $p[ $lang ];
	$description = sara_imp_description_images( (string) $t['description'], (string) $t['name'] );
	$priceless   = ! $variable && '' === sara_imp_price( $p['regular'] ?? null );
	if ( $priceless ) {
		$description .= sara_imp_quote_note( $lang );
	}
	if ( ! $product->get_id() ) {
		$product->set_slug( sanitize_title( (string) $t['name'] ) );
	}
	$product->set_name( (string) $t['name'] );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'visible' );
	$product->set_short_description( (string) $t['short'] );
	$product->set_description( $description );
	$product->set_menu_order( $order );
	$product->set_featured( ! empty( $p['featured'] ) );
	$product->set_reviews_allowed( false );
	$product->set_category_ids( $cat_ids );
	$product->set_image_id( $image_ids[0] ?? 0 );
	$product->set_gallery_image_ids( array_slice( $image_ids, 1 ) );
	$product->set_tax_status( 'taxable' );
	$product->set_manage_stock( false );
	if ( $variable ) {
		list( $attributes ) = sara_imp_attributes( $p, $lang );
		$product->set_attributes( $attributes );
		$product->set_default_attributes( array() );
	} else {
		$product->set_regular_price( sara_imp_price( $p['regular'] ?? null ) );
		$product->set_sale_price( sara_imp_price( $p['sale'] ?? null ) );
		$product->set_stock_status( ! empty( $p['inStock'] ) ? 'instock' : 'outofstock' );
	}
	$product->update_meta_data( '_sara_import_key', $p['key'] );
	$product->save();
	if ( pll_get_post_language( $product->get_id() ) !== $lang ) {
		pll_set_post_language( $product->get_id(), $lang );
	}
	return $product;
}

/** Variations of one language version. Returns variation key => variation ID. */
function sara_imp_variations( WC_Product_Variable $parent, array $p, string $lang, array $ar_ids ): array {
	sara_imp_use_language( $lang );
	list( , $var_attrs ) = sara_imp_attributes( $p, $lang );
	$existing = array();
	foreach ( $parent->get_children() as $child_id ) {
		$k = (string) get_post_meta( $child_id, '_sara_import_var', true );
		if ( '' !== $k ) {
			$existing[ $k ] = (int) $child_id;
		}
	}
	$ids      = array();
	$position = 0;
	foreach ( (array) $p['variations'] as $v ) {
		$key       = sara_imp_var_key( $v['attrs'] );
		$variation = isset( $existing[ $key ] ) ? wc_get_product( $existing[ $key ] ) : new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( $var_attrs[ $key ] );
		$variation->set_status( 'publish' );
		$variation->set_menu_order( $position++ );
		$variation->set_regular_price( sara_imp_price( $v['regular'] ?? null ) );
		$variation->set_sale_price( sara_imp_price( $v['sale'] ?? null ) );
		$variation->set_manage_stock( false );
		$variation->set_stock_status( ! empty( $v['inStock'] ) ? 'instock' : 'outofstock' );
		if ( ! empty( $v['image'] ) ) {
			$variation->set_image_id( sara_imp_image( (string) $v['image'], (string) $p[ $lang ]['name'] ) );
		}
		$variation->update_meta_data( '_sara_import_var', $key );
		$variation->save();
		$vid     = $variation->get_id();
		$pointer = 'ar' === $lang ? $vid : (int) ( $ar_ids[ $key ] ?? 0 );
		if ( $pointer > 0 ) {
			update_post_meta( $vid, '_point_to_variation', $pointer );
		}
		if ( pll_get_post_language( $vid ) !== $lang ) {
			pll_set_post_language( $vid, $lang );
		}
		$ids[ $key ] = $vid;
	}
	foreach ( $existing as $k => $stale ) {
		if ( ! isset( $ids[ $k ] ) ) {
			wp_delete_post( $stale, true );
		}
	}
	WC_Product_Variable::sync( $parent->get_id() );
	return $ids;
}

/** Deletes the seed's demo products and their variations, then demo categories left empty. */
function sara_imp_remove_demo( array $keep_slugs ): void {
	$ids = get_posts(
		array(
			'post_type'        => 'product',
			'post_status'      => 'any',
			'meta_key'         => '_sara_seed_key', // phpcs:ignore WordPress.DB.SlowDBQuery
			'numberposts'      => -1,
			'fields'           => 'ids',
			'lang'             => '',
			'suppress_filters' => true,
		)
	);
	foreach ( $ids as $id ) {
		$product = wc_get_product( $id );
		if ( $product ) {
			foreach ( $product->get_children() as $child ) {
				wp_delete_post( $child, true );
			}
			$product->delete( true );
		}
	}
	WP_CLI::log( 'Removed ' . count( $ids ) . ' demo products.' );
	$default = (int) get_option( 'default_product_cat', 0 );
	$terms   = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'lang' => '' ) );
	$removed = 0;
	foreach ( (array) $terms as $term ) {
		$base = preg_replace( '/-(he|en)$/', '', $term->slug );
		if ( in_array( $base, $keep_slugs, true ) || (int) $term->term_id === $default || false !== strpos( $term->slug, 'uncategorized' ) ) {
			continue;
		}
		$count = (int) ( new WP_Query( array( 'post_type' => 'product', 'post_status' => 'any', 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'terms' => $term->term_id ) ), 'fields' => 'ids', 'posts_per_page' => 1, 'lang' => '' ) ) )->found_posts;
		if ( 0 === $count ) {
			wp_delete_term( $term->term_id, 'product_cat' );
			++$removed;
		}
	}
	WP_CLI::log( 'Removed ' . $removed . ' empty demo categories.' );
}

// ---------------------------------------------------------------------------------------------------------------

sara_imp_reset_language();
wp_defer_term_counting( true );

// Categories.
$sara_imp_cat_ids = array(); // source category ID => lang => term ID
foreach ( array_values( $sara_imp_catalog['categories'] ) as $sara_imp_i => $sara_imp_c ) {
	$ids = array();
	foreach ( SARA_IMP_LANGS as $lang ) {
		$slug         = 'ar' === $lang ? $sara_imp_c['slug'] : $sara_imp_c['slug'] . '-' . $lang;
		$ids[ $lang ] = sara_imp_term( $lang, $slug, (string) $sara_imp_c['name'][ $lang ], $sara_imp_i, (string) $sara_imp_c['icon'] );
	}
	pll_save_term_translations( $ids );
	$sara_imp_cat_ids[ (string) $sara_imp_c['srcId'] ] = $ids;
}
sara_imp_reset_language();
WP_CLI::log( 'Categories: ' . count( $sara_imp_cat_ids ) . '.' );

if ( in_array( 'remove-demo', $sara_imp_flags, true ) ) {
	sara_imp_remove_demo( array_column( $sara_imp_catalog['categories'], 'slug' ) );
}

// Products.
$sara_imp_done = 0;
$sara_imp_all  = array_values( $sara_imp_catalog['products'] );
$sara_imp_n    = $sara_imp_limit ? min( $sara_imp_limit, count( $sara_imp_all ) ) : count( $sara_imp_all );
foreach ( array_slice( $sara_imp_all, 0, $sara_imp_n ) as $sara_imp_i => $sara_imp_p ) {
	$images = array();
	foreach ( (array) $sara_imp_p['images'] as $url ) {
		$img = sara_imp_image( (string) $url, (string) $sara_imp_p['he']['name'] );
		if ( $img ) {
			$images[] = $img;
		}
	}
	$product_ids = array();
	$ar_var_ids  = array();
	foreach ( SARA_IMP_LANGS as $lang ) {
		$cats = array();
		foreach ( (array) $sara_imp_p['categories'] as $src ) {
			if ( isset( $sara_imp_cat_ids[ (string) $src ][ $lang ] ) ) {
				$cats[] = $sara_imp_cat_ids[ (string) $src ][ $lang ];
			}
		}
		$product = sara_imp_product( $sara_imp_p, $lang, $sara_imp_i, $cats, $images );
		if ( $product instanceof WC_Product_Variable ) {
			$vids = sara_imp_variations( $product, $sara_imp_p, $lang, $ar_var_ids );
			if ( 'ar' === $lang ) {
				$ar_var_ids = $vids;
			}
		}
		$product_ids[ $lang ] = $product->get_id();
	}
	pll_save_post_translations( $product_ids );
	sara_imp_reset_language();
	++$sara_imp_done;
	WP_CLI::log( sprintf( '[%d/%d] %s: ar %d, he %d, en %d, %d images', $sara_imp_done, $sara_imp_n, $sara_imp_p['key'], $product_ids['ar'], $product_ids['he'], $product_ids['en'], count( $images ) ) );
	if ( 0 === $sara_imp_done % 20 ) {
		wp_cache_flush();
	}
}

wp_defer_term_counting( false );
if ( function_exists( 'wc_delete_product_transients' ) ) {
	wc_delete_product_transients();
}
wc_update_product_lookup_tables_column( 'stock_status' );
WP_CLI::success( 'Imported ' . $sara_imp_done . ' products.' );
