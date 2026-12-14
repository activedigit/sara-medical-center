<?php
/**
 * Plugin Name: Sara shop local dev helpers
 * Description: Local development copy only. Sends all mail to Mailpit and enables pretty links on PHP's built-in server.
 *
 * Mailpit's SMTP port comes from the SARA_SMTP_PORT constant that shop/scripts/setup.ps1 writes to wp-config.php
 * (default 1025).
 *
 * The helpers switch themselves off unless WordPress runs as a local environment (WP_ENVIRONMENT_TYPE local) with a
 * home address on this machine (127.0.0.1, localhost or ::1). Migration tools rewrite the home address, so a copy
 * that reaches a server together with a "local" wp-config.php leaves the mail and the theme alone. Delete this file
 * on the server anyway (README, moving to production).
 */

defined( 'ABSPATH' ) || exit;

$sara_local_host = wp_parse_url( (string) get_option( 'home' ), PHP_URL_HOST );
$sara_local_host = is_string( $sara_local_host ) ? strtolower( trim( $sara_local_host, '[]' ) ) : '';
if ( 'local' !== wp_get_environment_type() || ! in_array( $sara_local_host, array( '127.0.0.1', 'localhost', '::1' ), true ) ) {
	unset( $sara_local_host );
	return;
}
unset( $sara_local_host );

add_filter( 'got_url_rewrite', '__return_true' );
add_action(
	'phpmailer_init',
	static function ( $mailer ) {
		$mailer->isSMTP();
		$mailer->Host        = '127.0.0.1';
		$mailer->Port        = defined( 'SARA_SMTP_PORT' ) ? (int) SARA_SMTP_PORT : 1025;
		$mailer->SMTPAuth    = false;
		$mailer->SMTPAutoTLS = false;
		$mailer->SMTPSecure  = '';
	}
);

/*
 * Theme preview for local development: render the sara-shop theme without activating it.
 * Send the header "X-Sara-Theme: sara-shop", or open any URL with ?sara_theme=sara-shop once
 * (a session cookie keeps it for the following requests; ?sara_theme=off clears it).
 */
( static function () {
	$requested = '';
	if ( isset( $_SERVER['HTTP_X_SARA_THEME'] ) ) {
		$requested = (string) $_SERVER['HTTP_X_SARA_THEME'];
	} elseif ( isset( $_GET['sara_theme'] ) ) {
		$requested = (string) $_GET['sara_theme'];
		if ( 'off' === $requested ) {
			setcookie( 'sara_theme', '', 1, '/' );
			return;
		}
		setcookie( 'sara_theme', $requested, 0, '/' );
	} elseif ( isset( $_COOKIE['sara_theme'] ) ) {
		$requested = (string) $_COOKIE['sara_theme'];
	}
	$requested = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $requested ) );
	if ( '' === $requested || ! is_file( WP_CONTENT_DIR . '/themes/' . $requested . '/style.css' ) ) {
		return;
	}
	$use = static function () use ( $requested ) {
		return $requested;
	};
	add_filter( 'pre_option_template', $use );
	add_filter( 'pre_option_stylesheet', $use );
} )();
