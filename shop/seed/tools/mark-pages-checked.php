<?php
/**
 * shop/seed/tools/mark-pages-checked.php: marks woo-poly's WooCommerce page check as passed.
 *
 * Activating woo-poly-integration again resets its page check (wpi_wcpagecheck_passed), and until the check passes
 * it keeps showing its setup notice. This tool runs the seed's own check (cart, checkout, my account and shop exist
 * in Arabic, with a published translation in every language) and sets the flag only when it passes. It changes
 * nothing else, so unlike the seed runs it is safe on the live store.
 *
 * Usage:
 *   wp eval-file <repo>/shop/seed/tools/mark-pages-checked.php --user=<admin-login>
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once dirname( __DIR__ ) . '/lib/bootstrap.php';

sara_seed_assert_stack();
sara_seed_mark_pages_checked();
WP_CLI::success( 'woo-poly page check passed.' );
