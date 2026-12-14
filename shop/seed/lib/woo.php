<?php
/**
 * shop/seed/lib/woo.php: WooCommerce and WordPress settings of the store (no posts, no terms).
 *
 * @package SaraShopSeed
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/** Shipping method ids used in the Israel zone, in display order. */
function sara_seed_shipping_method_ids(): array {
	return array( 'local_pickup', 'flat_rate', 'free_shipping' );
}

/**
 * Sets an option and counts the change.
 *
 * @param string $name  Option name.
 * @param mixed  $value Value.
 */
function sara_seed_option( string $name, $value ): void {
	$sentinel = new stdClass();
	$old      = get_option( $name, $sentinel );
	if ( $old !== $sentinel ) {
		// Scalars come back from the database as strings: compare them the way they are stored.
		$same = ( is_scalar( $old ) && is_scalar( $value ) )
			? (string) $old === (string) $value
			: maybe_serialize( $old ) === maybe_serialize( $value );
		if ( $same ) {
			sara_seed_tally( 'option', 'kept' );
			return;
		}
	}
	update_option( $name, $value );
	sara_seed_tally( 'option', $old === $sentinel ? 'created' : 'updated' );
	WP_CLI::debug( 'option ' . $name . ( $old === $sentinel ? ' created' : ' updated' ), 'sara-seed' );
}

/**
 * Store texts kept in WooCommerce options, by language. The Arabic text is stored, the others become
 * Polylang string translations keyed by it.
 *
 * @return array<string, array<string, string>> option or label => array( ar, he, en ).
 */
function sara_seed_policy_texts(): array {
	return array(
		'woocommerce_checkout_privacy_policy_text'                => array(
			'ar' => 'نستخدم بياناتك الشخصية لتأكيد طلبك وتجهيزه وتسليمه، وللتواصل معك بشأنه. لمزيد من المعلومات، راجع [privacy_policy].',
			'he' => 'אנחנו משתמשים בפרטים האישיים שלכם כדי לאשר, להכין ולמסור את ההזמנה, וכדי ליצור איתכם קשר בנוגע אליה. מידע נוסף מופיע בדף [privacy_policy].',
			'en' => 'We use your personal details to confirm, prepare and deliver your order, and to contact you about it. For more information, see our [privacy_policy].',
		),
		'woocommerce_registration_privacy_policy_text'            => array(
			'ar' => 'نستخدم بياناتك الشخصية لإدارة حسابك ومعالجة طلباتك. لمزيد من المعلومات، راجع [privacy_policy].',
			'he' => 'אנחנו משתמשים בפרטים האישיים שלכם כדי לנהל את החשבון ולטפל בהזמנות שלכם. מידע נוסף מופיע בדף [privacy_policy].',
			'en' => 'We use your personal details to manage your account and process your orders. For more information, see our [privacy_policy].',
		),
		'woocommerce_checkout_terms_and_conditions_checkbox_text' => array(
			'ar' => 'قرأتُ [terms] وأوافق عليها',
			'he' => 'קראתי את [terms] ואני מסכים/ה לתנאיו',
			'en' => 'I have read and agree to the [terms]',
		),
	);
}

/** Center name per language: blogname and email sender name. */
function sara_seed_center_names(): array {
	return array(
		'ar' => 'مركز سارة الطبي',
		'he' => 'מרכז שארה לרפואה דחופה',
		'en' => 'Sarah Medical Center',
	);
}

/** Label of the global size attribute per language. */
function sara_seed_size_labels(): array {
	return array(
		'ar' => 'المقاس',
		'he' => 'מידה',
		'en' => 'Size',
	);
}

/**
 * WooCommerce first-install follow-up, coming soon mode and admin annoyances.
 * WP-CLI never fires admin_init, where WooCommerce runs its first-install tasks, so run them now and then
 * override what the store does not want.
 */
function sara_seed_woo_install_state(): void {
	if ( 'yes' === get_option( 'woocommerce_newly_installed' ) && method_exists( 'WC_Install', 'newly_installed' ) ) {
		WC_Install::newly_installed();
		sara_seed_log( 'Ran the WooCommerce first-install tasks.' );
	}
	sara_seed_option( 'woocommerce_coming_soon', 'no' );
	sara_seed_option( 'woocommerce_store_pages_only', 'no' );
	sara_seed_option( 'woocommerce_email_auto_sync_with_theme', 'no' );
	sara_seed_option( 'woocommerce_show_marketplace_suggestions', 'no' );
	sara_seed_option( 'woocommerce_allow_tracking', 'no' );
	sara_seed_option( 'woocommerce_feature_order_attribution_enabled', 'no' );
	sara_seed_option( 'woocommerce_enable_reviews', 'no' );
	// Back-in-stock signups collect e-mail addresses; off until the client decides (README).
	sara_seed_option( 'woocommerce_customer_stock_notifications_allow_signups', 'no' );
	if ( 'yes' !== get_option( 'woocommerce_task_list_hidden' ) ) {
		update_option( 'woocommerce_task_list_hidden', 'yes' );
	}
	$profile = get_option( 'woocommerce_onboarding_profile', array() );
	$profile = is_array( $profile ) ? $profile : array();
	if ( true !== ( $profile['skipped'] ?? null ) ) {
		$profile['skipped'] = true;
		update_option( 'woocommerce_onboarding_profile', $profile );
	}
	sara_seed_log( 'Coming soon mode off; marketplace suggestions, tracking, order attribution, reviews and back-in-stock signups off.' );
}

/** Israel store settings, checkout fields, texts, email look, site language and formats. */
function sara_seed_woo_store_settings(): void {
	$names    = sara_seed_center_names();
	$policies = sara_seed_policy_texts();

	$options = array(
		// Store address and selling area.
		'woocommerce_default_country'                             => 'IL',
		'woocommerce_store_address'                               => 'بناية بوابة المدينة، الطابق الثاني، شارع القدس',
		'woocommerce_store_address_2'                             => '',
		'woocommerce_store_city'                                  => 'أم الفحم',
		'woocommerce_store_postcode'                              => '',
		'woocommerce_allowed_countries'                           => 'specific',
		'woocommerce_specific_allowed_countries'                  => array( 'IL' ),
		'woocommerce_ship_to_countries'                           => '',
		'woocommerce_default_customer_address'                    => 'base',
		// Currency: whole shekels, symbol after the number ("149 ₪").
		'woocommerce_currency'                                    => 'ILS',
		'woocommerce_currency_pos'                                => 'right_space',
		'woocommerce_price_thousand_sep'                          => ',',
		'woocommerce_price_decimal_sep'                           => '.',
		'woocommerce_price_num_decimals'                          => '0',
		// Prices are final and include VAT; no tax calculation.
		'woocommerce_calc_taxes'                                  => 'no',
		'woocommerce_prices_include_tax'                          => 'yes',
		'woocommerce_weight_unit'                                 => 'kg',
		'woocommerce_dimension_unit'                              => 'cm',
		'woocommerce_manage_stock'                                => 'yes',
		// Checkout: guests welcome, phone required, no company field, no account creation, no coupons (D2).
		'woocommerce_enable_guest_checkout'                       => 'yes',
		'woocommerce_enable_signup_and_login_from_checkout'       => 'no',
		'woocommerce_enable_myaccount_registration'               => 'no',
		'woocommerce_checkout_phone_field'                        => 'required',
		'woocommerce_checkout_company_field'                      => 'hidden',
		'woocommerce_checkout_address_2_field'                    => 'optional',
		'woocommerce_enable_coupons'                              => 'no',
		// Shipping display. One zone covers all of Israel and no rate depends on the address, so the cart has no
		// "change address" calculator.
		'woocommerce_shipping_hide_rates_when_free'               => 'yes',
		'woocommerce_enable_shipping_calc'                        => 'no',
		'woocommerce_shipping_cost_requires_address'              => 'no',
		// Texts in Arabic (the default language); he and en are string translations (run 2).
		'woocommerce_demo_store'                                  => 'yes',
		'woocommerce_demo_store_notice'                           => (string) sara_seed_string( 'storeNotice.ar' ),
		'woocommerce_checkout_privacy_policy_text'                => $policies['woocommerce_checkout_privacy_policy_text']['ar'],
		'woocommerce_registration_privacy_policy_text'            => $policies['woocommerce_registration_privacy_policy_text']['ar'],
		'woocommerce_checkout_terms_and_conditions_checkbox_text' => $policies['woocommerce_checkout_terms_and_conditions_checkbox_text']['ar'],
		'blogname'                                                => $names['ar'],
		'blogdescription'                                         => '',
		// Emails: brand colors, the center as sender name, the center's details in the footer.
		'woocommerce_email_from_name'                             => $names['ar'],
		'woocommerce_email_footer_text'                           => (string) sara_seed_string( 'emailFooter.ar' ),
		'woocommerce_email_base_color'                            => '#1A2E5A',
		'woocommerce_email_background_color'                      => '#F2EBE0',
		'woocommerce_email_body_background_color'                 => '#FFFFFF',
		'woocommerce_email_text_color'                            => '#1A2E5A',
		'woocommerce_email_footer_text_color'                     => '#1A2E5A',
		'woocommerce_email_auto_sync_with_theme'                  => 'no',
		// Site language (Arabic is the default language), time zone and formats.
		'WPLANG'                                                  => 'ar',
		// gmt_offset is left alone: with a time zone string WordPress computes it on every read.
		'timezone_string'                                         => 'Asia/Jerusalem',
		'date_format'                                             => 'd/m/Y',
		'time_format'                                             => 'H:i',
		'start_of_week'                                           => '0',
	);
	foreach ( $options as $name => $value ) {
		sara_seed_option( $name, $value );
	}
	// Business details for the customer emails (sara-shop-core), from strings.json "business".
	sara_seed_option( 'sara_business', sara_seed_business() );

	$admin = get_user_by( 'login', 'sara-admin' );
	if ( $admin instanceof WP_User ) {
		update_user_meta( $admin->ID, 'locale', 'he_IL' );
	} else {
		WP_CLI::warning( 'User sara-admin not found; admin language not set.' );
	}

	foreach ( array( 'ar', 'he_IL' ) as $locale ) {
		if ( ! is_readable( WP_LANG_DIR . '/' . $locale . '.mo' ) || ! is_readable( WP_LANG_DIR . '/plugins/woocommerce-' . $locale . '.mo' ) ) {
			WP_CLI::warning( 'Language pack ' . $locale . ' (WordPress or WooCommerce) is missing. Install it; the seed downloads nothing.' );
		}
	}
	sara_seed_log( 'Store settings: Israel, ILS without decimals, taxes off, phone required, no coupons, Arabic texts, brand email colors.' );
}

/** The Israel shipping zone with free pickup, flat rate and free shipping above the threshold. */
function sara_seed_woo_shipping(): void {
	global $wpdb;

	$zone = null;
	foreach ( WC_Shipping_Zones::get_zones( 'admin' ) as $data ) {
		foreach ( (array) ( $data['zone_locations'] ?? array() ) as $location ) {
			if ( 'country' === $location->type && 'IL' === $location->code ) {
				if ( null === $zone ) {
					$zone = new WC_Shipping_Zone( (int) $data['id'] );
				} else {
					WP_CLI::warning( 'More than one shipping zone covers IL; only zone ' . $zone->get_id() . ' is managed.' );
				}
			}
		}
	}
	if ( null === $zone ) {
		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( 'ישראל' );
		$zone->set_zone_order( 0 );
		$zone->add_location( 'IL', 'country' );
		$zone->save();
		sara_seed_tally( 'shipping zone', 'created' );
	} else {
		sara_seed_tally( 'shipping zone', 'kept' );
	}

	$shipping = sara_seed_string( 'shipping' );
	$settings = array(
		'local_pickup'  => array(
			'title'      => (string) $shipping['pickup']['ar'],
			'tax_status' => 'none',
			'cost'       => '0',
		),
		'flat_rate'     => array(
			'title'      => (string) $shipping['flatRate']['ar'],
			'tax_status' => 'none',
			'cost'       => (string) sara_seed_string( 'flatRate' ),
		),
		'free_shipping' => array(
			'title'            => (string) $shipping['freeShipping']['ar'],
			'requires'         => 'min_amount',
			'min_amount'       => (string) sara_seed_string( 'freeShippingMin' ),
			'ignore_discounts' => 'no',
		),
	);

	$existing = array();
	foreach ( $zone->get_shipping_methods( false, 'admin' ) as $instance_id => $method ) {
		if ( isset( $existing[ $method->id ] ) ) {
			WP_CLI::warning( 'Extra ' . $method->id . ' method (instance ' . $instance_id . ') in the Israel zone; left as it is.' );
			continue;
		}
		$existing[ $method->id ] = (int) $instance_id;
	}

	$order = 1;
	foreach ( sara_seed_shipping_method_ids() as $method_id ) {
		if ( isset( $existing[ $method_id ] ) ) {
			$instance_id = $existing[ $method_id ];
			sara_seed_tally( 'shipping method', 'kept' );
		} else {
			$instance_id = (int) $zone->add_shipping_method( $method_id );
			if ( $instance_id < 1 ) {
				WP_CLI::error( 'Could not add the ' . $method_id . ' shipping method.' );
			}
			sara_seed_tally( 'shipping method', 'created' );
		}
		$key     = 'woocommerce_' . $method_id . '_' . $instance_id . '_settings';
		$current = get_option( $key, array() );
		sara_seed_option( $key, array_merge( is_array( $current ) ? $current : array(), $settings[ $method_id ] ) );
		$wpdb->update(
			$wpdb->prefix . 'woocommerce_shipping_zone_methods',
			array(
				'is_enabled'   => 1,
				'method_order' => $order++,
			),
			array( 'instance_id' => $instance_id )
		);
	}

	$rest = WC_Shipping_Zones::get_zone( 0 );
	if ( $rest && $rest->get_shipping_methods( true ) ) {
		WP_CLI::warning( 'The "rest of the world" zone has enabled shipping methods. The store ships only in Israel.' );
	}
	WC_Cache_Helper::get_transient_version( 'shipping', true );
	sara_seed_log( 'Shipping zone ' . $zone->get_id() . ' (IL): pickup, flat rate ' . $settings['flat_rate']['cost'] . ', free from ' . $settings['free_shipping']['min_amount'] . '.' );
}

/** Cash on delivery as the only payment method. */
function sara_seed_woo_payments(): void {
	$cod     = sara_seed_string( 'cod' );
	$current = get_option( 'woocommerce_cod_settings', array() );
	sara_seed_option(
		'woocommerce_cod_settings',
		array_merge(
			is_array( $current ) ? $current : array(),
			array(
				'enabled'            => 'yes',
				'title'              => (string) $cod['title']['ar'],
				'description'        => (string) $cod['description']['ar'],
				'instructions'       => (string) $cod['instructions']['ar'],
				'enable_for_methods' => sara_seed_shipping_method_ids(),
				'enable_for_virtual' => 'yes',
			)
		)
	);
	foreach ( array( 'bacs', 'cheque', 'paypal' ) as $gateway ) {
		$settings = get_option( 'woocommerce_' . $gateway . '_settings' );
		if ( is_array( $settings ) && 'no' !== ( $settings['enabled'] ?? 'no' ) ) {
			$settings['enabled'] = 'no';
			sara_seed_option( 'woocommerce_' . $gateway . '_settings', $settings );
		}
	}
	sara_seed_log( 'Payment: cash on delivery for pickup, flat rate and free shipping.' );
}

/** Creates or relabels the global size attribute (taxonomy pa_size). Run 1 only (see S2 4.4). */
function sara_seed_woo_size_attribute(): void {
	$label = sara_seed_size_labels()['ar'];
	$id    = (int) wc_attribute_taxonomy_id_by_name( 'size' );
	if ( $id < 1 ) {
		$result = wc_create_attribute(
			array(
				'name'         => $label,
				'slug'         => 'size',
				'type'         => 'select',
				'order_by'     => 'menu_order',
				'has_archives' => false,
			)
		);
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( 'pa_size: ' . $result->get_error_message() );
		}
		sara_seed_tally( 'attribute', 'created' );
		sara_seed_log( 'Created the size attribute (pa_size).' );
		return;
	}
	$attribute = wc_get_attribute( $id );
	if ( $attribute && ( $attribute->name !== $label || 'menu_order' !== $attribute->order_by ) ) {
		$result = wc_update_attribute(
			$id,
			array(
				'name'         => $label,
				'slug'         => 'size',
				'type'         => 'select',
				'order_by'     => 'menu_order',
				'has_archives' => false,
			)
		);
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( 'pa_size: ' . $result->get_error_message() );
		}
		sara_seed_tally( 'attribute', 'updated' );
	} else {
		sara_seed_tally( 'attribute', 'kept' );
	}
}

/**
 * Live Arabic sources and their he/en texts for every WooCommerce string woo-poly translates.
 *
 * @param string[]|null $problems Null: stop at the first mismatch. An array: collect mismatches in it (run 3).
 * @return array<string, array<string, string>> label => array( source, he, en ).
 */
function sara_seed_woo_string_pairs( ?array &$problems = null ): array {
	$pairs = array();
	$add   = static function ( string $label, string $live, array $texts ) use ( &$pairs, &$problems ) {
		$problem = '';
		if ( '' === $live ) {
			$problem = 'No live value for ' . $label . '.';
		} elseif ( $live !== $texts['ar'] ) {
			$problem = $label . ': the stored value differs from the seed text. Re-run run-1-languages.php.';
		}
		if ( '' !== $problem ) {
			if ( null === $problems ) {
				WP_CLI::error( $problem );
			}
			$problems[] = $problem;
			return;
		}
		$pairs[ $label ] = array(
			'source' => $live,
			'he'     => (string) $texts['he'],
			'en'     => (string) $texts['en'],
		);
	};

	$cod = (array) get_option( 'woocommerce_cod_settings', array() );
	foreach ( array( 'title', 'description', 'instructions' ) as $field ) {
		$add( 'cod ' . $field, (string) ( $cod[ $field ] ?? '' ), sara_seed_string( 'cod.' . $field ) );
	}

	$shipping_keys = array(
		'local_pickup'  => 'shipping.pickup',
		'flat_rate'     => 'shipping.flatRate',
		'free_shipping' => 'shipping.freeShipping',
	);
	foreach ( WC_Shipping_Zones::get_zones( 'admin' ) as $data ) {
		$zone = new WC_Shipping_Zone( (int) $data['id'] );
		foreach ( $zone->get_shipping_methods( true, 'admin' ) as $method ) {
			if ( isset( $shipping_keys[ $method->id ] ) ) {
				$settings = (array) get_option( $method->get_instance_option_key(), array() );
				$add( 'shipping ' . $method->id, (string) ( $settings['title'] ?? '' ), sara_seed_string( $shipping_keys[ $method->id ] ) );
			}
		}
	}

	$add( 'store notice', (string) get_option( 'woocommerce_demo_store_notice', '' ), sara_seed_string( 'storeNotice' ) );
	$add( 'email footer', (string) get_option( 'woocommerce_email_footer_text', '' ), sara_seed_string( 'emailFooter' ) );
	$add( 'email from name', (string) get_option( 'woocommerce_email_from_name', '' ), sara_seed_center_names() );
	$add( 'blogname', (string) get_option( 'blogname', '' ), sara_seed_center_names() );
	foreach ( sara_seed_policy_texts() as $option => $texts ) {
		$add( $option, (string) get_option( $option, '' ), $texts );
	}
	foreach ( wc_get_attribute_taxonomies() as $attr ) {
		if ( 'size' === $attr->attribute_name ) {
			$add( 'size attribute label', (string) $attr->attribute_label, sara_seed_size_labels() );
		}
	}
	return $pairs;
}

/**
 * Plugin strings (sara-shop-core): bundled Arabic source with its Hebrew and English texts.
 *
 * @return array<string, array<string, string>> label => array( source, he, en ).
 */
function sara_seed_plugin_string_pairs(): array {
	if ( ! function_exists( 'sara_shop_string_defaults' ) ) {
		WP_CLI::warning( 'sara-shop-core is not active: its strings are not translated.' );
		return array();
	}
	$pairs = array();
	foreach ( sara_shop_string_defaults() as $key => $texts ) {
		$pairs[ 'plugin ' . $key ] = array(
			'source' => (string) $texts['ar'],
			'he'     => (string) $texts['he'],
			'en'     => (string) $texts['en'],
		);
	}
	return $pairs;
}
