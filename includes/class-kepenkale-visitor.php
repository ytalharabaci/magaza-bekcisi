<?php
/**
 * Who is asking: visitor address and country. No external service is ever called.
 *
 * @package Kepenkale
 */

defined( 'ABSPATH' ) || exit;

class Kepenkale_Visitor {

	/**
	 * Cloudflare's published ranges (https://www.cloudflare.com/ips/). The CF-* headers are
	 * believed only when the connection comes from one of these.
	 */
	const CLOUDFLARE = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * Read a server variable as text.
	 *
	 * @param string $key Key in $_SERVER.
	 * @return string
	 */
	private static function server( $key ) {
		return isset( $_SERVER[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) ) : '';
	}

	/**
	 * Whether the connection comes from Cloudflare.
	 *
	 * @return bool
	 */
	private static function is_behind_cloudflare() {
		static $result = null;
		if ( null === $result ) {
			$result = self::in_list( self::server( 'REMOTE_ADDR' ), self::CLOUDFLARE );
		}
		return $result;
	}

	/**
	 * Visitor's address. Forwarding headers are ignored unless Cloudflare sent them, because
	 * anybody can write them.
	 *
	 * @return string Valid address, or '' when there is none.
	 */
	public static function ip() {
		$ip = self::server( 'REMOTE_ADDR' );
		if ( self::is_behind_cloudflare() && filter_var( self::server( 'HTTP_CF_CONNECTING_IP' ), FILTER_VALIDATE_IP ) ) {
			$ip = self::server( 'HTTP_CF_CONNECTING_IP' );
		}
		// ::ffff:1.2.3.4 is an IPv4 visitor on an IPv6 socket.
		$ip = preg_replace( '/^::ffff:(?=\d+\.)/i', '', $ip );

		/**
		 * Filters the visitor's address, for servers behind another reverse proxy.
		 *
		 * @param string $ip Address.
		 */
		$ip = (string) apply_filters( 'kepenkale_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Whether the server sees only an internal address: a proxy in front hides the visitors, so all of
	 * them look like one.
	 *
	 * @return bool
	 */
	public static function is_internal() {
		$ip = self::ip();
		return '' !== $ip && ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Name for this visitor's counters. An IPv6 connection has a whole /64 network to pick addresses
	 * from, so the network is counted.
	 *
	 * @return string '' when the visitor cannot be told apart from others and must not be counted.
	 */
	public static function counter_id() {
		$ip = self::ip();
		if ( '' === $ip || self::is_internal() ) {
			return '';
		}
		return md5( false === strpos( $ip, ':' ) ? $ip : substr( inet_pton( $ip ), 0, 8 ) );
	}

	/**
	 * Name of the database lock this request holds, '' for none.
	 *
	 * @var string
	 */
	private static $held = '';

	/**
	 * Let requests of this visitor count one after another. Otherwise many requests sent at the same
	 * moment read the same old count and get past the limit. Other visitors do not wait. When the
	 * database has no such lock or it stays busy, the request goes on without it.
	 */
	public static function hold() {
		global $wpdb;
		$id = self::counter_id();
		if ( '' === $id || '' !== self::$held ) {
			return;
		}
		// The database server may be shared with other sites, so the name has to be our own.
		$name   = 'kepenkale_' . md5( DB_NAME . $wpdb->prefix . $id );
		$silent = $wpdb->suppress_errors();
		$got    = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function for locks.
		$wpdb->suppress_errors( $silent );
		if ( '1' === (string) $got ) {
			self::$held = $name;
		}
	}

	/**
	 * Let the next request of this visitor count. The database does it too when a request ends.
	 */
	public static function release() {
		global $wpdb;
		if ( '' !== self::$held ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::$held ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function for locks.
			self::$held = '';
		}
	}

	/**
	 * Visitor's country.
	 *
	 * @return string "TR", another two-letter code, "ZZ" for "somewhere else", '' for unknown.
	 */
	public static function country() {
		// Behind Cloudflare the server's own GeoIP variable describes Cloudflare, not the visitor.
		$keys = self::is_behind_cloudflare() ? array( 'HTTP_CF_IPCOUNTRY' ) : array( 'GEOIP_COUNTRY_CODE', 'MM_COUNTRY_CODE', 'REDIRECT_GEOIP_COUNTRY_CODE' );
		foreach ( $keys as $key ) {
			$code = strtoupper( self::server( $key ) );
			if ( preg_match( '/^[A-Z][A-Z0-9]$/', $code ) && 'XX' !== $code ) {
				return $code;
			}
		}

		$in_turkey = self::is_turkish( self::ip() );
		if ( null === $in_turkey ) {
			return '';
		}
		return $in_turkey ? 'TR' : 'ZZ';
	}

	/**
	 * Look an address up in the bundled list.
	 *
	 * @param string $ip Address.
	 * @return bool|null Null for private addresses and when the list is unusable.
	 */
	private static function is_turkish( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return null;
		}
		$list = self::list_data()[ self::family( $ip ) ] ?? array();
		return count( $list ) < 100 ? null : self::is_listed( $ip, $list );
	}

	/**
	 * Whether the visitor's address belongs to the crawlers of a search engine.
	 *
	 * @return bool
	 */
	public static function is_crawler_ip() {
		$ip = self::ip();
		return filter_var( $ip, FILTER_VALIDATE_IP ) && self::is_listed( $ip, self::list_data( 'search-engine' )[ self::family( $ip ) ] ?? array() );
	}

	/**
	 * Part of a bundled list that holds this kind of address.
	 *
	 * @param string $ip Address.
	 * @return string
	 */
	private static function family( $ip ) {
		return false !== strpos( $ip, '.' ) ? 'v4' : 'v6';
	}

	/**
	 * Find an address in a sorted list of "from-to".
	 *
	 * @param string   $ip   Valid address.
	 * @param string[] $list Ranges of the same family.
	 * @return bool
	 */
	private static function is_listed( $ip, $list ) {
		// Fixed-length hexadecimal text sorts like the number it stands for (IPv6: first 64 bits).
		$needle = substr( bin2hex( inet_pton( $ip ) ), 0, 'v4' === self::family( $ip ) ? 8 : 16 );
		$low    = 0;
		$high   = count( $list ) - 1;
		while ( $low <= $high ) {
			$mid                = intdiv( $low + $high, 2 );
			list( $from, $to ) = explode( '-', $list[ $mid ] );
			if ( strcmp( $needle, $from ) < 0 ) {
				$high = $mid - 1;
			} elseif ( strcmp( $needle, $to ) > 0 ) {
				$low = $mid + 1;
			} else {
				return true;
			}
		}
		return false;
	}

	/**
	 * A bundled address list.
	 *
	 * @param string $name "turkey" or "search-engine".
	 * @return array{date?: string, v4?: string[], v6?: string[]}
	 */
	public static function list_data( $name = 'turkey' ) {
		static $data = array();
		if ( ! isset( $data[ $name ] ) ) {
			$file          = KEPENKALE_DIR . 'data/' . $name . '-ip-ranges.php';
			$data[ $name ] = is_readable( $file ) ? (array) include $file : array();
		}
		return $data[ $name ];
	}

	/**
	 * Whether the store owner listed this address as always allowed.
	 *
	 * @return bool
	 */
	public static function is_allowed_ip() {
		return self::in_list( self::ip(), Kepenkale_Settings::lines( 'allowed_ips' ) );
	}

	/**
	 * Whether the country rules apply to this visitor. Unknown countries are let through.
	 *
	 * @return bool
	 */
	public static function is_foreign() {
		if ( defined( 'KEPENKALE_ALLOW_FOREIGN' ) && KEPENKALE_ALLOW_FOREIGN ) {
			return false;
		}
		return ! in_array( self::country(), array( '', 'TR' ), true ) && ! self::is_allowed_ip();
	}

	/**
	 * Whether an address matches one of the given addresses or CIDR ranges.
	 *
	 * @param string   $ip   Address.
	 * @param string[] $list Addresses and ranges.
	 * @return bool
	 */
	public static function in_list( $ip, $list ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$ip = inet_pton( $ip );
		foreach ( $list as $range ) {
			$parsed = self::parse_range( $range );
			if ( ! $parsed || strlen( $parsed[0] ) !== strlen( $ip ) ) {
				continue;
			}
			list( $net, $bits ) = $parsed;
			$bytes              = intdiv( $bits, 8 );
			$rest               = $bits % 8;
			if ( substr( $ip, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest || ( ord( $ip[ $bytes ] ) >> ( 8 - $rest ) ) === ( ord( $net[ $bytes ] ) >> ( 8 - $rest ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Split "address" or "address/bits".
	 *
	 * @param string $range Text.
	 * @return array{0: string, 1: int}|null Packed address and prefix length, null when invalid.
	 */
	public static function parse_range( $range ) {
		$parts = explode( '/', trim( $range ) );
		if ( count( $parts ) > 2 || ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return null;
		}
		$net  = inet_pton( $parts[0] );
		$max  = strlen( $net ) * 8;
		$bits = $parts[1] ?? (string) $max;
		// A prefix of 0 would switch the rules off for everybody.
		if ( ! ctype_digit( $bits ) || (int) $bits < 1 || (int) $bits > $max ) {
			return null;
		}
		return array( $net, (int) $bits );
	}
}
