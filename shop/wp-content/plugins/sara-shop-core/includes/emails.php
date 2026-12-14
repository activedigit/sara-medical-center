<?php
/**
 * Order emails: phone numbers that read left to right, no repeated pickup name in the totals, the site title in
 * the order language, a neutral completed-order email, cash on delivery instructions only where they belong, the
 * pickup details and the store policies in the customer emails, and no app promotion in the new-order email.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/**
 * Puts a left-to-right mark (U+200E) before every phone number in a text, so the number reads left to right in
 * every language. In Arabic text the Unicode bidi algorithm lays out the digit groups of 04-884-8080 from right to
 * left (8080-884-04), because digits after an Arabic letter become Arabic numbers (rule W2), which a hyphen does not
 * join. The mark is invisible, works in HTML and plain text emails, and changes nothing in Hebrew or English.
 * A phone number here is digit groups joined by hyphens, seven digits or more, so size ranges such as 23-32 stay as
 * they are.
 *
 * @param mixed $text Text or HTML.
 * @return mixed
 */
function sara_shop_ltr_phone_numbers( $text ) {
	if ( ! is_string( $text ) || ! preg_match( '/\d-\d/', $text ) ) {
		return $text;
	}
	$result = preg_replace_callback(
		'/(?<![\d+\-\x{200E}])\+?\d+(?:-\d+)+(?![\d\-])/u',
		static function ( array $match ): string {
			return strlen( (string) preg_replace( '/\D/', '', $match[0] ) ) >= 7 ? "\u{200E}" . $match[0] : $match[0];
		},
		$text
	);
	return is_string( $result ) ? $result : $text;
}

/*
 * The footer of every email (the store address and phone, set in WooCommerce > Settings > Emails). Runs after
 * WooCommerce replaces the placeholders.
 */
add_filter( 'woocommerce_email_footer_text', 'sara_shop_ltr_phone_numbers', 20 );

/*
 * With the new email design, a shipping row that costs nothing prints the method name twice, as the label and as
 * the value ("Shipping: Pickup at the center | Pickup at the center"). WooCommerce shows "Free!" as the
 * value only for the free shipping method; local pickup is free too, so it gets the same value.
 */
add_filter(
	'woocommerce_email_order_shipping_show_free_label',
	static function ( $show, $order ) {
		return $show || ( $order instanceof WC_Order && $order->has_shipping_method( 'local_pickup' ) );
	},
	10,
	2
);

/**
 * Site title in a language: the title saved in the settings (Arabic, the default language) through the Polylang
 * string translations. get_option( 'blogname' ) is already translated to the current language, which Polylang
 * cannot translate again, so the saved value is read from the loaded options.
 *
 * @param string $lang Language slug.
 */
function sara_shop_site_title( string $lang ): string {
	$options = wp_load_alloptions();
	$title   = isset( $options['blogname'] ) && is_string( $options['blogname'] ) ? $options['blogname'] : (string) get_option( 'blogname' );
	if ( function_exists( 'pll_translate_string' ) ) {
		$title = (string) pll_translate_string( $title, sara_shop_language( $lang ) );
	}
	return wp_specialchars_decode( $title, ENT_QUOTES );
}

/*
 * WooCommerce fills {site_title} once, when it builds the email objects, in the language of that moment. An email
 * sent from the dashboard or from WP-CLI (cancelled order, completed order, invoice) is built in the default
 * language, so a Hebrew or English order got the Arabic title in the subject while the rest of the email was in the
 * order language. Here every formatted subject, heading and text of an order email gets the title in the order
 * language. Emails sent from the store pages already have it, and stay as they are.
 */
add_filter(
	'woocommerce_email_format_string',
	static function ( $text, $email ) {
		if ( ! is_string( $text ) || '' === $text || ! $email instanceof WC_Email || ! $email->object instanceof WC_Order ) {
			return $text;
		}
		$built = isset( $email->placeholders['{site_title}'] ) ? (string) $email->placeholders['{site_title}'] : '';
		if ( '' === $built || false === strpos( $text, $built ) ) {
			return $text;
		}
		$title = sara_shop_site_title( sara_shop_order_language( $email->object ) );
		return '' === $title || $title === $built ? $text : str_replace( $built, $title, $text );
	},
	10,
	2
);

/** Customer emails that carry the cash on delivery instructions, the pickup details and the store policies. */
function sara_shop_order_confirmation_emails(): array {
	return array( 'customer_processing_order', 'customer_on_hold_order' );
}

/**
 * Subject or heading of the completed-order email: "your order is complete" in the order language. WooCommerce
 * says the order is on its way, which is wrong for pickups and for deliveries completed after the hand-over.
 * A subject or heading set in WooCommerce > Settings > Emails wins.
 *
 * @param string $part  subject or heading.
 * @param mixed  $text  Text WooCommerce and woo-poly built.
 * @param mixed  $order Order.
 * @param mixed  $email Email object.
 * @return mixed
 */
function sara_shop_completed_email_text( string $part, $text, $order, $email ) {
	if ( ! $order instanceof WC_Order || ! $email instanceof WC_Email ) {
		return $text;
	}
	/*
	 * The saved settings, not $email->get_option(): while WooCommerce builds the subject it calls get_option() with
	 * the default as the fallback, and that stores the default in the email object as if it had been saved.
	 */
	$saved = get_option( $email->get_option_key(), array() );
	if ( is_array( $saved ) && isset( $saved[ $part ] ) && '' !== trim( (string) $saved[ $part ] ) ) {
		return $text;
	}
	$custom = sara_shop_string( 'completed_' . $part, sara_shop_order_language( $order ) );
	return '' === $custom ? $text : $email->format_string( $custom );
}

/* After woo-poly, which translates the WooCommerce default at priority 10. */
add_filter(
	'woocommerce_email_subject_customer_completed_order',
	static function ( $text, $order = null, $email = null ) {
		return sara_shop_completed_email_text( 'subject', $text, $order, $email );
	},
	20,
	3
);
add_filter(
	'woocommerce_email_heading_customer_completed_order',
	static function ( $text, $order = null, $email = null ) {
		return sara_shop_completed_email_text( 'heading', $text, $order, $email );
	},
	20,
	3
);

/**
 * Cash on delivery instructions only in the processing and on-hold customer emails. The gateway (WooCommerce's
 * and woo-poly's) prints them in every customer email of a cash on delivery order, the completed email included.
 * Step remove takes its callbacks off the current email before they run (priority 10); step restore puts them back
 * for the next email. A callback added for a priority that already ran does not run again in the same email.
 *
 * @param string $step  remove or restore.
 * @param mixed  $email Email object (step remove).
 */
function sara_shop_cod_email_instructions( string $step, $email = null ): void {
	static $removed = array();

	if ( 'restore' === $step ) {
		foreach ( $removed as $callback ) {
			add_action( 'woocommerce_email_before_order_table', $callback[0], 10, $callback[1] );
		}
		$removed = array();
		return;
	}
	if ( ! $email instanceof WC_Email || in_array( $email->id, sara_shop_order_confirmation_emails(), true ) ) {
		return;
	}
	$hook = $GLOBALS['wp_filter']['woocommerce_email_before_order_table'] ?? null;
	if ( ! $hook instanceof WP_Hook || empty( $hook->callbacks[10] ) ) {
		return;
	}
	foreach ( $hook->callbacks[10] as $entry ) {
		$function = $entry['function'] ?? null;
		if ( is_array( $function ) && isset( $function[0], $function[1] ) && $function[0] instanceof WC_Gateway_COD && 'email_instructions' === $function[1] ) {
			remove_action( 'woocommerce_email_before_order_table', $function, 10 );
			$removed[] = array( $function, (int) $entry['accepted_args'] );
		}
	}
}

add_action(
	'woocommerce_email_before_order_table',
	static function ( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		sara_shop_cod_email_instructions( 'remove', $email );
	},
	1,
	4
);
add_action(
	'woocommerce_email_before_order_table',
	static function () {
		sara_shop_cod_email_instructions( 'restore' );
	},
	11,
	0
);

/*
 * No WooCommerce mobile app promotion at the bottom of the new-order email to the store (D10). WooCommerce adds it
 * when it builds the email objects, right before it fires woocommerce_email.
 */
add_action(
	'woocommerce_email',
	static function ( $mailer ) {
		if ( ! is_object( $mailer ) || ! method_exists( $mailer, 'get_emails' ) ) {
			return;
		}
		$emails = $mailer->get_emails();
		if ( isset( $emails['WC_Email_New_Order'] ) && is_object( $emails['WC_Email_New_Order'] ) ) {
			remove_action( 'woocommerce_email_footer', array( $emails['WC_Email_New_Order'], 'mobile_messaging' ), 9 );
		}
	}
);

/**
 * Business details from the option sara_business (the seed fills it from strings.json "business").
 *
 * @param string $lang Language slug.
 * @return array{name: string, id: string}
 */
function sara_shop_business( string $lang ): array {
	$data  = get_option( 'sara_business', array() );
	$data  = is_array( $data ) ? $data : array();
	$names = isset( $data['name'] ) && is_array( $data['name'] ) ? $data['name'] : array();
	return array(
		'name' => trim( (string) ( $names[ sara_shop_language( $lang ) ] ?? '' ) ),
		'id'   => trim( (string) ( $data['id'] ?? '' ) ),
	);
}

/**
 * "The store is operated by {name}, business no. {id}." in a language, or '' until both details are set.
 *
 * @param string $lang Language slug.
 */
function sara_shop_business_line( string $lang ): string {
	$lang     = sara_shop_language( $lang );
	$business = sara_shop_business( $lang );
	if ( '' === $business['name'] || '' === $business['id'] ) {
		return '';
	}
	$id = str_replace( '{id}', $business['id'], sara_shop_string( 'business_id', $lang ) );
	return strtr(
		sara_shop_string( 'business_line', $lang ),
		array(
			'{name}' => $business['name'],
			'{id}'   => $id,
		)
	);
}

/**
 * Store policies block of the customer emails: links to the terms, shipping and returns pages in the order
 * language, and the business details once they are set. No legal wording beyond that (C09).
 *
 * @param string $lang       Language slug.
 * @param bool   $plain_text Plain text email.
 */
function sara_shop_email_policies( string $lang, bool $plain_text ): string {
	$links = array();
	foreach ( array( 'terms', 'shipping', 'returns' ) as $key ) {
		$page_id = sara_shop_page_id( $key, $lang );
		$url     = sara_shop_page_url( $key, $lang );
		$label   = $page_id > 0 ? sara_shop_plain_text( (string) get_post_field( 'post_title', $page_id ) ) : '';
		if ( '' !== $url && '' !== $label ) {
			$links[ $url ] = $label;
		}
	}
	$business = sara_shop_business_line( $lang );
	if ( ! $links && '' === $business ) {
		return '';
	}
	$title = trim( sara_shop_string( 'policies_title', $lang ) );

	if ( $plain_text ) {
		$text = '' !== $title ? $title . "\n" : '';
		foreach ( $links as $url => $label ) {
			$text .= $label . ': ' . $url . "\n";
		}
		$text .= '' !== $business ? $business . "\n" : '';
		return (string) sara_shop_ltr_phone_numbers( $text );
	}

	$html = '' !== $title ? '<h2>' . esc_html( $title ) . '</h2>' : '';
	if ( $links ) {
		$anchors = array();
		foreach ( $links as $url => $label ) {
			$anchors[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		$html .= '<p style="margin:0 0 8px;">' . implode( '<br>', $anchors ) . '</p>';
	}
	if ( '' !== $business ) {
		$html .= '<p style="margin:0 0 8px;">' . esc_html( $business ) . '</p>';
	}
	return '<div style="margin:0 0 24px;">' . (string) sara_shop_ltr_phone_numbers( $html ) . '</div>';
}

/*
 * After the order table of the processing and on-hold customer emails: the pickup details (pickup orders) and the
 * store policies.
 */
add_action(
	'woocommerce_email_after_order_table',
	static function ( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order || ! $email instanceof WC_Email || ! in_array( $email->id, sara_shop_order_confirmation_emails(), true ) ) {
			return;
		}
		$lang  = sara_shop_order_language( $order );
		$plain = (bool) $plain_text;
		$parts = array();
		if ( sara_shop_order_is_pickup( $order ) ) {
			$parts[] = sara_shop_pickup_note( $lang, $plain ? 'plain' : 'email' );
		}
		$parts[] = sara_shop_email_policies( $lang, $plain );
		$parts   = array_filter( $parts, 'strlen' );
		if ( ! $parts ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
		echo $plain ? "\n" . implode( "\n", $parts ) . "\n" : implode( '', $parts );
	},
	20,
	4
);
