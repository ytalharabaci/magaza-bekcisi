<?php
/**
 * E-mails the store owner about manager sign-ins from a new network and new managers.
 *
 * @package MagazaBekcisi
 */

defined( 'ABSPATH' ) || exit;

class Magaza_Bekcisi_Alerts {

	const NETWORKS_KEY = '_magaza_bekcisi_networks';

	/**
	 * Register hooks.
	 */
	public static function init() {
		if ( ! Magaza_Bekcisi_Settings::get( 'alerts' ) ) {
			return;
		}
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 20, 2 );
		add_action( 'add_user_role', array( __CLASS__, 'on_role' ), 10, 2 );
		add_action( 'set_user_role', array( __CLASS__, 'on_role' ), 10, 2 );
	}

	/**
	 * A manager signed in. Only a hash of the first part of the address is kept, so a home
	 * connection whose address changes daily does not send a message every morning.
	 *
	 * @param string  $login Login name.
	 * @param WP_User $user  User.
	 */
	public static function on_login( $login, $user ) {
		$ip = Magaza_Bekcisi_Visitor::ip();
		if ( '' === $ip || ! $user instanceof WP_User || ! ( $user->has_cap( 'manage_options' ) || $user->has_cap( 'manage_woocommerce' ) ) ) {
			return;
		}
		$packed  = inet_pton( $ip );
		$network = wp_hash( bin2hex( substr( $packed, 0, 4 === strlen( $packed ) ? 2 : 4 ) ) );
		$known   = array_filter( (array) get_user_meta( $user->ID, self::NETWORKS_KEY, true ) );
		if ( in_array( $network, $known, true ) ) {
			return;
		}
		$known[] = $network;
		update_user_meta( $user->ID, self::NETWORKS_KEY, array_slice( $known, -20 ) );

		self::send(
			__( 'Admin sign-in from a new network', 'magaza-bekcisi' ),
			sprintf(
				/* translators: 1: user name, 2: IP address, 3: date. */
				__( "User: %1\$s\nIP: %2\$s\nDate: %3\$s\n\nIf this was not you, change your password now and sign out all other sessions on your profile page.", 'magaza-bekcisi' ),
				$user->user_login,
				$ip,
				wp_date( 'd.m.Y H:i' )
			)
		);
	}

	/**
	 * Somebody became an administrator or shop manager.
	 *
	 * @param int    $user_id User ID.
	 * @param string $role    New role.
	 */
	public static function on_role( $user_id, $role ) {
		if ( ! in_array( $role, array( 'administrator', 'shop_manager' ), true ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		self::send(
			__( 'A user was given manager rights', 'magaza-bekcisi' ),
			sprintf(
				/* translators: 1: user name, 2: role, 3: date. */
				__( "User: %1\$s\nRole: %2\$s\nDate: %3\$s\n\nIf this was not you, delete the account and change all passwords.", 'magaza-bekcisi' ),
				$user ? $user->user_login : $user_id,
				$role,
				wp_date( 'd.m.Y H:i' )
			)
		);
	}

	/**
	 * @param string $subject Subject.
	 * @param string $message Plain text body.
	 */
	private static function send( $subject, $message ) {
		$to = Magaza_Bekcisi_Settings::get( 'alert_email' );
		wp_mail( $to ? $to : get_option( 'admin_email' ), '[' . wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) . '] ' . $subject, $message );
	}
}
