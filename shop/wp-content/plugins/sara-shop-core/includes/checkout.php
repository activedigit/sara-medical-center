<?php
/**
 * Checkout rules: no address for pickup orders (D7), optional postcode and Israeli wording for address line 2,
 * a technical-error text without account links, and the policy links inside the privacy and terms texts.
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

/*
 * Many customers do not know their seven-digit postcode, and delivery does not need it. Address line 2 asks for
 * what Israeli addresses have (apartment, entrance, floor) instead of WooCommerce's "suite, unit". The locale also
 * reaches address-i18n.js, so the texts survive its updates.
 */
add_filter(
	'woocommerce_get_country_locale',
	static function ( $locale ) {
		if ( is_array( $locale ) ) {
			$locale['IL']['postcode']['required'] = false;
			$lang     = sara_shop_language();
			$label    = sara_shop_string( 'address2_label', $lang );
			$optional = 'required' !== get_option( 'woocommerce_checkout_address_2_field', 'optional' );
			if ( '' !== $label ) {
				$locale['IL']['address_2']['label']       = $label;
				$locale['IL']['address_2']['placeholder'] = $optional ? sara_shop_string( 'address2_placeholder', $lang ) : $label;
			}
		}
		return $locale;
	}
);

/**
 * Address fields a pickup order does not need (D7). Street and city are required for delivery.
 *
 * @return string[]
 */
function sara_shop_delivery_field_keys(): array {
	return array( 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_postcode' );
}

/**
 * True when local pickup is the chosen shipping method of every package (D7).
 *
 * The posted method comes first: while WooCommerce processes the checkout it builds the fields before it stores the
 * posted method in the session. Otherwise the method stored in the session.
 */
function sara_shop_pickup_chosen(): bool {
	$chosen = null;
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only; WooCommerce checks the nonce of the checkout.
	if ( isset( $_POST['shipping_method'] ) ) {
		$posted = wc_clean( wp_unslash( $_POST['shipping_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$chosen = is_array( $posted ) ? $posted : array( $posted );
	} elseif ( function_exists( 'WC' ) && WC()->session ) {
		$chosen = WC()->session->get( 'chosen_shipping_methods' );
	}
	if ( ! is_array( $chosen ) || array() === $chosen ) {
		return false;
	}
	foreach ( $chosen as $method ) {
		if ( ! is_string( $method ) || ( 0 !== strpos( $method, 'local_pickup' ) && 0 !== strpos( $method, 'pickup_location' ) ) ) {
			return false;
		}
	}
	return true;
}

/*
 * Pickup orders need no address: street, address line 2, city and postcode are not required, so the server accepts
 * them empty. The rows get the class sara-delivery-field, which hides them while pickup is chosen (checkout.js and
 * the inline style below). Phone stays required for every order (woocommerce_checkout_phone_field).
 */
add_filter(
	'woocommerce_checkout_fields',
	static function ( $fields ) {
		if ( ! is_array( $fields ) || empty( $fields['billing'] ) || ! is_array( $fields['billing'] ) ) {
			return $fields;
		}
		$pickup = sara_shop_pickup_chosen();
		foreach ( sara_shop_delivery_field_keys() as $key ) {
			if ( ! isset( $fields['billing'][ $key ] ) || ! is_array( $fields['billing'][ $key ] ) ) {
				continue;
			}
			$classes   = isset( $fields['billing'][ $key ]['class'] ) && is_array( $fields['billing'][ $key ]['class'] ) ? $fields['billing'][ $key ]['class'] : array();
			$classes[] = 'sara-delivery-field';

			$fields['billing'][ $key ]['class'] = array_values( array_unique( $classes ) );
			if ( $pickup ) {
				$fields['billing'][ $key ]['required'] = false;
			}
		}
		return $fields;
	},
	20
);

/*
 * While WooCommerce processes a pickup order it needs no shipping address: the "ship to a different address"
 * fields are not validated and no address is copied to the order. On the page the block stays in the markup, so a
 * customer who switches to delivery can still use it; checkout.js hides it while pickup is chosen.
 */
add_filter(
	'woocommerce_cart_needs_shipping_address',
	static function ( $needs ) {
		if ( $needs && did_action( 'woocommerce_before_checkout_process' ) && sara_shop_pickup_chosen() ) {
			return false;
		}
		return $needs;
	}
);

/** True on the checkout form itself (not on the order received or order pay pages). */
function sara_shop_is_checkout_form(): bool {
	return function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url();
}

/* Pickup state on the first render, so the address rows never flash before checkout.js runs. */
add_filter(
	'body_class',
	static function ( $classes ) {
		if ( is_array( $classes ) && sara_shop_is_checkout_form() && sara_shop_pickup_chosen() ) {
			$classes[] = 'sara-pickup-chosen';
		}
		return $classes;
	}
);

/*
 * checkout.js keeps the rows, their required markers and the shipping address block in step with the chosen
 * method. The rule hides them even when address-i18n.js shows the rows again after a country update.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! sara_shop_is_checkout_form() ) {
			return;
		}
		wp_register_style( 'sara-shop-core-checkout', false, array(), SARA_SHOP_CORE_VERSION );
		wp_enqueue_style( 'sara-shop-core-checkout' );
		wp_add_inline_style( 'sara-shop-core-checkout', 'body.sara-pickup-chosen .sara-delivery-field,body.sara-pickup-chosen .woocommerce-shipping-fields{display:none!important}' );
		wp_enqueue_script(
			'sara-shop-core-checkout',
			plugins_url( 'assets/js/checkout.js', SARA_SHOP_CORE_FILE ),
			array( 'jquery', 'wc-checkout' ),
			SARA_SHOP_CORE_VERSION,
			true
		);
	},
	20
);

/*
 * WooCommerce's text for a technical checkout failure sends guests to an account order history the store does not
 * offer (D8) and talks about card charges. The order may already exist at that point, so the text asks the
 * customer to call before ordering again. checkout.js inserts it as HTML.
 */
add_filter(
	'woocommerce_get_script_data',
	static function ( $params, $handle = '' ) {
		if ( 'wc-checkout' !== $handle || ! is_array( $params ) ) {
			return $params;
		}
		$text = sara_shop_string( 'checkout_error' );
		if ( '' !== $text ) {
			$params['i18n_checkout_error'] = (string) sara_shop_ltr_phone_numbers( esc_html( $text ) );
		}
		return $params;
	},
	10,
	2
);

/**
 * Link HTML for the policy placeholders.
 *
 * @param string $url      Target URL.
 * @param string $class    WooCommerce class of the link.
 * @param string $label    Link text.
 * @param string $lang     Language slug.
 * @param bool   $new_tab  Adds the screen reader note "opens in a new tab". The terms link has none: WooCommerce's
 *                         checkout script opens the terms inline when it can.
 */
function sara_shop_policy_link( string $url, string $class, string $label, string $lang, bool $new_tab ): string {
	$note = $new_tab ? '<span class="screen-reader-text"> ' . esc_html( sara_shop_string( 'new_tab_note', $lang ) ) . '</span>' : '';
	return sprintf(
		'<a href="%1$s" class="%2$s" target="_blank" rel="noopener">%3$s%4$s</a>',
		esc_url( $url ),
		esc_attr( $class ),
		esc_html( $label ),
		$note
	);
}

/*
 * [privacy_policy] points to the privacy page of the main site (SARA_SITE_URL/{lang}/privacy/); the store has no
 * privacy page of its own. Runs after woo-poly (priority 10) has translated the text.
 */
add_filter(
	'woocommerce_get_privacy_policy_text',
	static function ( $text ) {
		if ( ! is_string( $text ) || false === strpos( $text, '[privacy_policy]' ) ) {
			return $text;
		}
		$lang = sara_shop_language();
		$link = sara_shop_policy_link( sara_shop_site_url( 'privacy/', $lang ), 'woocommerce-privacy-policy-link', sara_shop_string( 'privacy_link_label', $lang ), $lang, true );
		return str_replace( '[privacy_policy]', $link, $text );
	},
	20
);

/*
 * WooCommerce prints the privacy texts (checkout and account registration) only while it knows a privacy page, and
 * Polylang hands it the privacy page of the current language: in a language without a translation of that page the
 * ID is 0 and the text disappears (the checkout then collects personal details without the privacy notice). The
 * store has no privacy page of its own, [privacy_policy] links to the main site's, so the texts print in every
 * language whenever they are set.
 */
add_action(
	'wp_loaded',
	static function () {
		if ( remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text', 20 ) ) {
			add_action( 'woocommerce_checkout_terms_and_conditions', 'sara_shop_checkout_privacy_text', 20 );
		}
		if ( remove_action( 'woocommerce_register_form', 'wc_registration_privacy_policy_text', 20 ) ) {
			add_action( 'woocommerce_register_form', 'sara_shop_registration_privacy_text', 20 );
		}
	}
);

/**
 * WooCommerce's privacy text of a form (wc_privacy_policy_text() without the privacy page check).
 *
 * @param string $type checkout or registration.
 */
function sara_shop_privacy_text( string $type ): void {
	$text = wc_replace_policy_page_link_placeholders( wc_get_privacy_policy_text( $type ) );
	if ( '' !== trim( wp_strip_all_tags( $text ) ) ) {
		echo wp_kses_post( wpautop( $text ) );
	}
}

/** Privacy text above the place order button, in the markup of wc_checkout_privacy_policy_text(). */
function sara_shop_checkout_privacy_text(): void {
	echo '<div class="woocommerce-privacy-policy-text">';
	sara_shop_privacy_text( 'checkout' );
	echo '</div>';
}

/** Privacy text of the registration form, in the markup of wc_registration_privacy_policy_text(). */
function sara_shop_registration_privacy_text(): void {
	echo '<div class="woocommerce-privacy-policy-text">';
	sara_shop_privacy_text( 'registration' );
	echo '</div>';
}

/* [terms] points to the store terms page in the current language, labelled with our own wording. */
add_filter(
	'woocommerce_get_terms_and_conditions_checkbox_text',
	static function ( $text ) {
		if ( ! is_string( $text ) || false === strpos( $text, '[terms]' ) ) {
			return $text;
		}
		$lang = sara_shop_language();
		$url  = sara_shop_page_url( 'terms', $lang );
		if ( '' === $url ) {
			return $text; // WooCommerce falls back to its own replacement.
		}
		$link = sara_shop_policy_link( $url, 'woocommerce-terms-and-conditions-link', sara_shop_string( 'terms_link_label', $lang ), $lang, false );
		return str_replace( '[terms]', $link, $text );
	},
	20
);
