<?php
/**
 * Closes the site to visitors abroad (optional) and limits requests per minute.
 *
 * @package Kepenkale
 */

defined( 'ABSPATH' ) || exit;

class Kepenkale_Requests {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'check' ), 1 );
	}

	/**
	 * Run the country rule and the request limit.
	 */
	public static function check() {
		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || '' === Kepenkale_Visitor::ip() ) {
			return;
		}
		if ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) || self::is_exempt_path() || Kepenkale_Visitor::is_allowed_ip() ) {
			return;
		}

		// The login screen has its own rule.
		if ( Kepenkale_Settings::get( 'foreign_site' ) && 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) && Kepenkale_Visitor::is_foreign() && ! self::is_search_engine() ) {
			self::no_cache();
			wp_die( esc_html( Kepenkale_Settings::site_message() ), esc_html__( 'Erişim kapalı', 'kepenkale-store-guard' ), array( 'response' => 403 ) );
		}

		$limit = (int) Kepenkale_Settings::get( Kepenkale_Visitor::is_foreign() ? 'rate_foreign' : 'rate_turkey' );
		$id    = Kepenkale_Visitor::counter_id();
		if ( $limit < 1 || '' === $id || ! self::is_costly() ) {
			return;
		}
		$key  = 'kepenkale_rate_' . md5( $id . '|' . floor( time() / 60 ) );
		Kepenkale_Visitor::hold();
		$hits = (int) get_transient( $key ) + 1;
		set_transient( $key, $hits, 90 );
		Kepenkale_Visitor::release();
		if ( $hits > $limit && ! self::is_search_engine() ) {
			self::no_cache();
			header( 'Retry-After: 60' );
			wp_die( esc_html__( 'Çok fazla istek gönderildi. Lütfen bir dakika sonra yeniden deneyin.', 'kepenkale-store-guard' ), esc_html__( 'Çok fazla istek', 'kepenkale-store-guard' ), array( 'response' => 429 ) );
		}
	}

	/**
	 * Keep page caches from storing a refusal.
	 */
	private static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared by page cache plugins.
		}
		do_action( 'litespeed_control_set_nocache', 'kepenkale-store-guard' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache hook.
		nocache_headers();
	}

	/**
	 * Without a persistent object cache every count is a database write, so plain page views are not counted.
	 *
	 * @return bool
	 */
	private static function is_costly() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
		return wp_using_ext_object_cache() || 'get' !== $method || ! empty( $_SERVER['QUERY_STRING'] );
	}

	/**
	 * Payment and shipping callbacks, the key-protected WooCommerce API and the owner's own list.
	 *
	 * Only the path counts, a lookalike text inside the query string does not.
	 *
	 * @return bool
	 */
	public static function is_exempt_path() {
		// WordPress prefers a posted route to the one in the address, so the address proves nothing here.
		if ( isset( $_POST['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return false;
		}
		// Only index.php answers these addresses. Other files, such as the comment form, ignore them.
		$is_front = 'index.php' === ( $GLOBALS['pagenow'] ?? 'index.php' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( $is_front && ! empty( $_GET['wc-api'] ) ) {
			return true;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		if ( $is_front && ! empty( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) {
			$path = '/wp-json/' . ltrim( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), '/' );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// "/wc-api/../file.php" starts like a payment address and opens another file.
		if ( preg_match( '#(^|/)\.\.(/|$)#', rawurldecode( $path ) ) ) {
			return false;
		}
		if ( $is_front && preg_match( '#^/(wc-api/|wp-json/(wc/v\d+|paytr|iyzico|geliver)/)#', $path ) ) {
			return true;
		}
		foreach ( Kepenkale_Settings::lines( 'exempt_paths' ) as $prefix ) {
			if ( 0 === strpos( $path, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Google, Bing and Yandex crawlers. The name alone can be faked, so the address must be in the bundled
	 * list too. Never look the address up in DNS: that would send visitor addresses to other servers.
	 *
	 * @return bool
	 */
	private static function is_search_engine() {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return preg_match( '/google|bingbot|yandex/i', $agent ) && Kepenkale_Visitor::is_crawler_ip();
	}
}
