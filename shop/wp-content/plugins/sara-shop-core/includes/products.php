<?php
/**
 * Product page details.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/*
 * Image of a chosen size: WooCommerce's variation script copies image.alt and image.title onto the main product
 * image. Without a stored alt they are the attachment title, which is the image file name or the SKU, so screen
 * readers read the code and a tooltip shows it. The alt becomes the product name in the page language (images are
 * shared by all languages, so a stored alt would be in one language only), and the title is left empty.
 */
add_filter(
	'woocommerce_available_variation',
	static function ( $data, $product = null ) {
		if ( is_array( $data ) && isset( $data['image'] ) && is_array( $data['image'] ) && $product instanceof WC_Product ) {
			$data['image']['alt']   = sara_shop_plain_text( $product->get_name() );
			$data['image']['title'] = '';
		}
		return $data;
	},
	10,
	2
);
