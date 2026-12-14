<?php
/**
 * shop/seed/tools/clean-uploads.php: lists, and with "delete" removes, seed image files no attachment uses.
 *
 * Restoring a database snapshot leaves the uploaded files behind, so the next seed uploads the images again
 * under new names (smc-kn-001-1.webp and so on). Run this after a restore and before seeding to keep the
 * uploads folder tidy. Without "delete" nothing is removed. For the local copy only: "delete" stops on any other
 * store (the same check as the seed runs, sara_seed_assert_can_write()).
 *
 * Only files in a year/month folder (2026/05/...) named like the seed images are touched: smc-<sku> for the
 * products of catalog.json, cat-<slug> for its categories and placeholder, with WordPress's numbering and size
 * suffixes. A file counts as used when an attachment refers to it: the attached file, the original before
 * scaling, each generated size and the originals the image editor keeps (_wp_attachment_backup_sizes).
 * Everything else in uploads is left alone.
 *
 * Usage:
 *   wp eval-file <repo>/shop/seed/tools/clean-uploads.php [delete] --user=<admin-login>
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once dirname( __DIR__ ) . '/lib/bootstrap.php';

$sara_delete = in_array( 'delete', $args ?? array(), true );
if ( $sara_delete ) {
	sara_seed_assert_can_write( $args ?? array(), 'The tool deletes files, so "delete" runs only on the local copy.' );
}
$sara_uploads = wp_get_upload_dir();
$sara_base    = untrailingslashit( wp_normalize_path( $sara_uploads['basedir'] ) );

// File name stems of the seed images, as run 2 uploads them.
$sara_stems = array( 'placeholder' );
foreach ( sara_seed_catalog()['categories'] as $sara_c ) {
	$sara_stems[] = 'cat-' . strtolower( (string) $sara_c['slug'] );
}
foreach ( sara_seed_catalog()['products'] as $sara_p ) {
	$sara_stems[] = strtolower( (string) $sara_p['sku'] );
}
$sara_pattern = '/^(' . implode( '|', array_map( static fn( $stem ) => preg_quote( $stem, '/' ), $sara_stems ) ) . ')(-\d+)?(-scaled)?(-\d+x\d+)?\.webp$/';

// Every file an attachment uses. Paths are relative to the uploads folder, lowercase.
global $wpdb;
$sara_used = array();
$sara_rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
	WHERE meta_key IN ('_wp_attached_file', '_wp_attachment_metadata', '_wp_attachment_backup_sizes')
	ORDER BY post_id"
);
$sara_dirs = array(); // Folder of each attachment, from _wp_attached_file.
foreach ( $sara_rows as $sara_row ) {
	if ( '_wp_attached_file' === $sara_row->meta_key ) {
		$sara_file = wp_normalize_path( (string) $sara_row->meta_value );
		$sara_dir  = dirname( $sara_file );

		$sara_dirs[ (int) $sara_row->post_id ]   = ( '.' === $sara_dir ) ? '' : $sara_dir . '/';
		$sara_used[ strtolower( $sara_file ) ] = true;
	}
}
foreach ( $sara_rows as $sara_row ) {
	if ( '_wp_attached_file' === $sara_row->meta_key ) {
		continue;
	}
	$sara_meta = maybe_unserialize( $sara_row->meta_value );
	if ( ! is_array( $sara_meta ) ) {
		continue;
	}
	if ( '_wp_attachment_backup_sizes' === $sara_row->meta_key ) {
		// Originals kept by the image editor ("Restore original image"): full-orig, thumbnail-orig and so on.
		$sara_dir = $sara_dirs[ (int) $sara_row->post_id ] ?? '';
		foreach ( $sara_meta as $sara_size ) {
			if ( is_array( $sara_size ) && ! empty( $sara_size['file'] ) && is_string( $sara_size['file'] ) ) {
				$sara_used[ strtolower( $sara_dir . wp_basename( $sara_size['file'] ) ) ] = true;
			}
		}
		continue;
	}
	if ( empty( $sara_meta['file'] ) || ! is_string( $sara_meta['file'] ) ) {
		continue;
	}
	$sara_file = wp_normalize_path( $sara_meta['file'] );
	$sara_dir  = dirname( $sara_file );
	$sara_dir  = ( '.' === $sara_dir ) ? '' : $sara_dir . '/';

	$sara_used[ strtolower( $sara_file ) ] = true;
	if ( ! empty( $sara_meta['original_image'] ) && is_string( $sara_meta['original_image'] ) ) {
		$sara_used[ strtolower( $sara_dir . $sara_meta['original_image'] ) ] = true;
	}
	$sara_sizes = ( isset( $sara_meta['sizes'] ) && is_array( $sara_meta['sizes'] ) ) ? $sara_meta['sizes'] : array();
	foreach ( $sara_sizes as $sara_size ) {
		if ( is_array( $sara_size ) && ! empty( $sara_size['file'] ) && is_string( $sara_size['file'] ) ) {
			$sara_used[ strtolower( $sara_dir . $sara_size['file'] ) ] = true;
		}
	}
}

$sara_unused = array();
$sara_in_use = 0;
if ( is_dir( $sara_base ) ) {
	$sara_files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $sara_base, FilesystemIterator::SKIP_DOTS )
	);
	foreach ( $sara_files as $sara_entry ) {
		if ( ! $sara_entry->isFile() || ! preg_match( $sara_pattern, $sara_entry->getFilename() ) ) {
			continue;
		}
		$sara_relative = ltrim( substr( wp_normalize_path( $sara_entry->getPathname() ), strlen( $sara_base ) ), '/' );
		if ( ! preg_match( '#^\d{4}/\d{2}/[^/]+$#', $sara_relative ) ) {
			continue; // Not a media library folder.
		}
		if ( isset( $sara_used[ strtolower( $sara_relative ) ] ) ) {
			++$sara_in_use;
			continue;
		}
		$sara_unused[] = $sara_relative;
	}
}
sort( $sara_unused );

$sara_failed = 0;
foreach ( $sara_unused as $sara_relative ) {
	if ( ! $sara_delete ) {
		WP_CLI::log( 'Unused: ' . $sara_relative );
		continue;
	}
	$sara_path = $sara_base . '/' . $sara_relative;
	wp_delete_file( $sara_path );
	if ( file_exists( $sara_path ) ) {
		++$sara_failed;
		WP_CLI::warning( 'Could not delete ' . $sara_relative );
	} else {
		WP_CLI::debug( 'Deleted ' . $sara_relative, 'sara-seed' );
	}
}

if ( $sara_delete ) {
	WP_CLI::success( sprintf( '%d unused seed image file(s) deleted, %d failed, %d in use kept.', count( $sara_unused ) - $sara_failed, $sara_failed, $sara_in_use ) );
} else {
	WP_CLI::success( sprintf( '%d unused seed image file(s) found, %d in use. Add "delete" to remove the unused ones.', count( $sara_unused ), $sara_in_use ) );
}
