<?php
/**
 * Plugin Name:       Kepenkale Store Guard for WooCommerce
 * Plugin URI:        https://github.com/ytalharabaci/magaza-bekcisi
 * Description:       Blocks sign-ins, orders or all visits from outside Turkey and limits login and order attempts. Made for WooCommerce stores that sell only in Turkey.
 * Version:           1.3.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Yusuf Talha ARABACI
 * Author URI:        https://github.com/ytalharabaci
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kepenkale-store-guard
 * WC requires at least: 8.0
 *
 * @package Kepenkale
 */

defined( 'ABSPATH' ) || exit;

define( 'KEPENKALE_VERSION', '1.3.0' );
define( 'KEPENKALE_FILE', __FILE__ );
define( 'KEPENKALE_DIR', plugin_dir_path( __FILE__ ) );

require_once KEPENKALE_DIR . 'includes/class-kepenkale-settings.php';
require_once KEPENKALE_DIR . 'includes/class-kepenkale-visitor.php';
require_once KEPENKALE_DIR . 'includes/class-kepenkale-requests.php';
require_once KEPENKALE_DIR . 'includes/class-kepenkale-login.php';
require_once KEPENKALE_DIR . 'includes/class-kepenkale-orders.php';
require_once KEPENKALE_DIR . 'includes/class-kepenkale-hardening.php';
require_once KEPENKALE_DIR . 'includes/class-kepenkale-alerts.php';
require_once KEPENKALE_DIR . 'includes/class-kepenkale-files.php';

// The plugin only adds checks around orders, so both order storage types and both checkouts work.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KEPENKALE_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KEPENKALE_FILE, true );
		}
	}
);

Kepenkale_Settings::init();
Kepenkale_Requests::init();
Kepenkale_Login::init();
Kepenkale_Orders::init();
Kepenkale_Hardening::init();
Kepenkale_Alerts::init();
Kepenkale_Files::init();
