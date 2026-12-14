<?php
/**
 * shop/seed/run-1-languages.php: run 1 of 3.
 *
 * Languages, the store plugin, permalinks, the size attribute, woo-poly features, the polylang option and the
 * WooCommerce store settings (Israel, ILS, shipping, cash on delivery). Creates no posts and no terms: Polylang
 * loads its CRUD handlers and woo-poly its core only when languages exist at boot, so content waits for run 2,
 * which must start in a new process.
 *
 * Usage (WordPress root as the working directory, or through shop/scripts/seed.ps1):
 *   wp eval-file <repo>/shop/seed/run-1-languages.php --user=<admin-login>
 *
 * Safe to run again: every step looks the current value up first and changes only what differs. Writes only to a
 * local copy (see sara_seed_assert_can_write()).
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
WP_CLI::log( 'Sara shop seed, run 1 of 3 (languages and settings). woo-poly ' . sara_seed_woopoly_version() . ', PHP ' . PHP_VERSION . '.' );

// 1. Languages (S2 2.3). ar first: the first language becomes the default, and woo-poly treats it as the source.
sara_seed_step( 'Languages' );
$sara_languages = PLL()->model->languages;
foreach ( sara_seed_language_defs() as $sara_slug => $sara_def ) {
	$sara_existing = $sara_languages->get( $sara_slug );
	if ( ! $sara_existing instanceof PLL_Language ) {
		$sara_result = $sara_languages->add( $sara_def + array( 'no_default_cat' => true ) );
		if ( is_wp_error( $sara_result ) ) {
			WP_CLI::error( 'Language ' . $sara_slug . ': ' . $sara_result->get_error_message() );
		}
		sara_seed_tally( 'language', 'created' );
		sara_seed_log( 'Added language ' . $sara_slug . ' (' . $sara_def['locale'] . ').' );
		continue;
	}
	$sara_drift = $sara_existing->locale !== $sara_def['locale']
		|| (bool) $sara_existing->is_rtl !== $sara_def['rtl']
		|| (int) $sara_existing->term_group !== $sara_def['term_group']
		|| $sara_existing->name !== $sara_def['name'];
	if ( $sara_drift ) {
		$sara_result = $sara_languages->update( $sara_def + array( 'lang_id' => (int) $sara_existing->term_id ) );
		if ( is_wp_error( $sara_result ) ) {
			WP_CLI::error( 'Language ' . $sara_slug . ': ' . $sara_result->get_error_message() );
		}
		sara_seed_tally( 'language', 'updated' );
		sara_seed_log( 'Updated language ' . $sara_slug . '.' );
	} else {
		sara_seed_tally( 'language', 'kept' );
	}
}
$sara_default = $sara_languages->get_default();
if ( ! $sara_default instanceof PLL_Language || 'ar' !== $sara_default->slug ) {
	$sara_errors = $sara_languages->update_default( 'ar' );
	if ( $sara_errors->has_errors() ) {
		WP_CLI::error( 'Default language: ' . $sara_errors->get_error_message() );
	}
	sara_seed_log( 'Arabic is now the default language.' );
}
sara_seed_reset_language_state();

// 2. The store plugin (REST endpoint, WhatsApp button, checkout links, plain price ranges).
sara_seed_step( 'Store plugin' );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$sara_core = 'sara-shop-core/sara-shop-core.php';
if ( ! file_exists( WP_PLUGIN_DIR . '/' . $sara_core ) ) {
	WP_CLI::warning( 'Plugin sara-shop-core is not installed. The featured endpoint, the WhatsApp button and the store texts need it.' );
} elseif ( is_plugin_active( $sara_core ) ) {
	sara_seed_log( 'sara-shop-core is active.' );
} else {
	$sara_result = activate_plugin( $sara_core );
	if ( is_wp_error( $sara_result ) ) {
		WP_CLI::error( 'sara-shop-core: ' . $sara_result->get_error_message() );
	}
	sara_seed_log( 'Activated sara-shop-core.' );
}

// 3. Pretty permalinks: Polylang uses directory URLs (/ar/, /he/, /en/) only with a permalink structure.
sara_seed_step( 'Permalinks' );
if ( '/%postname%/' !== get_option( 'permalink_structure' ) ) {
	global $wp_rewrite;
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	sara_seed_tally( 'option', 'updated' );
	sara_seed_log( 'Permalink structure set to /%postname%/.' );
} else {
	sara_seed_tally( 'option', 'kept' );
}
// Latin bases in the key order of wc_get_permalink_structure(), so WooCommerce never rewrites them in Arabic.
sara_seed_option(
	'woocommerce_permalinks',
	array(
		'product_base'           => 'product',
		'category_base'          => 'product-category',
		'tag_base'               => 'product-tag',
		'attribute_base'         => '',
		'use_verbose_page_rules' => false,
	)
);

// 4. The global size attribute (pa_size). Created before the polylang option is saved (S2 3.4 and 4.4).
sara_seed_step( 'Size attribute' );
sara_seed_woo_size_attribute();

// 5. Stock management must be on before run 2 boots: woo-poly wires its stock sync at init (S2 pitfall 22).
sara_seed_option( 'woocommerce_manage_stock', 'yes' );

// 6. woo-poly features (S2 11.1), merged so unknown keys stay. Local number formats and the language pack
// downloader are off: Western digits everywhere, and the seed downloads nothing.
sara_seed_step( 'woo-poly features' );
$sara_features = get_option( 'wpi-features' );
sara_seed_option(
	'wpi-features',
	array_merge(
		is_array( $sara_features ) ? $sara_features : array(),
		array(
			'fields-locker'            => 'on',
			'emails'                   => 'on',
			'reports'                  => 'on',
			'coupons'                  => 'on',
			'stock'                    => 'on',
			'categories'               => 'on',
			'tags'                     => 'on',
			'attributes'               => 'on',
			'new-translation-defaults' => '1',
			'localenumbers'            => 'off',
			'importsync'               => 'on',
			'checkpages'               => 'off',
			'language-downloader'      => 'off',
		)
	)
);

// 7. The polylang option through Polylang's object, then reconcile the database copy (woo-poly writes it raw).
sara_seed_step( 'Polylang options' );
$sara_options = PLL()->model->options;
foreach ( sara_seed_polylang_wanted() as $sara_key => $sara_value ) {
	$sara_errors = $sara_options->set( $sara_key, $sara_value );
	if ( $sara_errors->has_errors() ) {
		WP_CLI::warning( 'polylang[' . $sara_key . ']: ' . $sara_errors->get_error_message() );
	}
}
sara_seed_assert_polylang_options( $sara_options->get_all() );
$sara_options->save();
sara_seed_reconcile_polylang_option();
sara_seed_assert_polylang_options( (array) get_option( 'polylang', array() ) );
PLL()->model->clean_languages_cache();
sara_seed_log( 'URLs /{lang}/ for every language (ar included), no browser detection, shared images.' );

// 8. WooCommerce: first-install follow-up, store settings, shipping and payment. Arabic texts are stored;
// Hebrew and English become string translations in run 2.
sara_seed_step( 'WooCommerce first install' );
sara_seed_woo_install_state();
sara_seed_step( 'WooCommerce store settings' );
sara_seed_woo_store_settings();
sara_seed_step( 'Shipping' );
sara_seed_woo_shipping();
sara_seed_step( 'Payment' );
sara_seed_woo_payments();

// Provisional flush: post types were registered at boot with the old bases. The final flush ends run 2.
flush_rewrite_rules( false );

sara_seed_step( 'Summary' );
sara_seed_print_tally();
WP_CLI::success( 'Run 1 done. Start run-2-content.php in a new process.' );
