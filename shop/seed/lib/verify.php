<?php
/**
 * shop/seed/lib/verify.php: read-only checks (run 3) and the WooCommerce page check (run 2).
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * woo-poly's page check, as woo-poly 1.6.0 runs it on admin screens (Plugin::wpi_ensure_woocommerce_pages_translated):
 * cart, checkout, myaccount and shop each need an ar page with a language and a published, linked page in every
 * language. On woo-poly 1.7.1 the SetupPages class answers the same question.
 *
 * @return string[] Problems, empty when the pages are ready.
 */
function sara_seed_wc_pages_problems(): array {
	$problems = array();
	foreach ( array( 'cart', 'checkout', 'myaccount', 'shop' ) as $type ) {
		$ar_id = (int) get_option( 'woocommerce_' . $type . '_page_id' );
		if ( $ar_id < 1 || ! get_post( $ar_id ) ) {
			$problems[] = $type . ' page is missing.';
			continue;
		}
		if ( 'ar' !== pll_get_post_language( $ar_id ) ) {
			$problems[] = $type . ' page ' . $ar_id . ' is not Arabic.';
		}
		foreach ( sara_seed_langs() as $lang ) {
			$id = (int) pll_get_post( $ar_id, $lang );
			if ( $id < 1 ) {
				$problems[] = $type . ' page has no ' . $lang . ' translation.';
			} elseif ( 'publish' !== get_post_status( $id ) ) {
				$problems[] = $type . ' page ' . $id . ' (' . $lang . ') is not published.';
			}
		}
	}
	if ( ! $problems && class_exists( '\Hyyan\WPI\Admin\SetupPages' ) && method_exists( '\Hyyan\WPI\Admin\SetupPages', 'isReady' ) ) {
		if ( ! \Hyyan\WPI\Admin\SetupPages::isReady() ) {
			$problems[] = 'woo-poly SetupPages::isReady() is false.';
		}
	}
	return $problems;
}

/** Sets woo-poly's page-check flag after our own check passes; stops otherwise. */
function sara_seed_mark_pages_checked(): void {
	$problems = sara_seed_wc_pages_problems();
	if ( $problems ) {
		WP_CLI::error( 'WooCommerce pages are not ready: ' . implode( ' ', $problems ) );
	}
	if ( '1' !== (string) get_option( 'wpi_wcpagecheck_passed' ) ) {
		update_option( 'wpi_wcpagecheck_passed', '1' );
	}
	sara_seed_log( 'woo-poly page check passed (wpi_wcpagecheck_passed = 1).' );
}

/**
 * IDs of published posts of a type in one language.
 *
 * @param string $post_type Post type.
 * @param string $lang      Language slug.
 * @return int[]
 */
function sara_seed_ids_in_language( string $post_type, string $lang ): array {
	return array_map(
		'intval',
		get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => 'publish',
				'lang'             => $lang,
				'numberposts'      => -1,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		)
	);
}

/**
 * Object counts per language and in total, plus a fingerprint of every seeded ID (equal fingerprints across runs
 * mean no object was added or replaced).
 *
 * @return array{rows: array<int, array<string, mixed>>, totals: array<string, int>, fingerprint: string}
 */
function sara_seed_counts(): array {
	global $wpdb;
	$rows = array();
	$all  = array();
	foreach ( sara_seed_langs() as $lang ) {
		$products   = sara_seed_ids_in_language( 'product', $lang );
		$variable   = 0;
		$featured   = 0;
		$variations = array();
		foreach ( $products as $id ) {
			$product = wc_get_product( $id );
			if ( $product instanceof WC_Product_Variable ) {
				++$variable;
				$variations = array_merge( $variations, array_map( 'intval', $product->get_children() ) );
			}
			if ( $product && $product->is_featured() ) {
				++$featured;
			}
		}
		$terms  = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'lang'       => $lang,
				'fields'     => 'ids',
			)
		);
		$terms  = is_array( $terms ) ? array_map( 'intval', $terms ) : array();
		$pages  = sara_seed_ids_in_language( 'page', $lang );
		$rows[] = array(
			'lang'       => $lang,
			'products'   => count( $products ),
			'variable'   => $variable,
			'simple'     => count( $products ) - $variable,
			'variations' => count( $variations ),
			'featured'   => $featured,
			'categories' => count( $terms ),
			'pages'      => count( $pages ),
		);
		$all = array_merge( $all, $products, $variations, $terms, $pages );
	}
	$attachments = array_map(
		'intval',
		$wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sara_seed_image' ORDER BY post_id" ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	);
	$sizes       = get_terms(
		array(
			'taxonomy'   => 'pa_size',
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	$sizes       = is_array( $sizes ) ? array_map( 'intval', $sizes ) : array();
	$methods     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_shipping_zone_methods" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$zones       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}woocommerce_shipping_zones" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$all         = array_merge( $all, $attachments, $sizes );
	sort( $all );
	return array(
		'rows'        => $rows,
		'totals'      => array(
			'attachments (seed images)' => count( $attachments ),
			'pa_size terms'             => count( $sizes ),
			'shipping zones'            => $zones,
			'shipping methods'          => $methods,
			'all posts'                 => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'all terms'                 => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->terms}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'all postmeta'              => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		),
		'fingerprint' => md5( implode( ',', $all ) ),
	);
}

/** Prints sara_seed_counts(). */
function sara_seed_print_counts(): void {
	$counts = sara_seed_counts();
	WP_CLI\Utils\format_items( 'table', $counts['rows'], array( 'lang', 'products', 'variable', 'simple', 'variations', 'featured', 'categories', 'pages' ) );
	foreach ( $counts['totals'] as $label => $value ) {
		WP_CLI::log( sprintf( '   %-26s %d', $label, $value ) );
	}
	WP_CLI::log( '   ID fingerprint             ' . $counts['fingerprint'] );
}

/**
 * Every check of the seeded state. Read only.
 *
 * Launch blockers that are expected on the local copy (business placeholders on the pages, .test mailboxes) are
 * warnings in a local or development environment and failures in any other environment.
 *
 * @param string[]|null $warnings Receives the warnings.
 * @return string[] Failures.
 */
function sara_seed_verify( ?array &$warnings = null ): array {
	global $wpdb;
	$f        = array();
	$warnings = array();
	$catalog  = sara_seed_catalog();
	$launch   = static function ( string $message ) use ( &$f, &$warnings ): void {
		if ( sara_seed_is_dev_environment() ) {
			$warnings[] = $message;
		} else {
			$f[] = $message;
		}
	};

	// Languages.
	$slugs = PLL()->model->languages->get_list( array( 'fields' => 'slug' ) );
	if ( sara_seed_langs() !== array_values( (array) $slugs ) ) {
		$f[] = 'Languages are ' . implode( ',', (array) $slugs ) . ', expected ar,he,en in this order.';
	}
	$default = PLL()->model->languages->get_default();
	if ( ! $default instanceof PLL_Language || 'ar' !== $default->slug ) {
		$f[] = 'The default language is not ar.';
	}
	foreach ( sara_seed_language_defs() as $slug => $def ) {
		$lang = PLL()->model->languages->get( $slug );
		if ( $lang instanceof PLL_Language && ( $lang->locale !== $def['locale'] || (bool) $lang->is_rtl !== $def['rtl'] ) ) {
			$f[] = 'Language ' . $slug . ' has locale ' . $lang->locale . ' and rtl ' . (int) $lang->is_rtl . '.';
		}
	}

	// Polylang option and translated types.
	$f = array_merge( $f, sara_seed_polylang_option_problems( (array) get_option( 'polylang', array() ) ) );
	foreach ( array( 'product', 'product_variation' ) as $type ) {
		if ( ! PLL()->model->is_translated_post_type( $type ) ) {
			$f[] = $type . ' is not translated.';
		}
	}
	foreach ( array( 'product_cat', 'product_tag' ) as $tax ) {
		if ( ! PLL()->model->is_translated_taxonomy( $tax ) ) {
			$f[] = $tax . ' is not translated.';
		}
	}
	if ( ! taxonomy_exists( 'pa_size' ) || PLL()->model->is_translated_taxonomy( 'pa_size' ) ) {
		$f[] = 'pa_size must exist and must not be translated.';
	}

	// woo-poly.
	if ( ! \Hyyan\WPI\Plugin::canActivate() ) {
		$f[] = 'woo-poly cannot activate.';
	}
	$f = array_merge( $f, sara_seed_wc_pages_problems() );
	if ( '1' !== (string) get_option( 'wpi_wcpagecheck_passed' ) ) {
		$f[] = 'wpi_wcpagecheck_passed is not 1.';
	}
	$features = (array) get_option( 'wpi-features', array() );
	foreach ( array( 'localenumbers' => 'off', 'language-downloader' => 'off', 'stock' => 'on', 'checkpages' => 'off' ) as $key => $want ) {
		if ( ( $features[ $key ] ?? '' ) !== $want ) {
			$f[] = 'wpi-features[' . $key . '] is not ' . $want . '.';
		}
	}
	if ( ! is_array( get_option( 'wpi-metas-list' ) ) ) {
		$f[] = 'wpi-metas-list is missing.';
	}

	// Counts per language.
	$expected = array(
		'products'   => count( $catalog['products'] ),
		'variable'   => count( array_filter( $catalog['products'], static fn( $p ) => 'variable' === $p['type'] ) ),
		'variations' => array_sum( array_map( static fn( $p ) => 'variable' === $p['type'] ? count( $p['sizes'] ) : 0, $catalog['products'] ) ),
		'featured'   => count( array_filter( $catalog['products'], static fn( $p ) => ! empty( $p['featured'] ) ) ),
		'categories' => count( $catalog['categories'] ) + 1,
		'pages'      => 8,
	);
	$expected['simple'] = $expected['products'] - $expected['variable'];
	foreach ( sara_seed_counts()['rows'] as $row ) {
		foreach ( $expected as $key => $want ) {
			if ( (int) $row[ $key ] !== $want ) {
				$f[] = $row['lang'] . ': ' . $row[ $key ] . ' ' . $key . ', expected ' . $want . '.';
			}
		}
	}

	// Categories.
	$cat_ids = array();
	foreach ( $catalog['categories'] as $c ) {
		$term = sara_seed_find_term( 'product_cat', (string) $c['slug'] );
		if ( ! $term instanceof WP_Term ) {
			$f[] = 'Category ' . $c['slug'] . ' is missing.';
			continue;
		}
		$group = pll_get_term_translations( $term->term_id );
		foreach ( sara_seed_langs() as $lang ) {
			$tid = (int) ( $group[ $lang ] ?? 0 );
			if ( $tid < 1 ) {
				$f[] = 'Category ' . $c['slug'] . ' has no ' . $lang . ' translation.';
				continue;
			}
			$t = get_term( $tid, 'product_cat' );
			if ( ! $t instanceof WP_Term || $t->name !== $c['name'][ $lang ] ) {
				$f[] = 'Category ' . $c['slug'] . ' (' . $lang . ') has the wrong name.';
			}
			if ( get_term_meta( $tid, 'sara_icon', true ) !== $c['icon'] ) {
				$f[] = 'Category ' . $c['slug'] . ' (' . $lang . ') has no sara_icon ' . $c['icon'] . '.';
			}
			if ( (int) get_term_meta( $tid, 'thumbnail_id', true ) < 1 ) {
				$f[] = 'Category ' . $c['slug'] . ' (' . $lang . ') has no image.';
			}
			$cat_ids[ $c['slug'] ][ $lang ] = $tid;
		}
	}

	// Products and variations.
	foreach ( $catalog['products'] as $index => $p ) {
		$sku   = (string) $p['sku'];
		$ids   = array();
		$image = null;
		foreach ( sara_seed_langs() as $lang ) {
			$id      = sara_seed_find_product( $sku, $lang );
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product instanceof WC_Product ) {
				$f[] = 'Product ' . $sku . ' (' . $lang . ') is missing.';
				continue;
			}
			$ids[ $lang ] = $id;
			$label        = $sku . ' (' . $lang . ')';
			if ( $product->get_name() !== $p['name'][ $lang ] ) {
				$f[] = $label . ': wrong name.';
			}
			if ( 'publish' !== $product->get_status() || 'visible' !== $product->get_catalog_visibility() ) {
				$f[] = $label . ': not published or not visible.';
			}
			if ( $product->get_sku( 'edit' ) !== $sku ) {
				$f[] = $label . ': SKU is ' . $product->get_sku( 'edit' ) . '.';
			}
			if ( $product->is_featured() !== ! empty( $p['featured'] ) ) {
				$f[] = $label . ': featured flag differs from the catalog.';
			}
			if ( (int) $product->get_menu_order() !== (int) $index ) {
				$f[] = $label . ': menu order ' . $product->get_menu_order() . ', expected ' . $index . '.';
			}
			$want_cat = (int) ( $cat_ids[ $p['category'] ][ $lang ] ?? 0 );
			if ( array( $want_cat ) !== array_map( 'intval', $product->get_category_ids() ) ) {
				$f[] = $label . ': category is not ' . $p['category'] . ' in ' . $lang . '.';
			}
			$image_id = (int) $product->get_image_id();
			if ( $image_id < 1 ) {
				$f[] = $label . ': no image.';
			} elseif ( null === $image ) {
				$image = $image_id;
			} elseif ( $image !== $image_id ) {
				$f[] = $label . ': image differs between languages.';
			}
			if ( ( 'variable' === $p['type'] ) !== $product->is_type( 'variable' ) ) {
				$f[] = $label . ': product type differs from the catalog.';
				continue;
			}
			$sale = isset( $p['salePrice'] ) ? (string) $p['salePrice'] : '';
			if ( $product instanceof WC_Product_Variable ) {
				if ( false === strpos( $product->get_description(), 'sara-size-guide' ) ) {
					$f[] = $label . ': size guide missing from the description.';
				}
				$children = array_map( 'intval', $product->get_children() );
				if ( count( $children ) !== count( $p['sizes'] ) ) {
					$f[] = $label . ': ' . count( $children ) . ' variations, expected ' . count( $p['sizes'] ) . '.';
				}
				foreach ( $children as $vid ) {
					$v    = wc_get_product( $vid );
					$size = (string) get_post_meta( $vid, 'attribute_pa_size', true );
					if ( ! $v instanceof WC_Product_Variation ) {
						$f[] = $label . ': child ' . $vid . ' is not a variation.';
						continue;
					}
					if ( pll_get_post_language( $vid ) !== $lang ) {
						$f[] = $label . ': variation ' . $vid . ' has language ' . (string) pll_get_post_language( $vid ) . '.';
					}
					if ( $v->get_regular_price( 'edit' ) !== (string) $p['price'] || $v->get_sale_price( 'edit' ) !== $sale ) {
						$f[] = $label . ': variation ' . $vid . ' prices differ from the catalog.';
					}
					if ( (int) $v->get_stock_quantity() !== (int) $p['stock'] || ! $v->get_manage_stock() ) {
						$f[] = $label . ': variation ' . $vid . ' stock differs from the catalog.';
					}
					if ( strtoupper( $v->get_sku( 'edit' ) ) !== strtoupper( $sku . '-' . $size ) ) {
						$f[] = $label . ': variation ' . $vid . ' SKU is ' . $v->get_sku( 'edit' ) . '.';
					}
					$pointer = (int) get_post_meta( $vid, '_point_to_variation', true );
					if ( 'ar' === $lang && $pointer !== $vid ) {
						$f[] = $label . ': ar variation ' . $vid . ' does not point to itself.';
					}
					if ( 'ar' !== $lang ) {
						$target = $pointer > 0 ? get_post( $pointer ) : null;
						if ( ! $target || 'ar' !== pll_get_post_language( $pointer ) || (string) get_post_meta( $pointer, 'attribute_pa_size', true ) !== $size
							|| (int) $target->post_parent !== (int) ( $ids['ar'] ?? 0 ) ) {
							$f[] = $label . ': variation ' . $vid . ' does not point to the ar variation of size ' . $size . '.';
						}
					}
				}
			} else {
				if ( $product->get_regular_price( 'edit' ) !== (string) $p['price'] || $product->get_sale_price( 'edit' ) !== $sale ) {
					$f[] = $label . ': prices differ from the catalog.';
				}
				if ( (int) $product->get_stock_quantity() !== (int) $p['stock'] || ! $product->get_manage_stock() ) {
					$f[] = $label . ': stock differs from the catalog.';
				}
			}
		}
		if ( 3 === count( $ids ) ) {
			$group = pll_get_post_translations( $ids['ar'] );
			foreach ( sara_seed_langs() as $lang ) {
				if ( (int) ( $group[ $lang ] ?? 0 ) !== $ids[ $lang ] ) {
					$f[] = 'Product ' . $sku . ' is not linked in ' . $lang . '.';
				}
			}
		}
	}

	// SKUs: unique within each language, products and variations together.
	foreach ( sara_seed_langs() as $lang ) {
		$lang_obj = PLL()->model->languages->get( $lang );
		if ( ! $lang_obj instanceof PLL_Language ) {
			continue; // Reported with the languages.
		}
		$tt_id = (int) $lang_obj->get_tax_prop( 'language', 'term_taxonomy_id' );
		$dups  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT pm.meta_value FROM {$wpdb->postmeta} pm
				JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID AND tr.term_taxonomy_id = %d
				WHERE pm.meta_key = '_sku' AND pm.meta_value <> '' AND p.post_type IN ('product','product_variation')
				AND p.post_status NOT IN ('trash','auto-draft')
				GROUP BY pm.meta_value HAVING COUNT(*) > 1",
				$tt_id
			)
		);
		foreach ( $dups as $dup ) {
			$f[] = 'SKU ' . $dup . ' appears more than once in ' . $lang . '.';
		}
		$markers = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT pm.meta_value FROM {$wpdb->postmeta} pm
				JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID AND tr.term_taxonomy_id = %d
				WHERE pm.meta_key = '_sara_seed_key' AND p.post_status NOT IN ('trash','auto-draft')
				GROUP BY pm.meta_value HAVING COUNT(*) > 1",
				$tt_id
			)
		);
		foreach ( $markers as $dup ) {
			$f[] = 'Catalog product ' . $dup . ' exists more than once in ' . $lang . '.';
		}
	}

	// Variable products keep their stock per size. With product-level Manage stock on, woo-poly's stock sync writes a
	// variation's stock status onto the translated parents and WooCommerce stops deriving it from the sizes.
	$managed = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT p.ID FROM {$wpdb->posts} p
		JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_manage_stock' AND pm.meta_value = 'yes'
		JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
		JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
		JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'variable'
		WHERE p.post_type = 'product' AND p.post_status NOT IN ('trash','auto-draft')
		ORDER BY p.ID"
	);
	foreach ( $managed as $id ) {
		$f[] = 'Variable product ' . $id . ' (' . (string) pll_get_post_language( (int) $id ) . ') has product-level Manage stock on; keep stock per size only.';
	}

	// Attachments: one per image file.
	$images = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_sara_seed_image' GROUP BY meta_value HAVING COUNT(*) > 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $images as $dup ) {
		$f[] = 'Image ' . $dup . ' was imported more than once.';
	}
	$expected_images = count( $catalog['products'] ) + count( $catalog['categories'] ) + 1;
	$image_count     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_sara_seed_image'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $image_count !== $expected_images ) {
		$f[] = $image_count . ' seed images, expected ' . $expected_images . '.';
	}
	$placeholder = (int) get_option( 'woocommerce_placeholder_image' );
	if ( 'placeholder.webp' !== get_post_meta( $placeholder, '_sara_seed_image', true ) ) {
		$f[] = 'woocommerce_placeholder_image is not the seed placeholder.';
	}

	// Pages and options. A needle is text the page must contain, per language.
	$pages  = sara_seed_pages();
	$groups = array();
	foreach ( sara_seed_wc_page_defs() as $type => $def ) {
		$groups[ $type ] = array(
			'option' => 'woocommerce_' . $type . '_page_id',
			'titles' => $def['title'],
			'needle' => array_fill_keys( sara_seed_langs(), '' !== $def['shortcode'] ? '[' . $def['shortcode'] . ']' : '' ),
			'hint'   => '',
		);
	}
	foreach ( array( 'terms' => 'sara_page_terms', 'shipping' => 'sara_page_shipping', 'returns' => 'sara_page_returns' ) as $key => $option ) {
		$groups[ $key ] = array(
			'option' => $option,
			'titles' => $pages[ $key ]['title'],
			'needle' => array_fill_keys( sara_seed_langs(), '' ),
			'hint'   => '',
		);
	}
	// The terms pages link to the privacy page of the main site. The link is stored at seed time from SARA_SITE_URL, so
	// after a migration it must be replaced in the content (README, migration).
	foreach ( sara_seed_langs() as $lang ) {
		$groups['terms']['needle'][ $lang ] = sara_seed_site_url() . '/' . $lang . '/privacy/';
	}
	$groups['terms']['hint'] = ' The stored links must match SARA_SITE_URL: run the search-replace step of the README migration.';
	$launch_placeholders     = sara_seed_launch_placeholders();
	foreach ( $groups as $key => $g ) {
		$ar_id = (int) get_option( $g['option'] );
		if ( $ar_id < 1 || 'ar' !== pll_get_post_language( $ar_id ) ) {
			$f[] = 'Option ' . $g['option'] . ' does not hold the Arabic ' . $key . ' page.';
			continue;
		}
		foreach ( sara_seed_langs() as $lang ) {
			$id   = (int) pll_get_post( $ar_id, $lang );
			$post = $id ? get_post( $id ) : null;
			if ( ! $post || 'publish' !== $post->post_status ) {
				$f[] = 'Page ' . $key . ' (' . $lang . ') is missing or not published.';
				continue;
			}
			if ( $post->post_title !== $g['titles'][ $lang ] ) {
				$f[] = 'Page ' . $key . ' (' . $lang . ') has the wrong title.';
			}
			$needle = $g['needle'][ $lang ];
			if ( '' !== $needle && false === strpos( $post->post_content, $needle ) ) {
				$f[] = 'Page ' . $key . ' (' . $lang . ') does not contain ' . $needle . '.' . $g['hint'];
			}
			if ( false !== strpos( $post->post_content, '{{' ) ) {
				$f[] = 'Page ' . $key . ' (' . $lang . ') has an unreplaced placeholder.';
			}
			$left = array_values( array_filter( $launch_placeholders, static fn( $text ) => false !== strpos( $post->post_content, $text ) ) );
			if ( $left ) {
				$launch( 'Page ' . $key . ' (' . $lang . ') still shows ' . implode( ' ', $left ) . '. Add the business name and number (README, client tasks).' );
			}
		}
	}
	if ( (int) get_option( 'woocommerce_terms_page_id' ) !== (int) get_option( 'sara_page_terms' ) ) {
		$f[] = 'woocommerce_terms_page_id is not the terms page.';
	}
	if ( (int) get_option( 'woocommerce_refund_returns_page_id' ) !== (int) get_option( 'sara_page_returns' ) ) {
		$f[] = 'woocommerce_refund_returns_page_id is not the returns page.';
	}

	// Front page per language and home URLs.
	$front = (int) get_option( 'page_on_front' );
	if ( 'page' !== get_option( 'show_on_front' ) || $front < 1 || 'ar' !== pll_get_post_language( $front ) ) {
		$f[] = 'The static front page is not the Arabic store home.';
	} else {
		foreach ( sara_seed_langs() as $lang ) {
			$lang_obj = PLL()->model->languages->get( $lang );
			$want     = (int) pll_get_post( $front, $lang );
			if ( ! $lang_obj instanceof PLL_Language || (int) $lang_obj->page_on_front !== $want || $want < 1 ) {
				$f[] = 'Front page of ' . $lang . ' is not the store home translation.';
			}
			if ( get_post_field( 'post_title', $want ) !== $pages['store-home']['title'][ $lang ] ) {
				$f[] = 'Store home (' . $lang . ') has the wrong title.';
			}
			$home = pll_home_url( $lang );
			if ( untrailingslashit( (string) get_option( 'home' ) ) . '/' . $lang . '/' !== $home ) {
				$f[] = 'Home URL of ' . $lang . ' is ' . $home . '.';
			}
		}
	}

	// Rewrite rules and permalinks.
	$rules     = (array) get_option( 'rewrite_rules', array() );
	$has_rules = false;
	foreach ( array_keys( $rules ) as $rule ) {
		if ( 0 === strpos( (string) $rule, '(ar|he|en)/' ) ) {
			$has_rules = true;
			break;
		}
	}
	if ( ! $has_rules ) {
		$f[] = 'Rewrite rules have no language prefix (ar|he|en)/.';
	}
	foreach ( sara_seed_langs() as $lang ) {
		$id = sara_seed_find_product( (string) $catalog['products'][0]['sku'], $lang );
		if ( $id && false === strpos( (string) get_permalink( $id ), '/' . $lang . '/product/' ) ) {
			$f[] = 'Product permalink of ' . $lang . ' is ' . get_permalink( $id ) . '.';
		}
	}

	// String translations (mismatching live values are collected, not fatal).
	$string_problems = array();
	$string_pairs    = array_merge( sara_seed_woo_string_pairs( $string_problems ), sara_seed_plugin_string_pairs() );
	$f               = array_merge( $f, $string_problems );
	foreach ( $string_pairs as $label => $pair ) {
		foreach ( array( 'he', 'en' ) as $lang ) {
			if ( pll_translate_string( $pair['source'], $lang ) !== $pair[ $lang ] ) {
				$f[] = 'String "' . $label . '" has no ' . $lang . ' translation.';
			}
		}
	}

	// Plugin texts still equal strings.json.
	if ( function_exists( 'sara_shop_string_defaults' ) ) {
		$defaults = sara_shop_string_defaults();
		foreach ( sara_shop_string_sources() as $key => $path ) {
			foreach ( sara_seed_langs() as $lang ) {
				if ( ( $defaults[ $key ][ $lang ] ?? null ) !== sara_seed_string( $path . '.' . $lang ) ) {
					$f[] = 'Plugin string ' . $key . ' (' . $lang . ') differs from strings.json ' . $path . '.';
				}
			}
		}
	} else {
		$f[] = 'sara-shop-core is not active.';
	}

	// Business details for the customer emails: run 1 stores strings.json "business" in the option sara_business.
	if ( get_option( 'sara_business' ) !== sara_seed_business() ) {
		$f[] = 'Option sara_business differs from strings.json business. Re-run run-1-languages.php.';
	}

	// WooCommerce settings.
	$want_options = array(
		'woocommerce_coming_soon'            => 'no',
		'woocommerce_currency'               => 'ILS',
		'woocommerce_currency_pos'           => 'right_space',
		'woocommerce_price_num_decimals'     => '0',
		'woocommerce_calc_taxes'             => 'no',
		'woocommerce_default_country'        => 'IL',
		'woocommerce_checkout_phone_field'   => 'required',
		'woocommerce_checkout_company_field' => 'hidden',
		'woocommerce_enable_coupons'         => 'no',
		'woocommerce_enable_shipping_calc'   => 'no',
		'woocommerce_demo_store'             => 'yes',
		'woocommerce_manage_stock'           => 'yes',
		'WPLANG'                             => 'ar',
	);
	foreach ( $want_options as $name => $want ) {
		if ( (string) get_option( $name ) !== $want ) {
			$f[] = 'Option ' . $name . ' is ' . wp_json_encode( get_option( $name ) ) . ', expected ' . $want . '.';
		}
	}
	$cod = (array) get_option( 'woocommerce_cod_settings', array() );
	if ( 'yes' !== ( $cod['enabled'] ?? '' ) ) {
		$f[] = 'Cash on delivery is not enabled.';
	}
	$methods = array();
	foreach ( WC_Shipping_Zones::get_zones( 'admin' ) as $data ) {
		$zone = new WC_Shipping_Zone( (int) $data['id'] );
		foreach ( $zone->get_shipping_methods( true, 'admin' ) as $method ) {
			$methods[ $method->id ] = (array) get_option( $method->get_instance_option_key(), array() );
		}
	}
	foreach ( sara_seed_shipping_method_ids() as $method_id ) {
		if ( ! isset( $methods[ $method_id ] ) ) {
			$f[] = 'Shipping method ' . $method_id . ' is missing or disabled.';
		}
	}
	if ( (string) ( $methods['flat_rate']['cost'] ?? '' ) !== (string) sara_seed_string( 'flatRate' ) ) {
		$f[] = 'Flat rate cost differs from strings.json.';
	}
	if ( (string) ( $methods['free_shipping']['min_amount'] ?? '' ) !== (string) sara_seed_string( 'freeShippingMin' ) || 'min_amount' !== ( $methods['free_shipping']['requires'] ?? '' ) ) {
		$f[] = 'Free shipping threshold differs from strings.json.';
	}
	$admin = get_user_by( 'login', 'sara-admin' );
	if ( $admin instanceof WP_User && 'he_IL' !== get_user_meta( $admin->ID, 'locale', true ) ) {
		$f[] = 'sara-admin does not use the Hebrew admin.';
	}

	// Mailboxes: the sender and contact address of the customer emails, the site admin, stock alerts and new orders
	// (that email goes to admin_email unless it has its own recipient).
	$new_order = (array) get_option( 'woocommerce_new_order_settings', array() );
	$mailboxes = array(
		'woocommerce_email_from_address'    => (string) get_option( 'woocommerce_email_from_address' ),
		'admin_email'                       => (string) get_option( 'admin_email' ),
		'woocommerce_stock_email_recipient' => (string) get_option( 'woocommerce_stock_email_recipient' ),
		'new order email recipient'         => '' !== trim( (string) ( $new_order['recipient'] ?? '' ) ) ? (string) $new_order['recipient'] : (string) get_option( 'admin_email' ),
	);
	foreach ( $mailboxes as $setting => $value ) {
		foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $address ) {
			if ( preg_match( '/\.test$/i', $address ) ) {
				$launch( 'Mailbox ' . $setting . ' is ' . $address . ', a .test address. Set the center\'s real mailbox (README, client tasks).' );
			}
		}
	}

	// No en or em dash in seeded, user-visible text.
	$texts = array();
	foreach ( sara_seed_langs() as $lang ) {
		foreach ( array_merge( sara_seed_ids_in_language( 'product', $lang ), sara_seed_ids_in_language( 'page', $lang ) ) as $id ) {
			$post                       = get_post( $id );
			$texts[ 'post ' . $id ]     = $post->post_title . ' ' . $post->post_excerpt . ' ' . $post->post_content;
		}
	}
	$terms = get_terms(
		array(
			'taxonomy'   => array( 'product_cat', 'pa_size' ),
			'hide_empty' => false,
			'lang'       => '',
		)
	);
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		$texts[ 'term ' . $term->term_id ] = $term->name . ' ' . $term->description;
	}
	foreach ( $string_pairs as $label => $pair ) {
		$texts[ 'string ' . $label ] = implode( ' ', $pair );
	}
	foreach ( $texts as $where => $text ) {
		if ( sara_seed_has_bad_dash( $text ) ) {
			$f[] = 'En or em dash in ' . $where . '.';
		}
	}

	return $f;
}
