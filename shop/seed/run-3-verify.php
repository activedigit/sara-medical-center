<?php
/**
 * shop/seed/run-3-verify.php: run 3 of 3, read only.
 *
 * Checks languages, Polylang and woo-poly settings, pages, categories, products, variations, SKUs, images,
 * front pages, URLs, string translations, WooCommerce settings and dashes; prints the counts per language and
 * an ID fingerprint (equal fingerprints across runs mean nothing was added or replaced). Every failure is
 * listed before the command fails. Launch blockers (business placeholders on the pages, .test mailboxes) are
 * listed as warnings on a local copy (environment local or development) and fail anywhere else.
 *
 * Usage:
 *   wp eval-file <repo>/shop/seed/run-3-verify.php --user=<admin-login>
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once __DIR__ . '/lib/bootstrap.php';

sara_seed_assert_stack();
sara_seed_reset_language_state();
WP_CLI::log( 'Sara shop seed, run 3 of 3 (verification, read only).' );

$sara_warnings = array();
$sara_failures = sara_seed_verify( $sara_warnings );

sara_seed_step( 'Counts' );
sara_seed_print_counts();
sara_seed_log( 'Active theme: ' . get_stylesheet() . '. Store home: ' . pll_home_url( 'ar' ) );

if ( $sara_warnings ) {
	sara_seed_step( 'Before launch' );
	foreach ( $sara_warnings as $sara_warning ) {
		WP_CLI::warning( $sara_warning );
	}
	sara_seed_log( 'Warnings on this local copy (environment ' . wp_get_environment_type() . '); on a server they fail the check.' );
}

if ( $sara_failures ) {
	sara_seed_step( 'Failures' );
	foreach ( $sara_failures as $sara_failure ) {
		WP_CLI::warning( $sara_failure );
	}
	WP_CLI::error( count( $sara_failures ) . ' check(s) failed.' );
}
WP_CLI::success( 'All checks passed.' );
