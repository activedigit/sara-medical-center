<?php
/**
 * shop/seed/lib/pll.php: Polylang and woo-poly helpers shared by the seed runs.
 *
 * Based on S2 (Polylang 3.9.2 with woo-poly 1.7.1) and its 1.6.0 delta: the PHP 8.3 requirement applies only to
 * woo-poly 1.7 and later, and SetupPages (1.7.1) is used only when it exists.
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/** Language slugs in seed order. ar comes first: woo-poly treats the default language as the source. */
function sara_seed_langs(): array {
	return array( 'ar', 'he', 'en' );
}

/** Polylang language definitions (flags exist locally in polylang/vendor/wpsyntex/flags). */
function sara_seed_language_defs(): array {
	return array(
		'ar' => array( 'name' => 'العربية', 'slug' => 'ar', 'locale' => 'ar', 'rtl' => true, 'term_group' => 0, 'flag' => 'ar.lang' ),
		'he' => array( 'name' => 'עברית', 'slug' => 'he', 'locale' => 'he_IL', 'rtl' => true, 'term_group' => 1, 'flag' => 'il' ),
		'en' => array( 'name' => 'English', 'slug' => 'en', 'locale' => 'en_US', 'rtl' => false, 'term_group' => 2, 'flag' => 'us' ),
	);
}

/** woo-poly version string, or '' when unknown. */
function sara_seed_woopoly_version(): string {
	if ( class_exists( '\Hyyan\WPI\Plugin' ) && method_exists( '\Hyyan\WPI\Plugin', 'getVersion' ) ) {
		return (string) \Hyyan\WPI\Plugin::getVersion();
	}
	return '';
}

/** Stops the run unless Polylang (admin context), WooCommerce and woo-poly are loaded. */
function sara_seed_assert_stack(): void {
	if ( ! function_exists( 'PLL' ) || ! isset( $GLOBALS['polylang'] ) || ! ( $GLOBALS['polylang'] instanceof PLL_Admin_Base ) ) {
		WP_CLI::error( 'Polylang is not loaded in its admin (CLI) context. Never use --skip-plugins.' );
	}
	if ( ! class_exists( 'WooCommerce' ) ) {
		WP_CLI::error( 'WooCommerce is not active.' );
	}
	if ( ! class_exists( '\Hyyan\WPI\Plugin' ) ) {
		WP_CLI::error( 'woo-poly-integration is not active.' );
	}
	$version = sara_seed_woopoly_version();
	if ( '' !== $version && version_compare( $version, '1.7', '>=' ) && PHP_VERSION_ID < 80300 ) {
		WP_CLI::error( 'woo-poly-integration ' . $version . ' requires PHP 8.3. Run WP-CLI with the site PHP.' );
	}
}

/**
 * Clears any language leaked from the admin language filter of the --user account.
 * Assign the properties, never unset them: the CRUD handlers keep references to them.
 */
function sara_seed_reset_language_state(): void {
	$pll              = PLL();
	$pll->curlang     = null;
	$pll->filter_lang = null;
	$default          = $pll->model->languages->get_default();
	$pll->pref_lang   = $default instanceof PLL_Language ? $default : null;
}

/** Returns a language object or stops. */
function sara_seed_lang( string $slug ): PLL_Language {
	$lang = PLL()->model->languages->get( $slug );
	if ( ! $lang instanceof PLL_Language ) {
		WP_CLI::error( 'Unknown Polylang language: ' . $slug );
	}
	return $lang;
}

/** Makes new posts and terms default to $slug. Call before every insert or save. */
function sara_seed_use_language( string $slug ): void {
	PLL()->pref_lang = sara_seed_lang( $slug );
	PLL()->curlang   = null;
}

/** Finds a term by slug in all languages (Polylang ignores an empty lang). */
function sara_seed_find_term( string $taxonomy, string $slug ): ?WP_Term {
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'slug'       => $slug,
			'hide_empty' => false,
			'number'     => 1,
			'lang'       => '',
		)
	);
	return ( is_array( $terms ) && isset( $terms[0] ) && $terms[0] instanceof WP_Term ) ? $terms[0] : null;
}

/**
 * Writes string translations. $by_lang = array( 'he' => array( source => translation ), 'en' => ... ).
 * The source is the exact stored value (Arabic, the default language).
 *
 * @param array<string, array<string, string>> $by_lang Translations per language.
 * @return int Number of entries written.
 */
function sara_seed_string_translations( array $by_lang ): int {
	$count = 0;
	foreach ( $by_lang as $lang_slug => $pairs ) {
		$lang = sara_seed_lang( (string) $lang_slug );
		$mo   = new PLL_MO();
		$mo->import_from_db( $lang );
		foreach ( $pairs as $source => $translation ) {
			$source      = (string) $source;
			$translation = (string) $translation;
			if ( '' === $source || '' === $translation ) {
				WP_CLI::error( 'Empty string source or translation for ' . $lang_slug );
			}
			$mo->add_entry( $mo->make_entry( $source, $translation ) );
			++$count;
		}
		$mo->export_to_db( $lang );
	}
	return $count;
}

/** Target values of the polylang option (S2 section 3.2). */
function sara_seed_polylang_wanted(): array {
	return array(
		'force_lang'    => 1,
		'hide_default'  => false,
		'rewrite'       => true,
		'redirect_lang' => true,
		'browser'       => false,
		'media_support' => false,
		'post_types'    => array( 'product', 'product_variation', 'shop_order' ),
		'taxonomies'    => array( 'product_cat', 'product_tag' ),
		'sync'          => array( 'post_parent', 'menu_order', 'comment_status', '_thumbnail_id' ),
	);
}

/**
 * Differences between $opts (in-memory or database copy) and the target values.
 *
 * @param array<string, mixed> $opts Option values.
 * @return string[] Problems, empty when everything matches.
 */
function sara_seed_polylang_option_problems( array $opts ): array {
	$problems = array();
	foreach ( sara_seed_polylang_wanted() as $key => $want ) {
		$have = $opts[ $key ] ?? null;
		if ( is_array( $want ) ) {
			$list = is_array( $have ) ? array_values( array_unique( array_map( 'strval', $have ) ) ) : array();
			sort( $list );
			sort( $want );
			$ok = $list === $want;
		} elseif ( is_bool( $want ) ) {
			$ok = (bool) $have === $want;
		} else {
			$ok = (int) $have === $want;
		}
		if ( ! $ok ) {
			$problems[] = 'polylang[' . $key . '] is ' . wp_json_encode( $have ) . ', expected ' . wp_json_encode( $want );
		}
	}
	if ( 'ar' !== ( $opts['default_lang'] ?? '' ) ) {
		$problems[] = 'polylang[default_lang] must be ar.';
	}
	return $problems;
}

/** Stops unless $opts matches the target values. */
function sara_seed_assert_polylang_options( array $opts ): void {
	$problems = sara_seed_polylang_option_problems( $opts );
	if ( $problems ) {
		WP_CLI::error( implode( ' ', $problems ) );
	}
}

/** Rewrites the database copy when a raw write by woo-poly left it different from Polylang's memory. */
function sara_seed_reconcile_polylang_option(): void {
	$db  = get_option( 'polylang' );
	$mem = PLL()->model->options->get_all();
	if ( ! is_array( $db ) ) {
		WP_CLI::error( 'The polylang option is missing from the database.' );
	}
	$keys = array( 'post_types', 'taxonomies', 'sync', 'default_lang', 'force_lang', 'hide_default', 'rewrite', 'redirect_lang', 'browser', 'media_support' );
	foreach ( $keys as $key ) {
		if ( wp_json_encode( $db[ $key ] ?? null ) !== wp_json_encode( $mem[ $key ] ?? null ) ) {
			update_option( 'polylang', array_merge( $db, $mem ) );
			sara_seed_log( 'polylang option rewritten: the database differed from memory at ' . $key . '.' );
			return;
		}
	}
}

/**
 * Links posts as translations. Always pass ar, he and en.
 *
 * @param array<string, int> $ids  lang => post ID.
 * @param string             $what Label for errors.
 */
function sara_seed_link_posts( array $ids, string $what ): void {
	$group = pll_save_post_translations( $ids );
	if ( ! is_array( $group ) || 3 !== count( $group ) ) {
		WP_CLI::error( $what . ' did not link in three languages.' );
	}
}

/**
 * Links terms as translations. Always pass ar, he and en.
 *
 * @param array<string, int> $ids  lang => term ID.
 * @param string             $what Label for errors.
 */
function sara_seed_link_terms( array $ids, string $what ): void {
	$group = pll_save_term_translations( $ids );
	if ( ! is_array( $group ) || 3 !== count( $group ) ) {
		WP_CLI::error( $what . ' did not link in three languages.' );
	}
}
