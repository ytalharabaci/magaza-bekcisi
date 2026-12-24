<?php
/**
 * Plugin Name:       Mağaza Bekçisi
 * Plugin URI:        https://github.com/ytalharabaci/magaza-bekcisi
 * Description:       Blocks sign-ins, orders or all visits from outside Turkey and limits login and order attempts. Made for WooCommerce stores that sell only in Turkey.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Yusuf Talha ARABACI
 * Author URI:        https://github.com/ytalharabaci
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       magaza-bekcisi
 * Domain Path:       /languages
 * WC requires at least: 8.0
 *
 * @package MagazaBekcisi
 */

defined( 'ABSPATH' ) || exit;

define( 'MAGAZA_BEKCISI_VERSION', '1.0.0' );
define( 'MAGAZA_BEKCISI_FILE', __FILE__ );
define( 'MAGAZA_BEKCISI_DIR', plugin_dir_path( __FILE__ ) );

require_once MAGAZA_BEKCISI_DIR . 'includes/class-magaza-bekcisi-settings.php';
require_once MAGAZA_BEKCISI_DIR . 'includes/class-magaza-bekcisi-visitor.php';
require_once MAGAZA_BEKCISI_DIR . 'includes/class-magaza-bekcisi-requests.php';
require_once MAGAZA_BEKCISI_DIR . 'includes/class-magaza-bekcisi-login.php';
require_once MAGAZA_BEKCISI_DIR . 'includes/class-magaza-bekcisi-orders.php';
require_once MAGAZA_BEKCISI_DIR . 'includes/class-magaza-bekcisi-hardening.php';
require_once MAGAZA_BEKCISI_DIR . 'includes/class-magaza-bekcisi-alerts.php';

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'magaza-bekcisi', false, dirname( plugin_basename( MAGAZA_BEKCISI_FILE ) ) . '/languages' );
	},
	0
);

// The plugin only adds checks around orders, so both order storage types and both checkouts work.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MAGAZA_BEKCISI_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MAGAZA_BEKCISI_FILE, true );
		}
	}
);

Magaza_Bekcisi_Settings::init();
Magaza_Bekcisi_Requests::init();
Magaza_Bekcisi_Login::init();
Magaza_Bekcisi_Orders::init();
Magaza_Bekcisi_Hardening::init();
Magaza_Bekcisi_Alerts::init();
