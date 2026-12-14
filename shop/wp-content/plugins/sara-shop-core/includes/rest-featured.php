<?php
/**
 * GET /wp-json/sara/v1/featured?lang=ar|he|en&limit=1..12
 *
 * Public endpoint for the main site's "from our store" section: featured products of one language first,
 * then the newest in-stock products. Cross-origin GET works through WordPress core, which answers every REST
 * request that carries an Origin header with Access-Control-Allow-Origin (rest_send_cors_headers()).
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'sara/v1',
			'/featured',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => 'sara_shop_rest_featured',
				'permission_callback' => '__return_true',
				'args'                => array(
					'lang'  => array(
						'description'       => 'Store language: ar, he or en.',
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => static function ( $value ) {
							if ( sara_shop_is_language( $value ) ) {
								return true;
							}
							return new WP_Error(
								'sara_invalid_lang',
								'lang must be one of: ' . implode( ', ', sara_shop_languages() ) . '.',
								array( 'status' => 400 )
							);
						},
					),
					'limit' => array(
						'description'       => 'Number of products, 1 to 12. Values outside the range are clamped.',
						'default'           => 8,
						'validate_callback' => static function ( $value ) {
							if ( is_numeric( $value ) ) {
								return true;
							}
							return new WP_Error( 'sara_invalid_limit', 'limit must be a number.', array( 'status' => 400 ) );
						},
						'sanitize_callback' => static function ( $value ) {
							return max( 1, min( 12, (int) round( (float) $value ) ) );
						},
					),
				),
			)
		);
	}
);

/**
 * Route callback.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function sara_shop_rest_featured( WP_REST_Request $request ) {
	$lang  = (string) $request->get_param( 'lang' );
	$limit = max( 1, min( 12, (int) $request->get_param( 'limit' ) ) );

	$products = array();
	foreach ( sara_shop_featured_ids( $lang, $limit ) as $id ) {
		$product = wc_get_product( $id );
		if ( $product instanceof WC_Product ) {
			$products[] = sara_shop_featured_item( $product, $lang );
		}
	}

	$response = rest_ensure_response(
		array(
			'lang'     => $lang,
			'storeUrl' => function_exists( 'pll_home_url' ) ? pll_home_url( $lang ) : home_url( '/' ),
			'shopUrl'  => sara_shop_shop_url( $lang ),
			'currency' => get_woocommerce_currency(),
			'products' => $products,
		)
	);
	// An empty list is never cached: a store that is still being filled shows its products as soon as they exist.
	$response->header( 'Cache-Control', $products ? 'public, max-age=300' : 'no-store' );
	return $response;
}

/**
 * Product IDs: published, catalog-visible products of one language. Featured first (menu order, then newest),
 * then the newest in-stock products until $limit is reached.
 *
 * @param string $lang  Validated language slug.
 * @param int    $limit 1 to 12.
 * @return int[]
 */
function sara_shop_featured_ids( string $lang, int $limit ): array {
	if ( ! sara_shop_is_language( $lang ) ) {
		return array();
	}
	$limit = max( 1, min( 12, $limit ) );
	$base  = array(
		'status'       => 'publish',
		'visibility'   => 'catalog',
		'has_password' => false, // WP_Query var, passed through: password-protected products never take a place.
		'lang'         => $lang, // Polylang's language query var. Never empty: an empty value means all languages.
		'return'       => 'ids',
	);

	$featured = wc_get_products(
		$base + array(
			'featured' => true,
			'limit'    => $limit,
			'orderby'  => array(
				'menu_order' => 'ASC',
				'date'       => 'DESC',
				'ID'         => 'DESC',
			),
		)
	);
	$ids = array_values( array_filter( array_map( 'intval', (array) $featured ), 'sara_shop_is_public_product' ) );

	if ( count( $ids ) < $limit ) {
		$more = wc_get_products(
			$base + array(
				'stock_status' => 'instock',
				'exclude'      => $ids,
				'limit'        => $limit - count( $ids ),
				'orderby'      => array(
					'date' => 'DESC',
					'ID'   => 'DESC',
				),
			)
		);
		$ids = array_merge( $ids, array_values( array_filter( array_map( 'intval', (array) $more ), 'sara_shop_is_public_product' ) ) );
	}
	return array_slice( $ids, 0, $limit );
}

/**
 * Excludes password-protected products. The queries already leave them out (has_password); this check stays as a
 * safety net in case a query filter drops that var.
 *
 * @param int $id Product ID.
 */
function sara_shop_is_public_product( int $id ): bool {
	return '' === (string) get_post_field( 'post_password', $id );
}

/**
 * URL of the all-products page (the WooCommerce shop page) in a language.
 *
 * @param string $lang Language slug.
 */
function sara_shop_shop_url( string $lang ): string {
	$shop_id = (int) get_option( 'woocommerce_shop_page_id' );
	if ( $shop_id > 0 && function_exists( 'pll_get_post' ) ) {
		$translated = (int) pll_get_post( $shop_id, $lang );
		if ( $translated > 0 ) {
			$shop_id = $translated;
		}
	}
	$url = $shop_id > 0 ? get_permalink( $shop_id ) : false;
	return is_string( $url ) ? $url : '';
}

/**
 * Plain text from a stored title or term name (no tags, no entities).
 *
 * @param string $text Stored text.
 */
function sara_shop_plain_text( string $text ): string {
	return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

/**
 * One product in the endpoint's shape.
 *
 * @param WC_Product $product Product of the requested language.
 * @param string     $lang    Language slug.
 * @return array<string, mixed>
 */
function sara_shop_featured_item( WC_Product $product, string $lang ): array {
	$id     = $product->get_id();
	$name   = sara_shop_plain_text( $product->get_name() );
	$prices = sara_shop_product_prices( $product );

	$category = null;
	$terms    = get_the_terms( $id, 'product_cat' );
	if ( is_array( $terms ) ) {
		$default_cat = (int) get_option( 'default_product_cat', 0 );
		$default_ids = array( $default_cat );
		if ( $default_cat > 0 && function_exists( 'pll_get_term' ) ) {
			$default_ids[] = (int) pll_get_term( $default_cat, $lang );
		}
		foreach ( $terms as $term ) {
			if ( $term instanceof WP_Term && ! in_array( (int) $term->term_id, $default_ids, true ) ) {
				$category = sara_shop_plain_text( $term->name );
				break;
			}
		}
	}

	$image    = null;
	$image_id = (int) $product->get_image_id();
	if ( $image_id > 0 ) {
		$src = wp_get_attachment_image_src( $image_id, 'woocommerce_thumbnail' );
		if ( is_array( $src ) && ! empty( $src[0] ) ) {
			$srcset = wp_get_attachment_image_srcset( $image_id, 'woocommerce_thumbnail' );
			$image  = array(
				'src'    => (string) $src[0],
				'srcset' => is_string( $srcset ) ? $srcset : '',
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => $name,
			);
		}
	}

	return array(
		'id'           => $id,
		'name'         => $name,
		'url'          => (string) get_permalink( $id ),
		'category'     => $category,
		'image'        => $image,
		'price'        => $prices['price'],
		'regularPrice' => $prices['regular'],
		'onSale'       => $product->is_on_sale(),
		'priceText'    => sara_shop_product_price_text( $product, $lang ),
		'inStock'      => $product->is_in_stock(),
	);
}
