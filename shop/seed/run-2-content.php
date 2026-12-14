<?php
/**
 * shop/seed/run-2-content.php: run 2 of 3.
 *
 * Images, pages (WooCommerce pages with the classic shortcodes, terms, shipping, returns, store home as the
 * static front page), categories, sizes, products with variations, string translations and the woo-poly page
 * check, in ar, he and en, linked as translations. Activates the sara-shop theme last.
 *
 * Usage (after run 1, in a new process):
 *   wp eval-file <repo>/shop/seed/run-2-content.php --user=<admin-login> [skip-theme]
 *
 * Safe to run again: objects are found again by stable keys (options, slugs, the _sara_seed_key and
 * _sara_seed_image meta) and only what differs from the content files is changed. Seeded texts, prices and
 * stock are reset to the content files; anything else stays. Writes only to a local copy (see
 * sara_seed_assert_can_write()).
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once __DIR__ . '/lib/bootstrap.php';

sara_seed_assert_can_write( $args ?? array() );
sara_seed_assert_stack();
sara_seed_reset_language_state();
$sara_skip_theme = sara_seed_has_flag( $args ?? array(), 'skip-theme' );
WP_CLI::log( 'Sara shop seed, run 2 of 3 (content).' . ( $sara_skip_theme ? ' Theme activation skipped.' : '' ) );

// 1. Preconditions (S2 5.3): run 1 must have prepared this process.
sara_seed_step( 'Preconditions' );
foreach ( sara_seed_langs() as $sara_slug ) {
	sara_seed_lang( $sara_slug );
}
$sara_default = PLL()->model->languages->get_default();
if ( ! $sara_default instanceof PLL_Language || 'ar' !== $sara_default->slug ) {
	WP_CLI::error( 'The default language must be ar. Run run-1-languages.php first.' );
}
if ( ! isset( PLL()->posts, PLL()->terms ) || ! PLL()->posts instanceof PLL_CRUD_Posts || ! PLL()->terms instanceof PLL_CRUD_Terms ) {
	WP_CLI::error( 'Polylang CRUD handlers are missing: the languages did not exist when this process started. Run run 2 in a new process after run 1.' );
}
if ( ! \Hyyan\WPI\Plugin::canActivate() ) {
	WP_CLI::error( 'woo-poly core is not registered.' );
}
foreach ( array( 'product', 'product_variation' ) as $sara_type ) {
	if ( ! PLL()->model->is_translated_post_type( $sara_type ) ) {
		WP_CLI::error( $sara_type . ' is not translated. Run run-1-languages.php again.' );
	}
}
foreach ( array( 'product_cat', 'product_tag' ) as $sara_tax ) {
	if ( ! PLL()->model->is_translated_taxonomy( $sara_tax ) ) {
		WP_CLI::error( $sara_tax . ' is not translated. Run run-1-languages.php again.' );
	}
}
if ( ! taxonomy_exists( 'pa_size' ) || PLL()->model->is_translated_taxonomy( 'pa_size' ) ) {
	WP_CLI::error( 'pa_size must exist and must not be translated. Run run-1-languages.php again.' );
}
if ( 'yes' !== get_option( 'woocommerce_manage_stock' ) ) {
	WP_CLI::error( 'woocommerce_manage_stock must be yes before run 2 starts.' );
}
if ( ! is_array( get_option( 'wpi-metas-list' ) ) ) {
	WP_CLI::error( 'wpi-metas-list is missing: the woo-poly upgrade routine did not run.' );
}
sara_seed_assert_polylang_options( (array) get_option( 'polylang', array() ) );
sara_seed_log( 'Languages, Polylang, WooCommerce and woo-poly are ready.' );

// Re-runs must not pile up page revisions.
add_filter( 'wp_revisions_to_keep', '__return_zero', 99 );

// 2. Default language for every post and term created before the languages (WooCommerce pages, Uncategorized).
sara_seed_step( 'Content without a language' );
PLL()->model->set_language_in_mass();
sara_seed_reset_language_state();
sara_seed_trash_samples();

// 3. Images: one attachment per file, shared by all languages (Polylang media support is off).
sara_seed_step( 'Images' );
$sara_catalog = sara_seed_catalog();
$sara_images  = array( 'placeholder' => sara_seed_attachment( 'placeholder.webp', 'placeholder' ) );
foreach ( $sara_catalog['categories'] as $sara_c ) {
	$sara_images[ 'cat-' . $sara_c['slug'] ] = sara_seed_attachment( 'cat-' . $sara_c['slug'] . '.webp', 'cat-' . $sara_c['slug'] );
}
foreach ( $sara_catalog['products'] as $sara_p ) {
	$sara_images[ $sara_p['sku'] ] = sara_seed_attachment( strtolower( (string) $sara_p['sku'] ) . '.webp', (string) $sara_p['sku'] );
}
sara_seed_option( 'woocommerce_placeholder_image', $sara_images['placeholder'] );
sara_seed_log( count( $sara_images ) . ' images ready; the WooCommerce placeholder is the store placeholder.' );

// First live page among the IDs stored in these options.
$sara_page_from_options = static function ( array $options ): int {
	foreach ( $options as $option ) {
		$id = (int) get_option( $option );
		if ( $id > 0 && 'page' === get_post_type( $id ) && in_array( get_post_status( $id ), sara_seed_live_statuses(), true ) ) {
			return $id;
		}
	}
	return 0;
};

// 4. WooCommerce pages: Latin slugs ({slug}, {slug}-he, {slug}-en) and the classic shortcodes.
sara_seed_step( 'WooCommerce pages' );
foreach ( sara_seed_wc_page_defs() as $sara_type => $sara_def ) {
	$sara_slugs    = array();
	$sara_contents = array();
	foreach ( sara_seed_langs() as $sara_lang ) {
		$sara_slugs[ $sara_lang ]    = 'ar' === $sara_lang ? $sara_def['slug'] : $sara_def['slug'] . '-' . $sara_lang;
		$sara_contents[ $sara_lang ] = '' !== $sara_def['shortcode'] ? '<!-- wp:shortcode -->[' . $sara_def['shortcode'] . ']<!-- /wp:shortcode -->' : '';
	}
	$sara_ids = sara_seed_page_group( $sara_type, $sara_slugs, $sara_def['title'], $sara_contents, $sara_page_from_options( array( 'woocommerce_' . $sara_type . '_page_id' ) ) );
	sara_seed_option( 'woocommerce_' . $sara_type . '_page_id', $sara_ids['ar'] );
}

// 5. Content pages of pages.json: terms, returns, shipping and the store home.
sara_seed_step( 'Content pages' );
$sara_reuse_options = array(
	'terms'      => array( 'sara_page_terms', 'woocommerce_terms_page_id' ),
	'returns'    => array( 'sara_page_returns', 'woocommerce_refund_returns_page_id' ),
	'shipping'   => array( 'sara_page_shipping' ),
	'store-home' => 'page' === get_option( 'show_on_front' ) ? array( 'page_on_front' ) : array(),
);
$sara_page_ids      = array();
foreach ( sara_seed_pages() as $sara_key => $sara_page ) {
	if ( ! isset( $sara_reuse_options[ $sara_key ] ) ) {
		WP_CLI::error( 'pages.json has an unknown page key: ' . $sara_key );
	}
	$sara_contents = array();
	foreach ( sara_seed_langs() as $sara_lang ) {
		$sara_contents[ $sara_lang ] = sara_seed_fill_placeholders( (string) $sara_page['content'][ $sara_lang ], $sara_lang );
		if ( false !== strpos( $sara_contents[ $sara_lang ], '{{' ) ) {
			WP_CLI::error( 'pages.json ' . $sara_key . ' (' . $sara_lang . ') has an unknown placeholder.' );
		}
	}
	$sara_page_ids[ $sara_key ] = sara_seed_page_group( $sara_key, $sara_page['slug'], $sara_page['title'], $sara_contents, $sara_page_from_options( $sara_reuse_options[ $sara_key ] ) );
}
foreach ( array( 'terms', 'returns', 'shipping', 'store-home' ) as $sara_key ) {
	if ( empty( $sara_page_ids[ $sara_key ]['ar'] ) ) {
		WP_CLI::error( 'pages.json has no ' . $sara_key . ' page.' );
	}
}
sara_seed_option( 'sara_page_terms', $sara_page_ids['terms']['ar'] );
sara_seed_option( 'sara_page_shipping', $sara_page_ids['shipping']['ar'] );
sara_seed_option( 'sara_page_returns', $sara_page_ids['returns']['ar'] );
sara_seed_option( 'woocommerce_terms_page_id', $sara_page_ids['terms']['ar'] );
sara_seed_option( 'woocommerce_refund_returns_page_id', $sara_page_ids['returns']['ar'] );
// Store home as the static front page: Polylang gives each language its translation at /{lang}/ (S2 8.2).
sara_seed_option( 'show_on_front', 'page' );
sara_seed_option( 'page_on_front', $sara_page_ids['store-home']['ar'] );
PLL()->model->clean_languages_cache();
sara_seed_reset_language_state();

// 6. Categories: the default category, then the catalog categories with icon, image and order.
sara_seed_step( 'Categories' );
$sara_default_cat = sara_seed_default_category();
sara_seed_log( sprintf( 'Default category: ar %d, he %d, en %d', $sara_default_cat['ar'], $sara_default_cat['he'], $sara_default_cat['en'] ) );
$sara_cat_ids = array();
foreach ( array_values( $sara_catalog['categories'] ) as $sara_index => $sara_c ) {
	$sara_cat_ids[ $sara_c['slug'] ] = sara_seed_category( $sara_c, (int) $sara_index, $sara_images[ 'cat-' . $sara_c['slug'] ] );
	sara_seed_log( sprintf( 'Category %s: ar %d, he %d, en %d', $sara_c['slug'], $sara_cat_ids[ $sara_c['slug'] ]['ar'], $sara_cat_ids[ $sara_c['slug'] ]['he'], $sara_cat_ids[ $sara_c['slug'] ]['en'] ) );
}

// 7. Sizes: pa_size terms without a language, shared by every product.
sara_seed_step( 'Sizes' );
$sara_size_ids = sara_seed_size_terms( sara_seed_catalog_sizes() );
sara_seed_log( 'Sizes: ' . implode( ', ', array_keys( $sara_size_ids ) ) );

// 8. Products: ar first (the source for woo-poly), then he and en; variations per language; link last.
sara_seed_step( 'Products' );
foreach ( array_values( $sara_catalog['products'] ) as $sara_index => $sara_p ) {
	// A catalog product found only in the trash is left alone: recreating it would leave a duplicate behind.
	$sara_trashed = sara_seed_trashed_product_langs( (string) $sara_p['sku'] );
	if ( $sara_trashed ) {
		WP_CLI::warning( sprintf( 'Product %s (%s) is in the trash and was skipped. Restore it or delete it permanently, then run again.', $sara_p['sku'], implode( ', ', $sara_trashed ) ) );
		continue;
	}
	$sara_product_ids = array();
	$sara_ar_var_ids  = array();
	foreach ( sara_seed_langs() as $sara_lang ) {
		$sara_cat     = (int) ( $sara_cat_ids[ $sara_p['category'] ][ $sara_lang ] ?? 0 );
		$sara_product = sara_seed_product_language( $sara_p, $sara_lang, (int) $sara_index, $sara_cat, $sara_size_ids, $sara_images[ $sara_p['sku'] ] );
		if ( $sara_product instanceof WC_Product_Variable ) {
			$sara_var_ids = sara_seed_variations( $sara_product, $sara_p, $sara_lang, $sara_ar_var_ids );
			if ( 'ar' === $sara_lang ) {
				$sara_ar_var_ids = $sara_var_ids;
			}
		}
		$sara_product_ids[ $sara_lang ] = $sara_product->get_id();
	}
	sara_seed_link_posts( $sara_product_ids, 'Product ' . $sara_p['sku'] );
	sara_seed_reset_language_state();
	sara_seed_log( sprintf( '%s (%s): ar %d, he %d, en %d', $sara_p['sku'], $sara_p['type'], $sara_product_ids['ar'], $sara_product_ids['he'], $sara_product_ids['en'] ) );
}

// 9. String translations, keyed by the exact stored Arabic text (S2 7.4).
sara_seed_step( 'String translations' );
$sara_by_lang = array(
	'he' => array(),
	'en' => array(),
);
foreach ( array_merge( sara_seed_woo_string_pairs(), sara_seed_plugin_string_pairs() ) as $sara_label => $sara_pair ) {
	foreach ( array( 'he', 'en' ) as $sara_lang ) {
		$sara_source = $sara_pair['source'];
		if ( isset( $sara_by_lang[ $sara_lang ][ $sara_source ] ) && $sara_by_lang[ $sara_lang ][ $sara_source ] !== $sara_pair[ $sara_lang ] ) {
			WP_CLI::error( 'Two texts share the Arabic source of "' . $sara_label . '" but differ in ' . $sara_lang . '.' );
		}
		$sara_by_lang[ $sara_lang ][ $sara_source ] = $sara_pair[ $sara_lang ];
	}
}
$sara_written = sara_seed_string_translations( $sara_by_lang );
sara_seed_log( $sara_written . ' translations written (' . count( $sara_by_lang['he'] ) . ' sources, he and en).' );

// 10. woo-poly's page check, done here because it only runs on admin screens (S2 delta 3).
sara_seed_step( 'woo-poly page check' );
sara_seed_mark_pages_checked();

// 11. Caches and rewrite rules with the final permalink bases and languages.
PLL()->model->clean_languages_cache();
flush_rewrite_rules( false );

// 12. Theme, last.
sara_seed_step( 'Theme' );
if ( $sara_skip_theme ) {
	sara_seed_log( 'Skipped (skip-theme). Active theme: ' . get_stylesheet() . '.' );
} else {
	$sara_theme = wp_get_theme( 'sara-shop' );
	if ( ! $sara_theme->exists() || $sara_theme->errors() ) {
		$sara_theme_error = $sara_theme->errors();
		WP_CLI::error( 'Theme sara-shop is missing or broken' . ( $sara_theme_error ? ': ' . $sara_theme_error->get_error_message() : '' ) . '. Install it, or run the seed with skip-theme. Everything else is seeded.' );
	}
	if ( 'sara-shop' === get_stylesheet() ) {
		sara_seed_log( 'sara-shop is already active.' );
	} else {
		switch_theme( 'sara-shop' );
		sara_seed_log( 'Activated sara-shop. Generate its image sizes: wp media regenerate --only-missing --yes' );
	}
}

sara_seed_step( 'Summary' );
sara_seed_print_tally();
sara_seed_print_counts();
WP_CLI::success( 'Run 2 done. Verify with run-3-verify.php.' );
