<?php
/**
 * Router for PHP's built-in web server running WordPress (local development only).
 * Existing files are served as they are; every other URL goes to WordPress.
 */
$root = rtrim( $_SERVER['DOCUMENT_ROOT'], '/\\' );
$path = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
if ( '' === $path ) {
	$path = '/';
}

if ( preg_match( '#(^|/)(wp-config\.php|\.ht|\.git)#i', $path ) ) {
	http_response_code( 403 );
	return true;
}

$file = $root . $path;
if ( '/' !== $path && file_exists( $file ) ) {
	if ( ! is_dir( $file ) ) {
		return false;
	}
	if ( '/' !== substr( $path, -1 ) ) {
		$query = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_QUERY );
		header( 'Location: ' . $path . '/' . ( $query ? '?' . $query : '' ), true, 301 );
		return true;
	}
	if ( is_file( $file . 'index.php' ) ) {
		return false;
	}
}

$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['PHP_SELF']        = '/index.php';
chdir( $root );
require $root . '/index.php';
