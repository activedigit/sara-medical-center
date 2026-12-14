<?php
/**
 * shop/seed/lib/content.php: pages, images, categories, sizes, products and variations (run 2).
 *
 * Every object is found again by a stable key before anything is created: page options and slugs, term slugs,
 * the product meta _sara_seed_key (the catalog SKU) plus the language, the variation size, and the attachment meta
 * _sara_seed_image (the file name). Re-running converges to the same objects.
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/** Post statuses that count as existing content (not trash, not auto-draft). */
function sara_seed_live_statuses(): array {
	return array( 'publish', 'draft', 'pending', 'private', 'future' );
}

/**
 * WooCommerce page definitions with Latin slugs: woo-poly compares the shop page slug with the request path
 * (Pages::correctShopPage), so these pages avoid encoded slugs.
 *
 * @return array<string, array<string, mixed>>
 */
function sara_seed_wc_page_defs(): array {
	return array(
		'shop'      => array(
			'slug'      => 'shop',
			'shortcode' => '',
			'title'     => array( 'ar' => 'جميع المنتجات', 'he' => 'כל המוצרים', 'en' => 'All Products' ),
		),
		'cart'      => array(
			'slug'      => 'cart',
			'shortcode' => 'woocommerce_cart',
			'title'     => array( 'ar' => 'سلة التسوق', 'he' => 'סל הקניות', 'en' => 'Cart' ),
		),
		'checkout'  => array(
			'slug'      => 'checkout',
			'shortcode' => 'woocommerce_checkout',
			'title'     => array( 'ar' => 'إتمام الطلب', 'he' => 'קופה', 'en' => 'Checkout' ),
		),
		'myaccount' => array(
			'slug'      => 'my-account',
			'shortcode' => 'woocommerce_my_account',
			'title'     => array( 'ar' => 'حسابي', 'he' => 'החשבון שלי', 'en' => 'My Account' ),
		),
	);
}

/** Heading above the size guide that is appended to variable product descriptions. */
function sara_seed_size_guide_titles(): array {
	return array(
		'ar' => 'جدول المقاسات',
		'he' => 'טבלת מידות',
		'en' => 'Size guide',
	);
}

/**
 * Finds a post of a type by its (sanitized) slug in any live status and any language.
 *
 * @param string $post_type Post type.
 * @param string $slug      Slug as stored (already sanitized).
 */
function sara_seed_find_post_by_slug( string $post_type, string $slug ): int {
	$ids = get_posts(
		array(
			'post_type'        => $post_type,
			'name'             => $slug,
			'post_status'      => sara_seed_live_statuses(),
			'numberposts'      => 1,
			'fields'           => 'ids',
			'lang'             => '',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Imports one image of shop/seed/images as an attachment, or returns the attachment imported before.
 *
 * @param string $file  File name inside the images folder.
 * @param string $title Attachment title.
 */
function sara_seed_attachment( string $file, string $title ): int {
	static $done = array();
	if ( isset( $done[ $file ] ) ) {
		return $done[ $file ];
	}
	$existing = get_posts(
		array(
			'post_type'        => 'attachment',
			'post_status'      => 'inherit',
			'meta_key'         => '_sara_seed_image', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'       => $file, // phpcs:ignore WordPress.DB.SlowDBQuery
			'numberposts'      => 2,
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	if ( $existing ) {
		if ( count( $existing ) > 1 ) {
			WP_CLI::warning( 'More than one attachment for ' . $file . '; using ' . $existing[0] . '.' );
		}
		$id = (int) $existing[0];
		if ( is_readable( (string) get_attached_file( $id ) ) ) {
			sara_seed_tally( 'attachment', 'kept' );
			$done[ $file ] = $id;
			return $id;
		}
		WP_CLI::warning( 'Attachment ' . $id . ' lost its file; importing ' . $file . ' again.' );
		wp_delete_attachment( $id, true );
	}

	$path = sara_seed_images_dir() . '/' . $file;
	if ( ! is_readable( $path ) ) {
		WP_CLI::error( 'Missing image ' . $path . '. Run: node shop/seed/tools/make-images.mjs' );
	}
	$upload = wp_upload_bits( $file, null, (string) file_get_contents( $path ) );
	if ( ! empty( $upload['error'] ) ) {
		WP_CLI::error( 'Upload of ' . $file . ' failed: ' . $upload['error'] );
	}
	$filetype = wp_check_filetype( $upload['file'] );
	$id       = wp_insert_attachment(
		array(
			'post_title'     => $title,
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_mime_type' => (string) $filetype['type'],
		),
		$upload['file'],
		0,
		true
	);
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( 'Attachment ' . $file . ': ' . $id->get_error_message() );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	update_post_meta( $id, '_sara_seed_image', $file );
	sara_seed_tally( 'attachment', 'created' );
	$done[ $file ] = (int) $id;
	return (int) $id;
}

/**
 * Creates or updates one page in one language and returns its ID.
 *
 * @param string $lang     Language slug.
 * @param string $slug     Wanted slug (raw; sanitized here, so Arabic and Hebrew slugs work).
 * @param string $title    Title.
 * @param string $content  Content.
 * @param int    $reuse_id A known page to adopt when it is live and has no language or $lang.
 */
function sara_seed_page( string $lang, string $slug, string $title, string $content, int $reuse_id = 0 ): int {
	sara_seed_use_language( $lang );
	$slug    = sanitize_title( $slug );
	$post_id = 0;
	foreach ( array( $reuse_id, sara_seed_find_post_by_slug( 'page', $slug ) ) as $candidate_id ) {
		$candidate = $candidate_id > 0 ? get_post( $candidate_id ) : null;
		if ( $candidate instanceof WP_Post && 'page' === $candidate->post_type && in_array( $candidate->post_status, sara_seed_live_statuses(), true ) ) {
			$candidate_lang = pll_get_post_language( $candidate->ID );
			if ( ! $candidate_lang || $candidate_lang === $lang ) {
				$post_id = (int) $candidate->ID;
				break;
			}
		}
	}

	$postarr = array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'post_title'     => $title,
		'post_name'      => $slug,
		'post_content'   => $content,
		'post_parent'    => 0,
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
		// Leave the page template alone. Under a block theme WooCommerce reports "archive-product" for the shop
		// page, and wp_update_post() would send that back and fail with "Invalid page template".
		'page_template'  => '',
	);

	if ( $post_id > 0 ) {
		$post      = get_post( $post_id );
		$unchanged = $post->post_status === 'publish' && $post->post_title === $title && $post->post_name === $slug
			&& $post->post_content === $content && 'closed' === $post->comment_status && 0 === (int) $post->post_parent
			&& pll_get_post_language( $post_id ) === $lang;
		if ( $unchanged ) {
			sara_seed_tally( 'page', 'kept' );
			return $post_id;
		}
		$result = pll_update_post( $postarr + array( 'ID' => $post_id, 'lang' => $lang ) );
		sara_seed_tally( 'page', 'updated' );
	} else {
		$result = pll_insert_post( $postarr, $lang );
		sara_seed_tally( 'page', 'created' );
	}
	if ( is_wp_error( $result ) || ! $result ) {
		WP_CLI::error( 'Page ' . urldecode( $slug ) . ': ' . ( is_wp_error( $result ) ? $result->get_error_message() : 'not saved' ) );
	}
	$id = (int) $result;
	clean_post_cache( $id );
	if ( get_post_field( 'post_name', $id ) !== $slug ) {
		WP_CLI::error( 'Page ' . urldecode( $slug ) . ' was saved as ' . urldecode( (string) get_post_field( 'post_name', $id ) ) . '. Free the slug and re-run.' );
	}
	if ( pll_get_post_language( $id ) !== $lang ) {
		WP_CLI::error( 'Page ' . urldecode( $slug ) . ' has the wrong language.' );
	}
	return $id;
}

/**
 * Creates or updates the three language versions of a page and links them.
 *
 * @param string                $label    Label for messages.
 * @param array<string, string> $slugs    lang => slug.
 * @param array<string, string> $titles   lang => title.
 * @param array<string, string> $contents lang => content.
 * @param int                   $reuse_ar Known Arabic page (from an option) to adopt.
 * @return array<string, int> lang => page ID.
 */
function sara_seed_page_group( string $label, array $slugs, array $titles, array $contents, int $reuse_ar = 0 ): array {
	$ids = array();
	foreach ( sara_seed_langs() as $lang ) {
		$reuse = 0;
		if ( 'ar' === $lang ) {
			$reuse = $reuse_ar;
		} elseif ( isset( $ids['ar'] ) ) {
			$reuse = (int) pll_get_post( $ids['ar'], $lang );
		}
		$ids[ $lang ] = sara_seed_page( $lang, (string) $slugs[ $lang ], (string) $titles[ $lang ], (string) $contents[ $lang ], $reuse );
	}
	sara_seed_link_posts( $ids, 'Page group ' . $label );
	sara_seed_reset_language_state();
	sara_seed_log( sprintf( 'Page %s: ar %d, he %d, en %d', $label, $ids['ar'], $ids['he'], $ids['en'] ) );
	return $ids;
}

/**
 * Creates or updates one term in one language.
 *
 * @param string               $taxonomy Taxonomy.
 * @param string               $lang     Language slug.
 * @param string               $slug     Slug.
 * @param string               $name     Name.
 * @param array<string, mixed> $args     Extra wp_insert_term or wp_update_term arguments.
 */
function sara_seed_term( string $taxonomy, string $lang, string $slug, string $name, array $args = array() ): int {
	sara_seed_use_language( $lang );
	$term = sara_seed_find_term( $taxonomy, $slug );
	$args = array( 'slug' => $slug ) + $args;
	if ( $term instanceof WP_Term ) {
		$same = $term->name === $name && ( ! isset( $args['description'] ) || $term->description === $args['description'] )
			&& ( ! isset( $args['parent'] ) || (int) $term->parent === (int) $args['parent'] );
		if ( ! $same ) {
			$result = wp_update_term( $term->term_id, $taxonomy, $args + array( 'name' => $name ) );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $taxonomy . ' ' . $slug . ': ' . $result->get_error_message() );
			}
		}
		sara_seed_tally( $taxonomy, $same ? 'kept' : 'updated' );
		$term_id = (int) $term->term_id;
		if ( pll_get_term_language( $term_id ) !== $lang ) {
			pll_set_term_language( $term_id, $lang );
		}
	} else {
		$result = pll_insert_term( $name, $taxonomy, $lang, $args );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $taxonomy . ' ' . $slug . ': ' . $result->get_error_message() );
		}
		$term_id = (int) $result['term_id'];
		sara_seed_tally( $taxonomy, 'created' );
	}
	if ( pll_get_term_language( $term_id ) !== $lang ) {
		WP_CLI::error( $taxonomy . ' ' . $slug . ' has the wrong language.' );
	}
	return $term_id;
}

/**
 * The three language versions of one catalog category, linked, with icon, image and order.
 *
 * @param array<string, mixed> $c        Catalog category.
 * @param int                  $order    Position in the catalog.
 * @param int                  $image_id Category image attachment.
 * @return array<string, int> lang => term ID.
 */
function sara_seed_category( array $c, int $order, int $image_id ): array {
	$ids = array();
	foreach ( sara_seed_langs() as $lang ) {
		$slug    = 'ar' === $lang ? (string) $c['slug'] : $c['slug'] . '-' . $lang;
		$term_id = sara_seed_term(
			'product_cat',
			$lang,
			$slug,
			(string) $c['name'][ $lang ],
			array(
				'description' => (string) $c['description'][ $lang ],
				'parent'      => 0,
			)
		);
		update_term_meta( $term_id, 'sara_icon', (string) $c['icon'] );
		update_term_meta( $term_id, 'order', $order );
		update_term_meta( $term_id, 'thumbnail_id', $image_id );
		$ids[ $lang ] = $term_id;
	}
	sara_seed_link_terms( $ids, 'Category ' . $c['slug'] );
	sara_seed_reset_language_state();
	return $ids;
}

/**
 * WooCommerce's default product category, named and linked in the three languages (slug uncategorized).
 *
 * @return array<string, int> lang => term ID.
 */
function sara_seed_default_category(): array {
	$default = (int) get_option( 'default_product_cat', 0 );
	$term    = $default > 0 ? get_term( $default, 'product_cat' ) : null;
	$base    = $term instanceof WP_Term ? (string) $term->slug : 'uncategorized';
	$names   = array(
		'ar' => 'غير مصنّف',
		'he' => 'ללא קטגוריה',
		'en' => 'Uncategorized',
	);
	$ids     = array();
	foreach ( sara_seed_langs() as $lang ) {
		$ids[ $lang ] = sara_seed_term( 'product_cat', $lang, 'ar' === $lang ? $base : $base . '-' . $lang, $names[ $lang ], array( 'parent' => 0 ) );
		update_term_meta( $ids[ $lang ], 'order', 99 );
	}
	sara_seed_link_terms( $ids, 'Default category' );
	if ( $default !== $ids['ar'] ) {
		update_option( 'default_product_cat', $ids['ar'] );
	}
	sara_seed_reset_language_state();
	return $ids;
}

/**
 * Terms of pa_size (no language, shared by all products), ordered by the term meta "order".
 *
 * @param string[] $sizes Size names in order, for example S, M, L, XL.
 * @return array<string, int> size name => term ID.
 */
function sara_seed_size_terms( array $sizes ): array {
	$ids      = array();
	$position = 0;
	foreach ( $sizes as $size ) {
		$size = (string) $size;
		$slug = sanitize_title( $size );
		$term = sara_seed_find_term( 'pa_size', $slug );
		if ( $term instanceof WP_Term ) {
			$term_id = (int) $term->term_id;
			sara_seed_tally( 'pa_size', 'kept' );
		} else {
			$result = wp_insert_term( $size, 'pa_size', array( 'slug' => $slug ) );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( 'pa_size ' . $size . ': ' . $result->get_error_message() );
			}
			$term_id = (int) $result['term_id'];
			sara_seed_tally( 'pa_size', 'created' );
		}
		update_term_meta( $term_id, 'order', $position++ );
		$ids[ $size ] = $term_id;
	}
	return $ids;
}

/** All size names used by the catalog, in a stable order (S, M, L, XL first). */
function sara_seed_catalog_sizes(): array {
	$order = array( 'XS', 'S', 'M', 'L', 'XL', 'XXL' );
	$found = array();
	foreach ( sara_seed_catalog()['products'] as $p ) {
		foreach ( (array) ( $p['sizes'] ?? array() ) as $size ) {
			$found[ (string) $size ] = true;
		}
	}
	$sizes = array_keys( $found );
	usort(
		$sizes,
		static function ( $a, $b ) use ( $order ) {
			$ia = array_search( $a, $order, true );
			$ib = array_search( $b, $order, true );
			$ia = false === $ia ? 100 : $ia;
			$ib = false === $ib ? 100 : $ib;
			return $ia === $ib ? strcmp( $a, $b ) : $ia <=> $ib;
		}
	);
	return $sizes;
}

/**
 * IDs of the products of one language that carry the seed marker of a catalog SKU.
 *
 * @param string   $sku      Catalog SKU.
 * @param string   $lang     Language slug.
 * @param string[] $statuses Post statuses.
 * @return int[]
 */
function sara_seed_marked_products( string $sku, string $lang, array $statuses ): array {
	return array_map(
		'intval',
		get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => $statuses,
				'meta_key'         => '_sara_seed_key', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'       => $sku, // phpcs:ignore WordPress.DB.SlowDBQuery
				'lang'             => $lang,
				'numberposts'      => 2,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		)
	);
}

/**
 * Finds the product of one language for a catalog SKU by the seed marker (_sara_seed_key). A product that only
 * shares the SKU is not the seed's: the client may have turned it into a real product.
 *
 * @param string $sku  Catalog SKU.
 * @param string $lang Language slug.
 */
function sara_seed_find_product( string $sku, string $lang ): int {
	$ids = sara_seed_marked_products( $sku, $lang, sara_seed_live_statuses() );
	if ( count( $ids ) > 1 ) {
		WP_CLI::warning( 'More than one ' . $lang . ' product for ' . $sku . '; using ' . $ids[0] . '.' );
	}
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Languages in which the catalog product of a SKU exists only in the trash.
 *
 * @param string $sku Catalog SKU.
 * @return string[]
 */
function sara_seed_trashed_product_langs( string $sku ): array {
	$langs = array();
	foreach ( sara_seed_langs() as $lang ) {
		if ( 0 === sara_seed_find_product( $sku, $lang ) && sara_seed_marked_products( $sku, $lang, array( 'trash' ) ) ) {
			$langs[] = $lang;
		}
	}
	return $langs;
}

/**
 * Description of a catalog product in a language, with the size guide appended for variable products.
 *
 * @param array<string, mixed> $p    Catalog product.
 * @param string               $lang Language slug.
 */
function sara_seed_product_description( array $p, string $lang ): string {
	$html = (string) $p['description'][ $lang ];
	if ( ! empty( $p['sizeGuide'][ $lang ] ) ) {
		$html .= '<div class="sara-size-guide"><h3>' . esc_html( sara_seed_size_guide_titles()[ $lang ] ) . '</h3>' . $p['sizeGuide'][ $lang ] . '</div>';
	}
	return $html;
}

/**
 * True when the product already has exactly the wanted size attribute (same terms, used for variations).
 *
 * @param WC_Product $product      Product.
 * @param int        $attribute_id Global attribute ID of pa_size.
 * @param int[]      $options      Wanted pa_size term IDs.
 */
function sara_seed_same_size_attribute( WC_Product $product, int $attribute_id, array $options ): bool {
	$attributes = $product->get_attributes( 'edit' );
	if ( 1 !== count( $attributes ) || ! isset( $attributes['pa_size'] ) || ! $attributes['pa_size'] instanceof WC_Product_Attribute ) {
		return false;
	}
	$attribute = $attributes['pa_size'];
	$have      = array_map( 'intval', (array) $attribute->get_options() );
	$want      = array_map( 'intval', $options );
	sort( $have );
	sort( $want );
	return $have === $want && (int) $attribute->get_id() === $attribute_id && $attribute->get_visible()
		&& $attribute->get_variation() && 0 === (int) $attribute->get_position();
}

/**
 * Creates or updates one language version of a catalog product.
 *
 * @param array<string, mixed> $p             Catalog product.
 * @param string               $lang          Language slug.
 * @param int                  $menu_order    Position in the catalog.
 * @param int                  $cat_id        product_cat term ID in $lang.
 * @param array<string, int>   $size_term_ids Size name => pa_size term ID.
 * @param int                  $image_id      Product image.
 */
function sara_seed_product_language( array $p, string $lang, int $menu_order, int $cat_id, array $size_term_ids, int $image_id ): WC_Product {
	sara_seed_use_language( $lang );
	$sku      = (string) $p['sku'];
	$variable = 'variable' === $p['type'];
	$found_id = sara_seed_find_product( $sku, $lang );
	$product  = $found_id ? wc_get_product( $found_id ) : ( $variable ? new WC_Product_Variable() : new WC_Product_Simple() );
	if ( ! $product instanceof WC_Product || $product->is_type( 'variable' ) !== $variable ) {
		WP_CLI::error( 'Product ' . $sku . ' (' . $lang . ') exists with another product type. Fix it by hand.' );
	}
	if ( $cat_id < 1 ) {
		WP_CLI::error( 'Product ' . $sku . ' has no ' . $lang . ' category.' );
	}
	$is_new = ! $product->get_id();

	$product->set_name( (string) $p['name'][ $lang ] );
	if ( $is_new ) {
		$product->set_slug( sanitize_title( (string) $p['name'][ $lang ] ) );
	}
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'visible' );
	$product->set_short_description( (string) $p['short'][ $lang ] );
	$product->set_description( sara_seed_product_description( $p, $lang ) );
	$product->set_menu_order( $menu_order );
	$product->set_featured( ! empty( $p['featured'] ) );
	$product->set_reviews_allowed( false );
	$product->set_category_ids( array( $cat_id ) );
	if ( (int) $product->get_image_id( 'edit' ) !== $image_id ) {
		$product->set_image_id( $image_id ); // The stored ID is read back as a string: compare as numbers.
	}
	$product->set_gallery_image_ids( array() );
	$product->set_tax_status( 'taxable' );

	if ( $variable ) {
		$options = array();
		foreach ( (array) $p['sizes'] as $size ) {
			if ( empty( $size_term_ids[ $size ] ) ) {
				WP_CLI::error( 'Unknown size ' . $size . ' in ' . $sku );
			}
			$options[] = (int) $size_term_ids[ $size ];
		}
		$attribute_id = (int) wc_attribute_taxonomy_id_by_name( 'pa_size' );
		// WooCommerce compares attribute objects by identity, so set them only when they really differ.
		if ( ! sara_seed_same_size_attribute( $product, $attribute_id, $options ) ) {
			$attribute = new WC_Product_Attribute();
			$attribute->set_id( $attribute_id );
			$attribute->set_name( 'pa_size' );
			$attribute->set_options( $options );
			$attribute->set_position( 0 );
			$attribute->set_visible( true );
			$attribute->set_variation( true );
			$product->set_attributes( array( $attribute ) );
		}
		$product->set_default_attributes( array() );
		$product->set_manage_stock( false );
	} else {
		$product->set_regular_price( (string) $p['price'] );
		$product->set_sale_price( isset( $p['salePrice'] ) ? (string) $p['salePrice'] : '' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( (int) $p['stock'] );
		$product->set_backorders( 'no' );
	}
	$meta_changed = false;
	if ( $product->get_meta( '_sara_seed_key', true, 'edit' ) !== $sku ) {
		$product->update_meta_data( '_sara_seed_key', $sku );
		$meta_changed = true;
	}

	// A save without changes would still touch the modified date and run every save hook: skip it.
	$dirty = $is_new || $meta_changed || array() !== $product->get_changes();
	if ( $dirty && ! $is_new ) {
		WP_CLI::debug( 'product ' . $sku . ' (' . $lang . ') changed: ' . implode( ', ', array_keys( $product->get_changes() ) ) . ( $meta_changed ? ', _sara_seed_key' : '' ), 'sara-seed' );
	}
	if ( $dirty ) {
		$product->save();
	}
	sara_seed_tally( 'product', $is_new ? 'created' : ( $dirty ? 'updated' : 'kept' ) );

	// SKU after the first save: the product now has an ID and a language (S2 5.4).
	if ( $product->get_sku( 'edit' ) !== $sku ) {
		try {
			$product->set_sku( $sku );
			$product->save();
		} catch ( WC_Data_Exception $e ) {
			WP_CLI::error( 'SKU ' . $sku . ' (' . $lang . '): ' . $e->getMessage() );
		}
	}
	if ( pll_get_post_language( $product->get_id() ) !== $lang ) {
		WP_CLI::error( 'Product ' . $sku . ' got language ' . (string) pll_get_post_language( $product->get_id() ) . ' instead of ' . $lang );
	}
	return $product;
}

/**
 * Creates or updates the variations of one language version. $ar_var_ids: size => ar variation ID
 * (empty when $lang is ar). Returns size => variation ID.
 *
 * @param WC_Product_Variable  $parent     Parent product.
 * @param array<string, mixed> $p          Catalog product.
 * @param string               $lang       Language slug.
 * @param array<string, int>   $ar_var_ids Arabic variation per size.
 * @return array<string, int>
 */
function sara_seed_variations( WC_Product_Variable $parent, array $p, string $lang, array $ar_var_ids ): array {
	sara_seed_use_language( $lang );
	$existing = array();
	$children = get_posts(
		array(
			'post_type'        => 'product_variation',
			'post_parent'      => $parent->get_id(),
			'post_status'      => sara_seed_live_statuses(),
			'numberposts'      => -1,
			'fields'           => 'ids',
			'lang'             => '',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'suppress_filters' => true,
		)
	);
	foreach ( $children as $child_id ) {
		$size_slug = (string) get_post_meta( (int) $child_id, 'attribute_pa_size', true );
		if ( '' === $size_slug ) {
			continue;
		}
		if ( isset( $existing[ $size_slug ] ) ) {
			WP_CLI::warning( 'Duplicate variation ' . $child_id . ' (' . $size_slug . ') of ' . $p['sku'] . ' (' . $lang . '); left untouched.' );
			continue;
		}
		$existing[ $size_slug ] = (int) $child_id;
	}

	$ids      = array();
	$position = 0;
	$changed  = false;
	foreach ( (array) $p['sizes'] as $size ) {
		$size      = (string) $size;
		$size_slug = sanitize_title( $size );
		$is_new    = ! isset( $existing[ $size_slug ] );
		$variation = $is_new ? new WC_Product_Variation() : wc_get_product( $existing[ $size_slug ] );
		if ( ! $variation instanceof WC_Product_Variation ) {
			WP_CLI::error( 'Variation ' . $size . ' of ' . $p['sku'] . ' is not a variation.' );
		}
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'pa_size' => $size_slug ) );
		$variation->set_status( 'publish' );
		$variation->set_menu_order( $position++ );
		$variation->set_regular_price( (string) $p['price'] );
		$variation->set_sale_price( isset( $p['salePrice'] ) ? (string) $p['salePrice'] : '' );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( (int) $p['stock'] );
		$variation->set_backorders( 'no' );
		$dirty = $is_new || array() !== $variation->get_changes();
		if ( $dirty ) {
			$variation->save();
			$changed = true;
		}
		$vid = $variation->get_id();
		sara_seed_tally( 'variation', $is_new ? 'created' : ( $dirty ? 'updated' : 'kept' ) );

		// woo-poly pointer: ar points to itself, he and en point to the ar variation of the same size.
		$pointer = 'ar' === $lang ? $vid : (int) ( $ar_var_ids[ $size ] ?? 0 );
		if ( $pointer < 1 ) {
			WP_CLI::error( 'No ar variation ' . $size . ' for ' . $p['sku'] . '. Seed ar first.' );
		}
		if ( (int) get_post_meta( $vid, '_point_to_variation', true ) !== $pointer ) {
			update_post_meta( $vid, '_point_to_variation', $pointer );
		}

		$sku = $p['sku'] . '-' . $size;
		if ( $variation->get_sku( 'edit' ) !== $sku ) {
			try {
				$variation->set_sku( $sku );
				$variation->save();
				$changed = true;
			} catch ( WC_Data_Exception $e ) {
				WP_CLI::error( 'SKU ' . $sku . ' (' . $lang . '): ' . $e->getMessage() );
			}
		}
		if ( pll_get_post_language( $vid ) !== $lang ) {
			WP_CLI::error( 'Variation ' . $vid . ' did not get language ' . $lang . ' from its parent.' );
		}
		$ids[ $size ] = $vid;
	}

	foreach ( $existing as $size_slug => $stale_id ) {
		if ( ! in_array( $stale_id, $ids, true ) ) {
			WP_CLI::warning( 'Variation ' . $stale_id . ' (' . $size_slug . ') of ' . $p['sku'] . ' is not in the catalog. Left untouched.' );
		}
	}

	// Prices and stock status of the parent follow its variations; WooCommerce would only sync at shutdown.
	if ( $changed ) {
		WC_Product_Variable::sync( $parent->get_id() );
	}
	return $ids;
}

/** Moves WordPress's sample post and page to the trash if they are still live (idempotent). */
function sara_seed_trash_samples(): void {
	foreach ( array( array( 'post', 'hello-world' ), array( 'page', 'sample-page' ) ) as $sample ) {
		$id = sara_seed_find_post_by_slug( $sample[0], $sample[1] );
		if ( $id > 0 ) {
			wp_trash_post( $id );
			sara_seed_tally( 'sample content', 'trashed' );
			sara_seed_log( 'Moved the WordPress sample ' . $sample[0] . ' ' . $sample[1] . ' to the trash.' );
		}
	}
}
