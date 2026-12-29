<?php
/**
 * Closes WordPress doors a store may not use. Each one is a setting.
 *
 * @package MagazaBekcisi
 */

defined( 'ABSPATH' ) || exit;

class Magaza_Bekcisi_Hardening {

	const HEADERS = array(
		'X-Content-Type-Options' => 'nosniff',
		'X-Frame-Options'        => 'SAMEORIGIN',
		'Referrer-Policy'        => 'strict-origin-when-cross-origin',
	);

	/**
	 * Register hooks for the settings that are on.
	 */
	public static function init() {
		if ( Magaza_Bekcisi_Settings::get( 'close_xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array' );
			add_filter( 'pings_open', '__return_false' );
			add_filter( 'wp_headers', array( __CLASS__, 'drop_pingback_header' ) );
		}
		if ( Magaza_Bekcisi_Settings::get( 'close_app_passwords' ) ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}
		if ( Magaza_Bekcisi_Settings::get( 'security_headers' ) ) {
			add_filter( 'wp_headers', array( __CLASS__, 'add_security_headers' ), 99 );
		}
		if ( Magaza_Bekcisi_Settings::get( 'close_file_editor' ) ) {
			add_filter( 'map_meta_cap', array( __CLASS__, 'close_file_editor' ), 10, 2 );
		}
		if ( Magaza_Bekcisi_Settings::get( 'hide_users' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'close_author_pages' ), 1 );
			add_filter( 'rest_endpoints', array( __CLASS__, 'close_user_api' ) );
			add_filter( 'oembed_response_data', array( __CLASS__, 'strip_oembed_author' ) );
			add_filter( 'the_author', array( __CLASS__, 'hide_feed_author' ) );
			add_filter( 'comment_class', array( __CLASS__, 'strip_comment_class' ) );
			add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'drop_user_sitemap' ), 10, 2 );
			add_filter( 'rank_math/json_ld', array( __CLASS__, 'strip_schema_author' ), 999 );
			add_filter( 'authenticate', array( __CLASS__, 'same_login_error' ), 99 );
		}
	}

	/**
	 * Add only the headers nobody else sends: the server, another plugin or the theme may have its own.
	 *
	 * @param array $headers Response headers.
	 * @return array
	 */
	public static function add_security_headers( $headers ) {
		$sent = array_merge( (array) get_option( Magaza_Bekcisi_Files::HEADERS, array() ), array_map( 'strtolower', array_keys( $headers ) ) );
		foreach ( headers_list() as $line ) {
			$sent[] = strtolower( strtok( $line, ':' ) );
		}
		foreach ( self::HEADERS as $name => $value ) {
			if ( ! in_array( strtolower( $name ), $sent, true ) ) {
				$headers[ $name ] = $value;
			}
		}
		return $headers;
	}

	/**
	 * Same effect as DISALLOW_FILE_EDIT. Updates and installs keep working.
	 *
	 * @param string[] $caps Needed capabilities.
	 * @param string   $cap  Capability asked for.
	 * @return string[]
	 */
	public static function close_file_editor( $caps, $cap ) {
		if ( in_array( $cap, array( 'edit_files', 'edit_plugins', 'edit_themes' ), true ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
	}

	/**
	 * @param array $headers Response headers.
	 * @return array
	 */
	public static function drop_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Answer author pages and ?author=N with a plain 404: a redirect would reveal the login name.
	 */
	public static function close_author_pages() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! is_author() && ! isset( $_GET['author'] ) ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		remove_action( 'template_redirect', 'redirect_canonical' );
	}

	/**
	 * @param array $endpoints REST routes.
	 * @return array
	 */
	public static function close_user_api( $endpoints ) {
		// Customers have accounts too, only people who write content need the list.
		if ( ! current_user_can( 'edit_posts' ) ) {
			unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
		return $endpoints;
	}

	/**
	 * @param array $data oEmbed data.
	 * @return array
	 */
	public static function strip_oembed_author( $data ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}

	/**
	 * Name the store as the writer in feeds: the display name is the login name unless somebody changed it.
	 *
	 * @param string $name Display name.
	 * @return string
	 */
	public static function hide_feed_author( $name ) {
		return is_feed() ? get_bloginfo( 'name' ) : $name;
	}

	/**
	 * WordPress adds the login name to the class of comments and reviews written by members.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public static function strip_comment_class( $classes ) {
		return array_filter(
			$classes,
			static function ( $name ) {
				return 0 !== strpos( $name, 'comment-author-' );
			}
		);
	}

	/**
	 * @param WP_Sitemaps_Provider $provider Provider.
	 * @param string               $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public static function drop_user_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Remove people and author references from Rank Math's structured data.
	 *
	 * @param array $data Schema graph.
	 * @return array
	 */
	public static function strip_schema_author( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		foreach ( $data as $key => $entity ) {
			if ( ! is_array( $entity ) ) {
				continue;
			}
			if ( 'publisher' !== $key && in_array( 'Person', (array) ( $entity['@type'] ?? '' ), true ) ) {
				unset( $data[ $key ] );
				continue;
			}
			unset( $data[ $key ]['author'] );
		}
		return $data;
	}

	/**
	 * Give one answer for a wrong user name and a wrong password.
	 *
	 * @param WP_User|WP_Error|null $user Result so far.
	 * @return WP_User|WP_Error|null
	 */
	public static function same_login_error( $user ) {
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new WP_Error( 'magaza_bekcisi_login_failed', esc_html__( 'Kullanıcı adı veya şifre hatalı.', 'magaza-bekcisi' ) );
		}
		return $user;
	}
}
