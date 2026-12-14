<?php
/**
 * Language helpers shared by the plugin and available to the theme.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Language slugs of the store, the same as the main site. Arabic is the default language.
 *
 * @return string[]
 */
function sara_shop_languages(): array {
	return array( 'ar', 'he', 'en' );
}

/**
 * True when $lang is one of the store languages.
 *
 * @param mixed $lang Value to check.
 */
function sara_shop_is_language( $lang ): bool {
	return is_string( $lang ) && in_array( $lang, sara_shop_languages(), true );
}

/**
 * Returns $lang when valid, otherwise the current Polylang language, otherwise Arabic.
 *
 * @param string $lang Optional language slug.
 */
function sara_shop_language( string $lang = '' ): string {
	if ( sara_shop_is_language( $lang ) ) {
		return $lang;
	}
	if ( function_exists( 'pll_current_language' ) ) {
		$current = pll_current_language( 'slug' );
		if ( sara_shop_is_language( $current ) ) {
			return $current;
		}
	}
	return 'ar';
}

/**
 * URL of a page of the main site: SARA_SITE_URL/{lang}/{path}.
 *
 * @param string $path Path inside the language, for example 'privacy/'. Empty for the language home.
 * @param string $lang Optional language slug; defaults to the current language.
 */
function sara_shop_site_url( string $path = '', string $lang = '' ): string {
	$base = untrailingslashit( (string) SARA_SITE_URL );
	return $base . '/' . sara_shop_language( $lang ) . '/' . ltrim( $path, '/' );
}

/**
 * ID of a published store policy page (terms, shipping or returns) in the given language.
 * The options sara_page_terms, sara_page_shipping and sara_page_returns hold the Arabic page IDs.
 *
 * @param string $key  terms, shipping or returns.
 * @param string $lang Optional language slug; defaults to the current language.
 * @return int 0 when the page is missing or not published.
 */
function sara_shop_page_id( string $key, string $lang = '' ): int {
	if ( ! in_array( $key, array( 'terms', 'shipping', 'returns' ), true ) ) {
		return 0;
	}
	$page_id = (int) get_option( 'sara_page_' . $key, 0 );
	if ( $page_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'pll_get_post' ) ) {
		$translated = (int) pll_get_post( $page_id, sara_shop_language( $lang ) );
		if ( $translated > 0 ) {
			$page_id = $translated;
		}
	}
	return 'publish' === get_post_status( $page_id ) ? $page_id : 0;
}

/**
 * Permalink of a store policy page (terms, shipping or returns) in the given language.
 *
 * @param string $key  terms, shipping or returns.
 * @param string $lang Optional language slug; defaults to the current language.
 * @return string Empty string when the page is missing.
 */
function sara_shop_page_url( string $key, string $lang = '' ): string {
	$page_id = sara_shop_page_id( $key, $lang );
	if ( $page_id < 1 ) {
		return '';
	}
	$url = get_permalink( $page_id );
	return is_string( $url ) ? $url : '';
}
