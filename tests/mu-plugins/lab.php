<?php
/**
 * Test site only, never shipped: lets a test choose its visitor address and settings, move time forward and
 * run code. Does nothing unless the test server defines KEPENKALE_LAB.
 *
 * @package Kepenkale
 */

if ( ! defined( 'KEPENKALE_LAB' ) || ! KEPENKALE_LAB ) {
	return;
}
if ( ! empty( $_SERVER['HTTP_X_LAB_UNLOCK'] ) ) {
	define( 'KEPENKALE_UNLOCK', true );
}
if ( ! empty( $_SERVER['HTTP_X_LAB_IP'] ) ) {
	$_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_LAB_IP'];
}
// Keep e-mails instead of sending them.
add_filter(
	'pre_wp_mail',
	static function ( $sent, $mail ) {
		$mails   = get_option( 'lab_mails', array() );
		$mails[] = $mail['subject'] . "\n" . $mail['message'];
		update_option( 'lab_mails', $mails );
		return true;
	},
	10,
	2
);

// A database without named locks.
if ( ! empty( $_SERVER['HTTP_X_LAB_NO_LOCKS'] ) ) {
	add_filter(
		'query',
		static function ( $query ) {
			return false !== strpos( $query, '_LOCK(' ) ? 'SELECT no_such_function()' : $query;
		}
	);
}

// A server that cannot reach itself.
if ( ! empty( $_SERVER['HTTP_X_LAB_OFFLINE'] ) ) {
	add_filter(
		'pre_http_request',
		static function () {
			return new WP_Error( 'lab', 'no answer' );
		}
	);
}

// Settings for one request, so a test does not change the next one.
add_filter(
	'option_kepenkale',
	static function ( $settings ) {
		$own = json_decode( rawurldecode( $_SERVER['HTTP_X_LAB_SETTINGS'] ?? '' ), true );
		return array_merge( (array) $settings, (array) $own );
	}
);

/**
 * The rules of WordPress, written by hand: the plugin has to work next to them.
 */
function kepenkale_lab_htaccess() {
	file_put_contents( ABSPATH . '.htaccess', "# BEGIN WordPress\nRewriteEngine On\nRewriteBase /\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . /index.php [L]\n# END WordPress\n" );
}

/**
 * Prepare the store. The last option tells the tests that everything is ready.
 */
function kepenkale_lab_setup() {
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	flush_rewrite_rules();
	kepenkale_lab_htaccess();
	update_option( 'kepenkale', Kepenkale_Settings::DEFAULTS );
	wp_create_user( 'musteri', 'musteri-sifre', 'musteri@example.com' );

	if ( class_exists( 'WooCommerce' ) ) {
		update_option( 'woocommerce_coming_soon', 'no' );
		update_option( 'woocommerce_default_country', 'TR:TR34' );
		update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes', 'title' => 'Havale' ) );
		$product = new WC_Product_Simple();
		$product->set_name( 'Deneme' );
		$product->set_regular_price( '10' );
		$product->set_virtual( true );
		$product->set_status( 'publish' );
		update_option( 'kepenkale_lab_product', $product->save() );
	}
	update_option( 'lab_ready', 1 );
}

/**
 * Move every moment inside a stored value back.
 *
 * @param mixed $value   Value.
 * @param int   $seconds Seconds.
 * @return mixed
 */
function kepenkale_lab_shift( $value, $seconds ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = kepenkale_lab_shift( $item, $seconds );
		}
		return $value;
	}
	return is_numeric( $value ) && $value > 1000000000 ? $value - $seconds : $value;
}

// Remember which visitor a stored value belongs to, so time can pass for one visitor alone.
add_action(
	'set_transient',
	static function ( $name ) {
		if ( 0 === strpos( $name, 'kepenkale_' ) ) {
			update_option( 'lab_owner_' . $name, $_SERVER['REMOTE_ADDR'], false );
		}
	}
);

// Code sent by a test, its return value is the answer.
add_action(
	'wp_loaded',
	static function () {
		if ( isset( $_GET['lab'] ) && 'php' === $_GET['lab'] ) {
			require_once ABSPATH . 'wp-admin/includes/admin.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			echo wp_json_encode( array( 'result' => eval( file_get_contents( 'php://input' ) ) ) );
			exit;
		}
	}
);

add_action(
	'init',
	static function () {
		if ( ! isset( $_GET['lab'] ) || 'php' === $_GET['lab'] ) {
			return;
		}
		$moved = 0;
		if ( 'later' === $_GET['lab'] ) {
			global $wpdb;
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'lab_owner_%%' AND option_value = %s", $_SERVER['REMOTE_ADDR'] ) );
			foreach ( $names as $name ) {
				foreach ( array( '_transient_', '_transient_timeout_' ) as $prefix ) {
					$option = $prefix . substr( $name, strlen( 'lab_owner_' ) );
					if ( false !== get_option( $option ) ) {
						$moved += (int) update_option( $option, kepenkale_lab_shift( get_option( $option ), (int) $_GET['seconds'] ) );
					}
				}
			}
		}
		echo wp_json_encode( array( 'ready' => (bool) get_option( 'lab_ready' ), 'product' => (int) get_option( 'kepenkale_lab_product' ), 'moved' => $moved ) );
		exit;
	},
	0
);
