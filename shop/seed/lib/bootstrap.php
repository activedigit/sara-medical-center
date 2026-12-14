<?php
/**
 * shop/seed/lib/bootstrap.php: shared loading, logging and content helpers for the seed runs.
 *
 * The runs are executed with WP-CLI, each in its own process:
 *   wp eval-file shop/seed/run-1-languages.php --user=<admin-login>
 *   wp eval-file shop/seed/run-2-content.php --user=<admin-login> [skip-theme]
 *   wp eval-file shop/seed/run-3-verify.php --user=<admin-login>
 * Runs 1 and 2 write only to a local copy (sara_seed_assert_can_write()); run 3 reads and may run anywhere.
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! defined( 'SARA_SEED_DIR' ) ) {
	define( 'SARA_SEED_DIR', dirname( __DIR__ ) );
}

require_once __DIR__ . '/pll.php';
require_once __DIR__ . '/woo.php';
require_once __DIR__ . '/content.php';
require_once __DIR__ . '/verify.php';

/** Section header in the output. */
function sara_seed_step( string $message ): void {
	WP_CLI::log( '' );
	WP_CLI::log( '== ' . $message );
}

/** Progress line. */
function sara_seed_log( string $message ): void {
	WP_CLI::log( '   ' . $message );
}

/**
 * Counters for the final summary: created, updated and unchanged objects per kind.
 *
 * @param string|null $kind   Kind, for example 'product'. Null returns all counters.
 * @param string      $action created, updated or kept.
 * @return array<string, array<string, int>>
 */
function sara_seed_tally( ?string $kind = null, string $action = 'kept' ): array {
	static $tally = array();
	if ( null !== $kind ) {
		$tally[ $kind ][ $action ] = ( $tally[ $kind ][ $action ] ?? 0 ) + 1;
	}
	return $tally;
}

/** Prints the counters collected with sara_seed_tally(). */
function sara_seed_print_tally(): void {
	$rows = array();
	foreach ( sara_seed_tally() as $kind => $actions ) {
		$rows[] = array(
			'kind'    => $kind,
			'created' => $actions['created'] ?? 0,
			'updated' => $actions['updated'] ?? 0,
			'kept'    => $actions['kept'] ?? 0,
			'trashed' => $actions['trashed'] ?? 0,
		);
	}
	if ( $rows ) {
		WP_CLI\Utils\format_items( 'table', $rows, array( 'kind', 'created', 'updated', 'kept', 'trashed' ) );
	}
}

/**
 * Reads a JSON file of shop/seed/content once.
 *
 * @param string $name File name without extension: catalog, pages or strings.
 * @return array<mixed>
 */
function sara_seed_content( string $name ): array {
	static $cache = array();
	if ( ! isset( $cache[ $name ] ) ) {
		$file = SARA_SEED_DIR . '/content/' . $name . '.json';
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( 'Missing ' . $file );
		}
		try {
			$data = json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
		} catch ( JsonException $e ) {
			WP_CLI::error( $name . '.json: ' . $e->getMessage() );
		}
		if ( ! is_array( $data ) ) {
			WP_CLI::error( $name . '.json must contain an object or an array.' );
		}
		$cache[ $name ] = $data;
	}
	return $cache[ $name ];
}

/** @return array<mixed> */
function sara_seed_catalog(): array {
	return sara_seed_content( 'catalog' );
}

/** @return array<mixed> */
function sara_seed_strings(): array {
	return sara_seed_content( 'strings' );
}

/** @return array<string, array<mixed>> pages.json keyed by page key. */
function sara_seed_pages(): array {
	$out = array();
	foreach ( sara_seed_content( 'pages' ) as $page ) {
		$out[ (string) $page['key'] ] = $page;
	}
	return $out;
}

/**
 * A text of strings.json by dotted path, for example 'cod.title'. Returns array( ar, he, en ) or a scalar.
 *
 * @param string $path Dotted path.
 * @return mixed
 */
function sara_seed_string( string $path ) {
	$node = sara_seed_strings();
	foreach ( explode( '.', $path ) as $part ) {
		if ( ! is_array( $node ) || ! array_key_exists( $part, $node ) ) {
			WP_CLI::error( 'strings.json has no ' . $path );
		}
		$node = $node[ $part ];
	}
	return $node;
}

/** Folder of the generated images, next to this library. */
function sara_seed_images_dir(): string {
	return SARA_SEED_DIR . '/images';
}

/**
 * True when a flag such as "skip-theme" was passed after the file name of wp eval-file.
 *
 * @param mixed  $args The $args variable of the eval-file scope.
 * @param string $flag Flag name.
 */
function sara_seed_has_flag( $args, string $flag ): bool {
	if ( ! is_array( $args ) ) {
		return false;
	}
	foreach ( $args as $arg ) {
		if ( is_string( $arg ) && ltrim( strtolower( $arg ), '-' ) === $flag ) {
			return true;
		}
	}
	return false;
}

/** Host of the store's home address, lowercase, without the brackets of an IPv6 address. */
function sara_seed_home_host(): string {
	$host = wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST );
	return is_string( $host ) ? strtolower( trim( $host, '[]' ) ) : '';
}

/**
 * True for a host on this machine: 127.0.0.1, localhost, ::1 or a name ending in .localhost or .test.
 *
 * @param string $host Host name.
 */
function sara_seed_is_local_host( string $host ): bool {
	$host = strtolower( trim( $host, '[]' ) );
	return in_array( $host, array( '127.0.0.1', 'localhost', '::1' ), true ) || (bool) preg_match( '/\.(localhost|test)$/', $host );
}

/** True when WordPress runs as a local or development environment (wp_get_environment_type()). */
function sara_seed_is_dev_environment(): bool {
	return in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
}

/**
 * Stops a writing script (run 1, run 2, clean-uploads with "delete") unless this is a local copy. Runs 1 and 2 reset
 * texts, prices and stock to seed/content and would overwrite a live store. A local copy has the environment type
 * local or development and a home address on this machine; the host check also catches a migrated wp-config.php
 * that still says local. The flag allow-production, passed after the file name, writes anyway.
 *
 * @param mixed  $args The $args variable of the eval-file scope.
 * @param string $why  Why the caller needs a local copy (one sentence).
 */
function sara_seed_assert_can_write( $args, string $why = 'The seed resets texts, prices and stock to seed/content, so it runs only on the local copy; on a server run only run-3-verify.php.' ): void {
	$env  = wp_get_environment_type();
	$host = sara_seed_home_host();
	if ( sara_seed_is_dev_environment() && sara_seed_is_local_host( $host ) ) {
		return;
	}
	if ( sara_seed_has_flag( $args, 'allow-production' ) ) {
		WP_CLI::warning( 'allow-production: writing to a store that is not a local copy (environment ' . $env . ', home ' . $host . ').' );
		return;
	}
	WP_CLI::error(
		'This store is not a local copy (environment ' . $env . ', home ' . ( '' !== $host ? $host : 'unknown' ) . '). '
		. $why . ' To write anyway, add allow-production after the file name.'
	);
}

/**
 * Business details from strings.json "business": the legal name per language and the registration number.
 *
 * @return array{name: array<string, string>, id: string}
 */
function sara_seed_business(): array {
	$data  = sara_seed_string( 'business' );
	$data  = is_array( $data ) ? $data : array();
	$names = array();
	foreach ( sara_seed_langs() as $lang ) {
		$names[ $lang ] = trim( (string) ( $data['name'][ $lang ] ?? '' ) );
	}
	return array(
		'name' => $names,
		'id'   => trim( (string) ( $data['id'] ?? '' ) ),
	);
}

/** Base address of the main site without a trailing slash: SARA_SITE_URL (sara-shop-core defines the default). */
function sara_seed_site_url(): string {
	return defined( 'SARA_SITE_URL' ) ? untrailingslashit( (string) SARA_SITE_URL ) : 'https://activedigit.github.io/sara-medical-center';
}

/**
 * Replaces the content placeholders of pages.json.
 *
 * {{BUSINESS_NAME|fallback}} and {{BUSINESS_ID|fallback}} become the business details of strings.json "business"
 * (the number with its label, business.idText); while a detail is empty the fallback, a bracketed placeholder such
 * as [Business name], stays in the page and run 3 reports it.
 *
 * @param string $text Page content.
 * @param string $lang Language of the page.
 */
function sara_seed_fill_placeholders( string $text, string $lang ): string {
	$text = strtr(
		$text,
		array(
			'{{SITE_URL}}'          => sara_seed_site_url(),
			'{{FLAT_RATE}}'         => (string) sara_seed_string( 'flatRate' ),
			'{{FREE_SHIPPING_MIN}}' => (string) sara_seed_string( 'freeShippingMin' ),
		)
	);
	$business = sara_seed_business();
	$filled   = preg_replace_callback(
		'/\{\{BUSINESS_(NAME|ID)\|([^{}]*)\}\}/',
		static function ( array $match ) use ( $business, $lang ): string {
			if ( 'NAME' === $match[1] ) {
				$name = $business['name'][ $lang ] ?? '';
				return '' !== $name ? esc_html( $name ) : $match[2];
			}
			if ( '' === $business['id'] ) {
				return $match[2];
			}
			return esc_html( str_replace( '{id}', $business['id'], (string) sara_seed_string( 'business.idText.' . $lang ) ) );
		},
		$text
	);
	return is_string( $filled ) ? $filled : $text;
}

/**
 * Placeholders that must be replaced before the store goes live: the fallbacks of the business tokens in
 * pages.json, for example [Business name].
 *
 * @return string[]
 */
function sara_seed_launch_placeholders(): array {
	$out = array();
	foreach ( sara_seed_pages() as $page ) {
		foreach ( (array) $page['content'] as $content ) {
			if ( preg_match_all( '/\{\{BUSINESS_(?:NAME|ID)\|([^{}]*)\}\}/', (string) $content, $matches ) ) {
				foreach ( $matches[1] as $fallback ) {
					if ( '' !== trim( $fallback ) ) {
						$out[ $fallback ] = true;
					}
				}
			}
		}
	}
	return array_keys( $out );
}

/**
 * Characters that must never appear in user-visible text (rule: no en or em dash).
 *
 * @param string $text Text to check.
 */
function sara_seed_has_bad_dash( string $text ): bool {
	return (bool) preg_match( '/\x{2013}|\x{2014}|&ndash;|&mdash;|&#8211;|&#8212;/u', $text );
}
