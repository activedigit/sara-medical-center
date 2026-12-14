<?php
/**
 * Plugin Name:       Sara Shop Core
 * Description:       Store logic for the Sara Medical Center shop: the featured products endpoint used by the main site, price ranges with a plain hyphen, a pickup checkout without an address, pickup details, the WhatsApp follow-up on the thank-you page, policy links at checkout, order email fixes, place names that stay on one line and the store's translatable strings.
 * Version:           1.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * Author:            Active Digit
 * License:           GPL-2.0-or-later
 * Text Domain:       sara-shop-core
 *
 * @package SaraShopCore
 */

defined( 'ABSPATH' ) || exit;

define( 'SARA_SHOP_CORE_VERSION', '1.1.0' );
define( 'SARA_SHOP_CORE_FILE', __FILE__ );
define( 'SARA_SHOP_CORE_DIR', plugin_dir_path( __FILE__ ) );

/*
 * The main site this store links back to, without a trailing slash. Site pages live at
 * SARA_SITE_URL/{lang}/{path}. Override in wp-config.php (for example the dev server while developing).
 */
if ( ! defined( 'SARA_SITE_URL' ) ) {
	define( 'SARA_SITE_URL', 'https://saramedical.co.il' );
}

/* The center's WhatsApp number in international format, digits only. */
if ( ! defined( 'SARA_WHATSAPP_NUMBER' ) ) {
	define( 'SARA_WHATSAPP_NUMBER', '97248848080' );
}

require_once SARA_SHOP_CORE_DIR . 'includes/languages.php';
require_once SARA_SHOP_CORE_DIR . 'includes/strings.php';
require_once SARA_SHOP_CORE_DIR . 'includes/nowrap.php';
require_once SARA_SHOP_CORE_DIR . 'includes/prices.php';
require_once SARA_SHOP_CORE_DIR . 'includes/rest-featured.php';
require_once SARA_SHOP_CORE_DIR . 'includes/products.php';
require_once SARA_SHOP_CORE_DIR . 'includes/thankyou.php';
require_once SARA_SHOP_CORE_DIR . 'includes/pickup.php';
require_once SARA_SHOP_CORE_DIR . 'includes/checkout.php';
require_once SARA_SHOP_CORE_DIR . 'includes/emails.php';

/*
 * Orders are read only through WooCommerce CRUD, so the plugin works with both order storages. The checkout rules
 * (pickup without an address, privacy text, terms link) hook the classic checkout only, so the Cart and Checkout
 * blocks are declared incompatible: the editor then warns before anyone switches the pages to the blocks.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', SARA_SHOP_CORE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', SARA_SHOP_CORE_FILE, false );
		}
	}
);
