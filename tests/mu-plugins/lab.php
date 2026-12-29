<?php
/**
 * Test site only, never shipped: lets a test choose its visitor address and settings, and move time forward.
 *
 * @package MagazaBekcisi
 */

if ( ! empty( $_SERVER['HTTP_X_LAB_IP'] ) ) {
	$_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_LAB_IP'];
}
// Playground tidies "/../" away before PHP sees it, Apache reports the address as it was sent.
if ( ! empty( $_SERVER['HTTP_X_LAB_URI'] ) ) {
	$_SERVER['REQUEST_URI'] = $_SERVER['HTTP_X_LAB_URI'];
}
add_filter( 'pre_wp_mail', '__return_true' );

// Settings for one request, so a test does not change the next one.
add_filter(
	'option_magaza_bekcisi',
	static function ( $settings ) {
		$own = json_decode( wp_unslash( $_SERVER['HTTP_X_LAB_SETTINGS'] ?? '' ), true );
		return array_merge( (array) $settings, (array) $own );
	}
);

/**
 * Prepare the store. The last option tells the tests that everything is ready.
 */
function mbekci_lab_setup() {
	update_option( 'permalink_structure', '/%postname%/' );
	flush_rewrite_rules();
	update_option( 'magaza_bekcisi', Magaza_Bekcisi_Settings::DEFAULTS );
	wp_create_user( 'musteri', 'musteri-sifre', 'musteri@example.com' );
	wp_set_password( 'yonetici-sifre', 1 );

	if ( class_exists( 'WooCommerce' ) ) {
		update_option( 'woocommerce_coming_soon', 'no' );
		update_option( 'woocommerce_default_country', 'TR:TR34' );
		update_option( 'woocommerce_bacs_settings', array( 'enabled' => 'yes', 'title' => 'Havale' ) );
		$product = new WC_Product_Simple();
		$product->set_name( 'Deneme' );
		$product->set_regular_price( '10' );
		$product->set_virtual( true );
		$product->set_status( 'publish' );
		update_option( 'mbekci_lab_product', $product->save() );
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
function mbekci_lab_shift( $value, $seconds ) {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = mbekci_lab_shift( $item, $seconds );
		}
		return $value;
	}
	return is_numeric( $value ) && $value > 1000000000 ? $value - $seconds : $value;
}

// Remember which visitor a stored value belongs to, so time can pass for one visitor alone.
add_action(
	'set_transient',
	static function ( $name ) {
		if ( 0 === strpos( $name, 'mbekci_' ) ) {
			update_option( 'lab_owner_' . $name, $_SERVER['REMOTE_ADDR'], false );
		}
	}
);

add_action(
	'init',
	static function () {
		if ( ! isset( $_GET['lab'] ) ) {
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
						$moved += (int) update_option( $option, mbekci_lab_shift( get_option( $option ), (int) $_GET['seconds'] ) );
					}
				}
			}
		}
		echo wp_json_encode( array( 'ready' => (bool) get_option( 'lab_ready' ), 'product' => (int) get_option( 'mbekci_lab_product' ), 'moved' => $moved ) );
		exit;
	},
	0
);
