<?php
/**
 * WhatsApp follow-up link on the order received (thank-you) page, in the order's language.
 *
 * Markup only (classes sara-thankyou-whatsapp and sara-whatsapp-button); the theme styles it.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Language of an order: the language woo-poly stored at checkout, else the current language, else Arabic.
 *
 * @param WC_Order $order Order.
 */
function sara_shop_order_language( WC_Order $order ): string {
	$lang = '';
	if ( function_exists( 'pll_get_post_language' ) ) {
		$stored = pll_get_post_language( $order->get_id(), 'slug' );
		$lang   = is_string( $stored ) ? $stored : '';
	}
	return sara_shop_language( $lang );
}

/**
 * wa.me link with the prefilled follow-up message for an order.
 *
 * @param WC_Order $order Order.
 * @param string   $lang  Language slug.
 */
function sara_shop_whatsapp_order_url( WC_Order $order, string $lang ): string {
	/**
	 * Filters the WhatsApp number (international format, digits only).
	 *
	 * @param string $number Number.
	 */
	$number  = preg_replace( '/\D+/', '', (string) apply_filters( 'sara_shop_whatsapp_number', (string) SARA_WHATSAPP_NUMBER ) );
	$message = str_replace( '{order}', (string) $order->get_order_number(), sara_shop_string( 'whatsapp_message', $lang ) );
	return 'https://wa.me/' . $number . '?text=' . rawurlencode( $message );
}

add_action(
	'woocommerce_thankyou',
	static function ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$lang = sara_shop_order_language( $order );
		printf(
			'<section class="sara-thankyou-whatsapp"><a class="sara-whatsapp-button" href="%1$s" target="_blank" rel="noopener noreferrer">%2$s <span class="screen-reader-text">%3$s</span></a></section>',
			esc_url( sara_shop_whatsapp_order_url( $order, $lang ) ),
			esc_html( sara_shop_string( 'whatsapp_button', $lang ) ),
			esc_html( sara_shop_string( 'new_tab_note', $lang ) )
		);
	},
	20
);
