<?php
/**
 * Sign-in rules: closed abroad (optional) and locked after repeated wrong passwords.
 *
 * @package MagazaBekcisi
 */

defined( 'ABSPATH' ) || exit;

class Magaza_Bekcisi_Login {

	const WINDOW    = 900;            // Wrong passwords are counted over 15 minutes.
	const LONG_LOCK = DAY_IN_SECONDS; // Third lock within a day.

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'login_init', array( __CLASS__, 'close_screen_abroad' ), 1 );
		add_filter( 'authenticate', array( __CLASS__, 'refuse_abroad' ), 100, 3 );
		add_action( 'wp_authenticate_application_password_errors', array( __CLASS__, 'refuse_app_password_abroad' ) );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'refuse_registration_abroad' ) );

		add_filter( 'authenticate', array( __CLASS__, 'refuse_locked' ), 101, 3 );
		add_action( 'wp_login_failed', array( __CLASS__, 'count_failure' ), 1 );
		add_action( 'wp_login', array( __CLASS__, 'forget_failures' ), 10, 2 );
	}

	/**
	 * Whether the country rule closes sign-in for this visitor.
	 *
	 * @return bool
	 */
	private static function is_closed() {
		return Magaza_Bekcisi_Settings::get( 'foreign_login' ) && Magaza_Bekcisi_Visitor::is_foreign();
	}

	/**
	 * Close wp-login.php abroad. Signing out and password-protected pages keep working.
	 */
	public static function close_screen_abroad() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( in_array( $action, array( 'logout', 'postpass' ), true ) || ! self::is_closed() ) {
			return;
		}
		nocache_headers();
		wp_die( esc_html__( 'Giriş yalnızca Türkiye’den yapılabilir.', 'magaza-bekcisi' ), esc_html__( 'Giriş kapalı', 'magaza-bekcisi' ), array( 'response' => 403 ) );
	}

	/**
	 * Close every other sign-in route abroad (account page, XML-RPC), even with the right password.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username User name.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public static function refuse_abroad( $user, $username, $password ) {
		if ( ( '' === (string) $username && '' === (string) $password ) || ! self::is_closed() ) {
			return $user;
		}
		return new WP_Error( 'magaza_bekcisi_foreign', esc_html__( 'Giriş yalnızca Türkiye’den yapılabilir.', 'magaza-bekcisi' ) );
	}

	/**
	 * Application passwords skip the "authenticate" filter. Wrong ones are not counted: they are too long
	 * to guess, and a site behind an HTTP password would lock its own owner out.
	 *
	 * @param WP_Error $error Errors so far.
	 */
	public static function refuse_app_password_abroad( $error ) {
		if ( self::is_closed() && ! Magaza_Bekcisi_Requests::is_exempt_path() ) {
			$error->add( 'magaza_bekcisi_foreign', esc_html__( 'Giriş yalnızca Türkiye’den yapılabilir.', 'magaza-bekcisi' ), array( 'status' => 403 ) );
		}
	}

	/**
	 * @param WP_Error $errors Registration errors.
	 * @return WP_Error
	 */
	public static function refuse_registration_abroad( $errors ) {
		if ( $errors instanceof WP_Error && self::is_closed() ) {
			$errors->add( 'magaza_bekcisi_foreign', esc_html__( 'Giriş yalnızca Türkiye’den yapılabilir.', 'magaza-bekcisi' ) );
		}
		return $errors;
	}

	/**
	 * Seconds left on this visitor's lock.
	 *
	 * @return int
	 */
	private static function lock_left() {
		return max( 0, (int) get_transient( 'mbekci_lock_' . Magaza_Bekcisi_Visitor::counter_id() ) - time() );
	}

	/**
	 * Refuse a locked address, even with the right password. After a wrong password the visitor's other
	 * requests wait until count_failure() has counted it, so passwords sent together do not all get an answer.
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username User name.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public static function refuse_locked( $user, $username, $password ) {
		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}
		if ( ! self::is_limited() ) {
			return $user;
		}
		Magaza_Bekcisi_Visitor::hold();
		$left = self::lock_left();
		if ( $left > 0 || $user instanceof WP_User ) {
			Magaza_Bekcisi_Visitor::release();
		}
		if ( $left < 1 ) {
			return $user;
		}
		return new WP_Error(
			'magaza_bekcisi_locked',
			/* translators: %d: minutes. */
			esc_html( sprintf( __( 'Çok fazla hatalı şifre girildi. Lütfen %d dakika sonra yeniden deneyin.', 'magaza-bekcisi' ), (int) ceil( $left / 60 ) ) )
		);
	}

	/**
	 * Whether wrong passwords are counted for this visitor. The constant is the way back in for an owner
	 * whose address is locked.
	 *
	 * @return bool
	 */
	private static function is_limited() {
		if ( defined( 'MAGAZA_BEKCISI_UNLOCK' ) && MAGAZA_BEKCISI_UNLOCK ) {
			return false;
		}
		return (int) Magaza_Bekcisi_Settings::get( 'login_tries' ) > 0 && '' !== Magaza_Bekcisi_Visitor::counter_id() && ! Magaza_Bekcisi_Visitor::is_allowed_ip();
	}

	/**
	 * Count a wrong password and lock the address at the limit. Abroad: half the tries, twice the time.
	 *
	 * @param string $username User name or e-mail address that was tried.
	 */
	public static function count_failure( $username ) {
		if ( ! self::is_limited() ) {
			return;
		}
		Magaza_Bekcisi_Visitor::hold();
		// Trying again while locked must not make the lock longer.
		if ( self::lock_left() < 1 ) {
			self::add_failure( $username );
		}
		Magaza_Bekcisi_Visitor::release();
	}

	/**
	 * Add one wrong password to the visitor's count.
	 *
	 * @param string $username User name or e-mail address that was tried.
	 */
	private static function add_failure( $username ) {
		$id      = Magaza_Bekcisi_Visitor::counter_id();
		$foreign = Magaza_Bekcisi_Visitor::is_foreign();
		$tries   = (int) Magaza_Bekcisi_Settings::get( 'login_tries' );
		$tries   = $foreign ? max( 1, intdiv( $tries, 2 ) ) : $tries;

		// The time runs from the first wrong password. Counted by name, so that one account cannot clear another's.
		$fails = (array) get_transient( 'mbekci_fail_' . $id );
		if ( ( $fails['end'] ?? 0 ) <= time() ) {
			$fails = array(
				'end'   => time() + self::WINDOW,
				'names' => array(),
			);
		}
		$name                    = self::name_id( $username );
		$fails['names'][ $name ] = ( $fails['names'][ $name ] ?? 0 ) + 1;
		if ( array_sum( $fails['names'] ) < $tries ) {
			set_transient( 'mbekci_fail_' . $id, $fails, $fails['end'] - time() );
			return;
		}

		$locks = (int) get_transient( 'mbekci_locks_' . $id ) + 1;
		set_transient( 'mbekci_locks_' . $id, $locks, DAY_IN_SECONDS );
		$seconds = (int) Magaza_Bekcisi_Settings::get( 'login_minutes' ) * MINUTE_IN_SECONDS * ( $foreign ? 2 : 1 );
		$seconds = $locks > 2 ? max( $seconds, self::LONG_LOCK ) : $seconds;
		set_transient( 'mbekci_lock_' . $id, time() + $seconds, $seconds );
		delete_transient( 'mbekci_fail_' . $id );
	}

	/**
	 * A successful sign-in clears the wrong passwords of that account only. Otherwise anybody with a
	 * customer account could keep guessing the owner's password.
	 *
	 * @param string  $login Login name.
	 * @param WP_User $user  User.
	 */
	public static function forget_failures( $login, $user = null ) {
		Magaza_Bekcisi_Visitor::hold();
		$key   = 'mbekci_fail_' . Magaza_Bekcisi_Visitor::counter_id();
		$fails = (array) get_transient( $key );
		if ( ! empty( $fails['names'] ) && $fails['end'] > time() ) {
			unset( $fails['names'][ self::name_id( $login ) ] );
			if ( $user instanceof WP_User ) {
				unset( $fails['names'][ self::name_id( $user->user_email ) ] );
			}
			set_transient( $key, $fails, $fails['end'] - time() );
		}
		Magaza_Bekcisi_Visitor::release();
	}

	/**
	 * A user name as it is kept in the counter. WordPress ignores its case.
	 *
	 * @param string $name User name or e-mail address.
	 * @return string
	 */
	private static function name_id( $name ) {
		return md5( strtolower( (string) $name ) );
	}
}
