<?php
/**
 * Pickup details for customers who collect their order at the center (C10): address and landmark, hours, when the
 * order is ready and a link to the shipping page. Shown under the pickup rate at checkout, on the thank-you page of
 * pickup orders and in the processing and on-hold emails of pickup orders (see emails.php).
 *
 * Web markup: <div class="sara-pickup-note"> with paragraphs, and on the thank-you page a heading with the class
 * sara-pickup-note__title. The theme styles it.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * True when the customer collects the order at the center.
 *
 * @param WC_Order $order Order.
 */
function sara_shop_order_is_pickup( WC_Order $order ): bool {
	return $order->has_shipping_method( 'local_pickup' ) || $order->has_shipping_method( 'pickup_location' );
}

/**
 * Keeps ranges such as "19:00 - 01:00" and "Sunday - Thursday" on one line.
 *
 * @param string $text Escaped text without tags.
 */
function sara_shop_nowrap_ranges( string $text ): string {
	$wrapped = preg_replace( '/[^\s<>]+ - [^\s<>]+/u', '<span style="white-space:nowrap">$0</span>', $text );
	return is_string( $wrapped ) ? $wrapped : $text;
}

/**
 * The pickup details in a language.
 *
 * @param string $lang    Language slug; defaults to the current language.
 * @param string $context checkout (under the pickup rate, no heading, the link opens a new tab), thankyou (with a
 *                        heading), email (HTML email with inline styles) or plain (plain text email).
 * @return string HTML, or plain text for the plain context. Empty when every text is empty.
 */
function sara_shop_pickup_note( string $lang = '', string $context = 'checkout' ): string {
	$lang  = sara_shop_language( $lang );
	$lines = array();
	foreach ( array( 'pickup_note_address', 'pickup_note_hours', 'pickup_note_ready' ) as $key ) {
		$line = trim( sara_shop_string( $key, $lang ) );
		if ( '' !== $line ) {
			$lines[] = $line;
		}
	}
	if ( ! $lines ) {
		return '';
	}
	$url   = sara_shop_page_url( 'shipping', $lang );
	$link  = trim( sara_shop_string( 'pickup_note_link', $lang ) );
	$title = 'checkout' === $context ? '' : trim( sara_shop_string( 'pickup_note_title', $lang ) );

	if ( 'plain' === $context ) {
		$text = ( '' !== $title ? $title . "\n" : '' ) . implode( "\n", $lines ) . "\n";
		if ( '' !== $url && '' !== $link ) {
			$text .= $link . ': ' . $url . "\n";
		}
		return (string) sara_shop_ltr_phone_numbers( $text );
	}

	$email = 'email' === $context;
	$open  = $email ? '<p style="margin:0 0 8px;">' : '<p>';
	$html  = '';
	if ( '' !== $title ) {
		$html .= $email ? '<h2>' . esc_html( $title ) . '</h2>' : '<h2 class="sara-pickup-note__title">' . esc_html( $title ) . '</h2>';
	}
	foreach ( $lines as $line ) {
		$html .= $open . sara_shop_nowrap_ranges( esc_html( $line ) ) . '</p>';
	}
	if ( '' !== $url && '' !== $link ) {
		if ( 'checkout' === $context ) {
			// A new tab keeps the checkout form as the customer filled it.
			$anchor = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( $url ),
				esc_html( $link ),
				esc_html( sara_shop_string( 'new_tab_note', $lang ) )
			);
		} else {
			$anchor = '<a href="' . esc_url( $url ) . '">' . esc_html( $link ) . '</a>';
		}
		$html .= ( $email ? '<p style="margin:0;">' : '<p>' ) . $anchor . '</p>';
	}
	$html = (string) sara_shop_ltr_phone_numbers( sara_shop_nowrap_places( $html ) );
	return $email ? '<div style="margin:0 0 24px;">' . $html . '</div>' : '<div class="sara-pickup-note">' . $html . '</div>';
}

/*
 * Under the pickup rate at checkout, while pickup is the chosen method (the review table is rebuilt after every
 * change of method). The cart page shows the same rates and stays as it is.
 */
add_action(
	'woocommerce_after_shipping_rate',
	static function ( $method, $index = 0 ) {
		if ( ! $method instanceof WC_Shipping_Rate || 'local_pickup' !== $method->get_method_id() ) {
			return;
		}
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() ) {
			return;
		}
		$chosen = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array();
		if ( ! is_array( $chosen ) || ! isset( $chosen[ $index ] ) || $chosen[ $index ] !== $method->get_id() ) {
			return;
		}
		echo sara_shop_pickup_note( sara_shop_language(), 'checkout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
	},
	10,
	2
);

/* On the thank-you page of a pickup order, before the WhatsApp button (priority 20). */
add_action(
	'woocommerce_thankyou',
	static function ( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || $order->has_status( 'failed' ) || ! sara_shop_order_is_pickup( $order ) ) {
			return;
		}
		echo sara_shop_pickup_note( sara_shop_order_language( $order ), 'thankyou' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
	},
	15
);
