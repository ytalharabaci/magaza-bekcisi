<?php
/**
 * Critical files: server rules that keep them off the web (optional) and a scan that finds exposed ones.
 *
 * The web server hands out static files without starting PHP, so only a server rule can protect them.
 * Every request made here goes to the site itself, never to another service.
 *
 * @package Kepenkale
 */

defined( 'ABSPATH' ) || exit;

class Kepenkale_Files {

	const BEGIN  = '# BEGIN Kepenkale';
	const END    = '# END Kepenkale';
	const STATUS = 'kepenkale_files';
	const SCAN   = 'kepenkale_scan';

	/**
	 * Option: names of the security headers the server already sends.
	 */
	const HEADERS = 'kepenkale_headers';

	/**
	 * Option: plugin version that last looked at the rules.
	 */
	const VERSION = 'kepenkale_version';

	/**
	 * File names nobody should be able to download. Valid in PHP, Apache and nginx.
	 */
	const PRIVATE_NAMES = '\.ht[^/]*|\.env[^/]*|\.user\.ini|wp-config[^/]*|php\.ini|error_log|[^/]*\.(sql|sql\.gz|sql\.zip|bak|old|orig|save|swp|log|pem|key)';

	/**
	 * Part of every WordPress, so the check does not report them, but no visitor needs them.
	 */
	const NEEDLESS_NAMES = 'readme\.html|license\.txt|install\.php';

	/**
	 * PHP files, and everything else a server may run, among the uploads.
	 */
	const PHP_NAMES    = '[^/]*\.(php[3-8]?|phtml|phar)';
	const SCRIPT_NAMES = '[^/]*\.(php[3-8]?|phtml|phar|pl|py|cgi|sh|asp|jsp)';
	const HTML_NAMES   = '[^/]*\.s?html?';

	/**
	 * Archives, which may hold a backup. Reported by the check, never closed: a store may offer downloads.
	 */
	const ARCHIVE_NAMES = '[^/]*\.(zip|tar|tar\.gz|tgz|rar|7z)';

	/**
	 * Register hooks.
	 */
	public static function init() {
		self::answer_check();
		add_action( 'add_option_' . Kepenkale_Settings::OPTION, array( __CLASS__, 'on_add' ), 10, 2 );
		add_action( 'update_option_' . Kepenkale_Settings::OPTION, array( __CLASS__, 'on_update' ), 10, 2 );
		add_action( 'activated_plugin', array( __CLASS__, 'on_activated' ) );
		add_action( 'admin_init', array( __CLASS__, 'renew' ) );
		add_action( 'admin_post_kepenkale_scan', array( __CLASS__, 'handle_scan' ) );
		register_deactivation_hook( KEPENKALE_FILE, array( __CLASS__, 'remove' ) );
	}

	/**
	 * Settings saved for the first time.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  New settings.
	 */
	public static function on_add( $option, $value ) {
		self::on_update( array(), $value );
	}

	/**
	 * Write or remove the rules when the setting changes.
	 *
	 * @param mixed $old   Old settings.
	 * @param mixed $value New settings.
	 */
	public static function on_update( $old, $value ) {
		$was = is_array( $old ) && ! empty( $old['protect_files'] );
		$is  = is_array( $value ) && ! empty( $value['protect_files'] );
		$changed = ( empty( $old['close_xmlrpc'] ) ? 0 : 1 ) !== ( empty( $value['close_xmlrpc'] ) ? 0 : 1 );
		if ( ! empty( $value['security_headers'] ) && empty( $old['security_headers'] ) ) {
			update_option( self::HEADERS, self::server_headers() );
		}
		if ( $is && ( ! $was || $changed ) ) {
			self::apply();
		} elseif ( $was && ! $is ) {
			self::remove();
		}
	}

	/**
	 * Bring the rules back. Runs after the plugin is marked active, so the site can answer the check.
	 *
	 * @param string $plugin Plugin file.
	 */
	public static function on_activated( $plugin ) {
		if ( plugin_basename( KEPENKALE_FILE ) === $plugin && Kepenkale_Settings::get( 'protect_files' ) ) {
			self::apply();
		}
	}

	/**
	 * Write the rules of a new version after an update. When that fails the old rules stay, and the next
	 * try is a day later.
	 */
	public static function renew() {
		if ( KEPENKALE_VERSION === get_option( self::VERSION ) || wp_doing_ajax() || ! current_user_can( 'manage_options' ) || get_transient( 'kepenkale_renew' ) ) {
			return;
		}
		if ( Kepenkale_Settings::get( 'protect_files' ) && ! self::rules_are_current() ) {
			if ( '' !== self::write_checked() ) {
				set_transient( 'kepenkale_renew', 1, DAY_IN_SECONDS );
				return;
			}
			delete_transient( self::SCAN );
		}
		update_option( self::VERSION, KEPENKALE_VERSION );
	}

	/**
	 * Whether the files hold the rules of this version, in one of the forms write_checked() may choose.
	 *
	 * @return bool
	 */
	private static function rules_are_current() {
		foreach ( array( array( true, true ), array( true, false ), array( false, true ), array( false, false ) ) as $form ) {
			$same = true;
			foreach ( self::rule_files( ...$form ) as $file => $rules ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
				$content = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
				$same    = $same && false !== strpos( $content, self::BEGIN . "\n" . $rules . self::END );
			}
			if ( $same ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Write the rules, and take them back if the site stops working.
	 */
	private static function apply() {
		// The last check describes the files before this change.
		delete_transient( self::SCAN );
		$error = self::write_checked();
		if ( '' === $error ) {
			return;
		}
		Kepenkale_Settings::add_error( 'files', $error );
		update_option( Kepenkale_Settings::OPTION, array_merge( Kepenkale_Settings::all(), array( 'protect_files' => 0 ) ) );
	}

	/**
	 * Write both files and test the result.
	 *
	 * @return string Reason when nothing was written, '' on success.
	 */
	private static function write_checked() {
		global $is_nginx;
		$by_hand = ' ' . __( 'Kuralları bu ekranın altındaki “Kuralları elle ekleme” bölümünden alabilirsiniz.', 'kepenkale-store-guard' );
		if ( $is_nginx || is_multisite() ) {
			return __( 'Dosya koruması açılmadı: bu sunucuda kuralları eklenti yazamaz.', 'kepenkale-store-guard' ) . $by_hand;
		}
		$fs    = self::filesystem();
		$files = self::rule_files();
		if ( ! $fs || ! $files ) {
			return __( 'Dosya koruması açılmadı: .htaccess dosyasına yazma izni yok.', 'kepenkale-store-guard' ) . $by_hand;
		}

		$before = array();
		foreach ( $files as $file => $rules ) {
			$before[ $file ] = $fs->exists( $file ) ? $fs->get_contents( $file ) : null;
			if ( false === $before[ $file ] || ! $fs->is_writable( null === $before[ $file ] ? dirname( $file ) : $file ) ) {
				return __( 'Dosya koruması açılmadı: .htaccess dosyasına yazma izni yok.', 'kepenkale-store-guard' ) . $by_hand;
			}
		}
		if ( ! self::site_answers() ) {
			return __( 'Dosya koruması açılmadı: siteniz kendine bağlanamadığı için kuralların siteyi bozup bozmadığı denetlenemedi.', 'kepenkale-store-guard' ) . $by_hand;
		}

		$with_html = ! self::has_html_uploads();

		// Some hosts forbid "Options" in .htaccess and answer every page with an error, so try again without it.
		foreach ( array( true, false ) as $with_options ) {
			$written = true;
			foreach ( self::rule_files( $with_options, $with_html ) as $file => $rules ) {
				// Always on top. Which rule wins next to the owner's own rules depends on the directives.
				$block   = self::BEGIN . "\n" . $rules . self::END . "\n";
				$written = $written && self::put( $fs, $file, $block . self::without_block( (string) $before[ $file ] ) );
			}
			if ( $written && self::site_answers() ) {
				update_option( self::STATUS, self::rules_work( $fs ) ? 'ok' : 'ineffective', false );
				return '';
			}
			foreach ( $before as $file => $content ) {
				if ( null === $content ) {
					$fs->delete( $file );
				} else {
					self::put( $fs, $file, $content );
				}
			}
		}
		return __( 'Dosya koruması açılmadı: sunucunuz kuralları kabul etmedi, dosyalar eski haline getirildi.', 'kepenkale-store-guard' ) . $by_hand;
	}

	/**
	 * Remove our rules and leave everything else in the files as it was.
	 */
	public static function remove() {
		delete_transient( self::SCAN );
		delete_option( self::STATUS );
		$fs = self::filesystem();
		if ( ! $fs || is_multisite() ) {
			return;
		}
		foreach ( array_keys( self::rule_files() ) as $file ) {
			$content = $fs->exists( $file ) ? (string) $fs->get_contents( $file ) : '';
			$clean   = self::without_block( $content );
			if ( $clean === $content ) {
				continue;
			}
			if ( '' === $clean ) {
				$fs->delete( $file );
			} elseif ( ! self::put( $fs, $file, $clean ) ) {
				Kepenkale_Settings::add_error( 'files', __( 'Dosya koruması kuralları .htaccess dosyasından silinemedi. “Kepenkale” bölümünü elle silin.', 'kepenkale-store-guard' ) );
			}
		}
	}

	/**
	 * WordPress file access, only when it needs no FTP password.
	 *
	 * @return WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		return 'direct' === get_filesystem_method() && WP_Filesystem() ? $wp_filesystem : null;
	}

	/**
	 * Write a file and keep its permissions.
	 *
	 * @param WP_Filesystem_Base $fs      File access.
	 * @param string             $file    Path.
	 * @param string             $content Content.
	 * @return bool
	 */
	private static function put( $fs, $file, $content ) {
		$mode = $fs->exists( $file ) ? fileperms( $file ) & 0777 : false;
		return $fs->put_contents( $file, $content, $mode );
	}

	/**
	 * @param string $content Content of an .htaccess file.
	 * @return string The same without our block.
	 */
	private static function without_block( $content ) {
		$from = strpos( $content, self::BEGIN );
		$to   = false === $from ? false : strpos( $content, self::END, $from );
		if ( false === $to ) {
			return $content;
		}
		$rest = substr( $content, $to + strlen( self::END ) );
		return substr( $content, 0, $from ) . preg_replace( '/^\r?\n/', '', $rest );
	}

	/**
	 * The two .htaccess files and our rules for each.
	 *
	 * @param bool $with_options Whether to switch directory listings off.
	 * @param bool $with_html    Whether to close HTML files among the uploads.
	 * @return array<string, string> Rules by path.
	 */
	public static function rule_files( $with_options = true, $with_html = true ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$deny    = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n</FilesMatch>\n";
		$files   = array(
			get_home_path() . '.htaccess' => ( $with_options ? "Options -Indexes\n" : '' )
				. '<FilesMatch "(?i)^(' . self::PRIVATE_NAMES . '|' . self::NEEDLESS_NAMES . ( Kepenkale_Settings::get( 'close_xmlrpc' ) ? '|xmlrpc\.php' : '' ) . ")$\">\n" . $deny
				. "<IfModule mod_alias.c>\nRedirectMatch 404 \"/\\.(git|svn)(/|$)\"\n</IfModule>\n",
		);
		$uploads = wp_upload_dir( null, false );
		if ( is_dir( $uploads['basedir'] ) ) {
			$files[ trailingslashit( $uploads['basedir'] ) . '.htaccess' ] = '<FilesMatch "(?i)^(' . self::SCRIPT_NAMES . ( $with_html ? '|' . self::HTML_NAMES : '' ) . ")$\">\n" . $deny;
		}
		return $files;
	}

	/**
	 * The same rules for nginx, which has no .htaccess.
	 *
	 * @return string
	 */
	public static function nginx_rules() {
		$uploads = trailingslashit( (string) wp_parse_url( wp_upload_dir( null, false )['baseurl'], PHP_URL_PATH ) );
		return 'location ~* "/(' . self::PRIVATE_NAMES . '|' . self::NEEDLESS_NAMES . ( Kepenkale_Settings::get( 'close_xmlrpc' ) ? '|xmlrpc\.php' : '' ) . ")$\" { deny all; }\n"
			. "location ~* \"/\\.(git|svn)(/|$)\" { deny all; }\n"
			. 'location ~* "^' . preg_quote( $uploads, null ) . '(.*/)?(' . self::SCRIPT_NAMES . '|' . self::HTML_NAMES . ")$\" { deny all; }\n";
	}

	/**
	 * Ask this site for one of its own addresses.
	 *
	 * @param string $url    Address.
	 * @param string $method GET or HEAD.
	 * @return array{0: int, 1: string, 2: string[]} Status, 0 when there was no answer, body and header names in lower case.
	 */
	private static function ask( $url, $method = 'GET' ) {
		$response = wp_remote_request(
			$url,
			array(
				'method'      => $method,
				'timeout'     => 'HEAD' === $method ? 3 : 10,
				'redirection' => 0,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false, $url ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress hook.
			)
		);
		if ( is_wp_error( $response ) ) {
			return array( 0, '', array() );
		}
		$headers = wp_remote_retrieve_headers( $response );
		return array(
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_body( $response ),
			array_map( 'strtolower', array_keys( is_object( $headers ) ? $headers->getAll() : (array) $headers ) ),
		);
	}

	/**
	 * Whether WordPress itself still answers. A status code is not enough: a proxy in front may answer instead.
	 *
	 * @return string[]|null Names of the headers the server adds by itself, null when WordPress did not answer.
	 */
	private static function site_headers() {
		$token = wp_generate_password( 32, false );
		set_transient( 'kepenkale_check', $token, MINUTE_IN_SECONDS );
		list( $code, $body, $headers ) = self::ask( add_query_arg( 'kepenkale_check', $token, home_url( '/' ) ) );
		delete_transient( 'kepenkale_check' );
		return 200 === $code && trim( $body ) === $token ? $headers : null;
	}

	/**
	 * @return bool
	 */
	private static function site_answers() {
		return null !== self::site_headers();
	}

	/**
	 * Security headers that .htaccess, the server or a proxy already sends. Sending one twice with two
	 * different values makes browsers ignore it.
	 *
	 * @return string[] Lower case names.
	 */
	private static function server_headers() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = get_home_path() . '.htaccess';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$rules = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
		$sent  = (array) self::site_headers();
		$found = array();
		foreach ( array_keys( Kepenkale_Hardening::HEADERS ) as $name ) {
			if ( in_array( strtolower( $name ), $sent, true ) || preg_match( '/^\s*Header\s.*\b' . preg_quote( $name, '/' ) . '\b/mi', $rules ) ) {
				$found[] = strtolower( $name );
			}
		}
		return $found;
	}

	/**
	 * The other end of site_headers().
	 */
	private static function answer_check() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A one-time token is compared.
		$asked = isset( $_GET['kepenkale_check'] ) && is_string( $_GET['kepenkale_check'] ) ? preg_replace( '/[^a-zA-Z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['kepenkale_check'] ) ) ) : '';
		if ( '' === $asked ) {
			return;
		}
		$token = get_transient( 'kepenkale_check' );
		if ( is_string( $token ) && hash_equals( $token, $asked ) ) {
			nocache_headers();
			header( 'Content-Type: text/plain' );
			echo esc_html( $token );
			exit;
		}
	}

	/**
	 * Put a harmless file next to the uploads and see whether the server refuses it.
	 *
	 * @param WP_Filesystem_Base $fs File access.
	 * @return bool
	 */
	private static function rules_work( $fs ) {
		$uploads = wp_upload_dir( null, false );
		$name    = 'kepenkale-' . strtolower( wp_generate_password( 20, false ) ) . '.sql';
		$file    = trailingslashit( $uploads['basedir'] ) . $name;
		if ( ! $fs->put_contents( $file, 'test' ) ) {
			return false;
		}
		list( $code ) = self::ask( trailingslashit( $uploads['baseurl'] ) . $name );
		$fs->delete( $file );
		return in_array( $code, array( 401, 403, 404 ), true );
	}

	/**
	 * "Check files" button.
	 */
	public static function handle_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'kepenkale-store-guard' ), 403 );
		}
		check_admin_referer( 'kepenkale_scan' );
		set_transient( self::SCAN, self::scan(), 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( Kepenkale_Settings::url() . '#kepenkale-files' );
		exit;
	}

	/**
	 * Look for critical files. Nothing is changed and no PHP file is ever requested, that would run it.
	 *
	 * @return array{found: array<int, array{0: string, 1: string, 2?: int}>, complete: bool} Path and state: open, closed, unknown or php. A third value counts similar files in the same folder.
	 */
	public static function scan() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$folders = array();
		foreach ( array(
			get_home_path() => home_url( '/' ),
			ABSPATH         => site_url( '/' ),
			WP_CONTENT_DIR  => content_url( '/' ),
		) as $folder => $url ) {
			$real = realpath( $folder );
			if ( $real && ! isset( $folders[ $real ] ) ) {
				$folders[ $real ] = $url;
			}
		}

		$found  = array();
		$asked  = 0;
		$normal = array( '.htaccess', '.user.ini', 'php.ini' ); // Expected to exist, only a problem when they can be downloaded.
		foreach ( $folders as $folder => $url ) {
			foreach ( (array) @scandir( $folder ) as $name ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An unreadable folder is skipped.
				$path = $folder . DIRECTORY_SEPARATOR . $name;
				if ( is_dir( $path ) ) {
					if ( ! in_array( $name, array( '.git', '.svn' ), true ) ) {
						continue;
					}
					$target = '.git' === $name ? '.git/HEAD' : '.svn/wc.db';
				} elseif ( in_array( $name, array( 'wp-config.php', 'wp-config-sample.php' ), true ) || ! preg_match( '#^(' . self::PRIVATE_NAMES . '|' . self::ARCHIVE_NAMES . ')$#i', $name ) ) {
					continue;
				} else {
					$target = rawurlencode( $name );
				}

				if ( preg_match( '#^' . self::PHP_NAMES . '$#i', $name ) ) {
					$state = 'php';
				} else {
					$state = ++$asked > 20 ? 'unknown' : self::state( $url . $target );
				}
				if ( 'open' === $state || ! in_array( $name, $normal, true ) ) {
					$found[] = array( $path, $state );
				}
			}
		}

		list( $scripts, $complete ) = self::find_in_uploads(
			self::PHP_NAMES,
			static function ( $file ) {
				return ! self::is_empty_script( $file );
			},
			100
		);
		foreach ( $scripts as $path ) {
			$found[] = array( $path, 'php' );
		}

		// Refused files are not listed here: shops keep logs and digital products in closed folders.
		foreach ( self::backup_folders() as $folder => $url ) {
			list( $groups, $all ) = self::find_backups( $folder );
			$complete             = $complete && $all;
			foreach ( $groups as list( $path, $more ) ) {
				$parts = array_map( 'rawurlencode', explode( '/', ltrim( str_replace( '\\', '/', substr( $path, strlen( $folder ) ) ), '/' ) ) );
				$state = ++$asked > 20 ? 'unknown' : self::state( trailingslashit( $url ) . implode( '/', $parts ) );
				if ( 'closed' !== $state ) {
					$found[] = array( $path, $state, $more );
				}
			}
		}
		return array(
			'found'    => $found,
			'complete' => $complete && $asked <= 20,
		);
	}

	/**
	 * Folders where backups end up: the uploads and the folders of backup plugins.
	 *
	 * @return array<string, string> Address by path.
	 */
	private static function backup_folders() {
		$uploads = wp_upload_dir( null, false );
		$folders = array( $uploads['basedir'] => $uploads['baseurl'] );
		foreach ( (array) glob( WP_CONTENT_DIR . '/*', GLOB_ONLYDIR ) as $folder ) {
			if ( preg_match( '/backup|updraft|yedek/i', basename( $folder ) ) ) {
				$folders[ $folder ] = content_url( rawurlencode( basename( $folder ) ) );
			}
		}
		return $folders;
	}

	/**
	 * Backups, logs and archives. A server rule closes a folder or an ending, so one file of each kind in a
	 * folder is enough to ask about.
	 *
	 * @param string $base Folder.
	 * @return array{0: array<int, array{0: string, 1: int}>, 1: bool} First path and number of others, and whether everything was looked at.
	 */
	private static function find_backups( $base ) {
		$groups   = array();
		$complete = self::find_in_uploads(
			'(' . self::PRIVATE_NAMES . '|' . self::ARCHIVE_NAMES . ')',
			static function ( $file ) use ( &$groups ) {
				$name = $file->getFilename();
				// PHP files have their own list, .htaccess files belong here.
				if ( ! preg_match( '#^(\.ht.*|' . self::PHP_NAMES . ')$#i', $name ) ) {
					$key = $file->getPath() . '|' . strtolower( $file->getExtension() );
					if ( isset( $groups[ $key ] ) ) {
						++$groups[ $key ][1];
					} else {
						$groups[ $key ] = array( $file->getPathname(), 0 );
					}
				}
				return false;
			},
			1,
			$base
		)[1];
		return array( array_values( $groups ), $complete );
	}

	/**
	 * @param string $url Address of a static file.
	 * @return string open, closed or unknown.
	 */
	private static function state( $url ) {
		list( $code ) = self::ask( $url, 'HEAD' );
		if ( 200 === $code ) {
			return 'open';
		}
		return in_array( $code, array( 401, 403, 404, 410 ), true ) ? 'closed' : 'unknown';
	}

	/**
	 * Whether the store shows HTML files from its uploads, such as product tours. Closing those would break pages.
	 *
	 * @return bool True also when the folder is too big to know.
	 */
	private static function has_html_uploads() {
		list( $found, $complete ) = self::find_in_uploads(
			self::HTML_NAMES,
			static function ( $file ) {
				// Plugins put a nearly empty index.html into folders to hide the listing.
				return $file->getSize() > 200 || ! preg_match( '/^index\./i', $file->getFilename() );
			},
			1
		);
		return $found || ! $complete;
	}

	/**
	 * Files among the uploads or in another folder. Stops after 5 seconds.
	 *
	 * @param string   $names  Pattern for the name.
	 * @param callable $wanted Second test, gets the file.
	 * @param int      $limit  Stop after this many.
	 * @param string   $base   Folder, the uploads when empty.
	 *
	 * @return array{0: string[], 1: bool} Paths and whether everything was looked at.
	 */
	private static function find_in_uploads( $names, $wanted, $limit, $base = '' ) {
		$base  = '' !== $base ? $base : wp_upload_dir( null, false )['basedir'];
		$paths = array();
		$end   = microtime( true ) + 5;
		if ( ! is_dir( $base ) || ! is_readable( $base ) ) {
			return array( $paths, ! is_dir( $base ) );
		}
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
		foreach ( $files as $file ) {
			if ( microtime( true ) > $end || count( $paths ) >= $limit ) {
				return array( $paths, false );
			}
			if ( preg_match( '#^' . $names . '$#i', $file->getFilename() ) && $wanted( $file ) ) {
				$paths[] = $file->getPathname();
			}
		}
		return array( $paths, true );
	}

	/**
	 * "Silence is golden" files hold nothing but a comment. The size alone proves nothing, a back door fits in 30 bytes.
	 *
	 * @param SplFileInfo $file File.
	 * @return bool
	 */
	private static function is_empty_script( $file ) {
		if ( $file->getSize() > 200 || ! $file->isReadable() ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		return 1 === preg_match( '#^\s*(<\?php(\s+|//[^\r\n?]*|/\*[^*?]*\*/)*)?$#', (string) file_get_contents( $file->getPathname() ) );
	}

	/**
	 * Print the scan button, its result and the rules to copy.
	 */
	public static function render() {
		$states = array(
			'open'    => __( 'İnternetten açılıyor', 'kepenkale-store-guard' ),
			'closed'  => __( 'Kapalı', 'kepenkale-store-guard' ),
			'unknown' => __( 'Denetlenemedi', 'kepenkale-store-guard' ),
			'php'     => __( 'PHP dosyası, inceleyin', 'kepenkale-store-guard' ),
		);
		$scan   = get_transient( self::SCAN );
		?>
		<h2 id="kepenkale-files"><?php esc_html_e( 'Dosya denetimi', 'kepenkale-store-guard' ); ?></h2>
		<?php if ( Kepenkale_Settings::get( 'protect_files' ) && 'ineffective' === get_option( self::STATUS ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Kurallar yazıldı, ama sunucunuz onları uygulamıyor gibi görünüyor. Aşağıdaki kuralları barındırma firmanıza iletin.', 'kepenkale-store-guard' ); ?></p></div>
		<?php endif; ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="kepenkale_scan">
			<?php wp_nonce_field( 'kepenkale_scan' ); ?>
			<p>
				<button type="submit" class="button"><?php esc_html_e( 'Dosyaları denetle', 'kepenkale-store-guard' ); ?></button>
				<span class="description"><?php esc_html_e( 'Açıkta kalan yedekleri, ayar dosyalarını ve yüklemeler klasöründeki PHP dosyalarını arar. Hiçbir dosyayı değiştirmez.', 'kepenkale-store-guard' ); ?></span>
			</p>
		</form>
		<?php if ( is_array( $scan ) ) : ?>
			<?php if ( $scan['found'] ) : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Dosya', 'kepenkale-store-guard' ); ?></th><th><?php esc_html_e( 'Durum', 'kepenkale-store-guard' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $scan['found'] as $row ) : ?>
							<tr><td><code><?php echo esc_html( $row[0] ); ?></code>
								<?php
								if ( ! empty( $row[2] ) ) {
									/* translators: %d: number of files. */
									echo ' ' . esc_html( sprintf( __( 've aynı klasörde %d benzer dosya', 'kepenkale-store-guard' ), (int) $row[2] ) );
								}
								?>
							</td><td><?php echo 'open' === $row[1] ? '<strong>' . esc_html( $states[ $row[1] ] ) . '</strong>' : esc_html( $states[ $row[1] ] ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p><?php esc_html_e( 'İhtiyacınız olmayan yedekleri sunucudan silin. İnternetten açılan bir dosyada şifre varsa o şifreyi değiştirin.', 'kepenkale-store-guard' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Riskli dosya bulunamadı.', 'kepenkale-store-guard' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $scan['complete'] ) : ?>
				<p><strong><?php esc_html_e( 'Denetim tamamlanmadı: çok fazla dosya var ya da bazı klasörler okunamadı.', 'kepenkale-store-guard' ); ?></strong></p>
			<?php endif; ?>
		<?php endif; ?>
		<details>
			<summary><?php esc_html_e( 'Kuralları elle ekleme', 'kepenkale-store-guard' ); ?></summary>
			<?php foreach ( self::rule_files() as $file => $rules ) : ?>
				<p><?php echo esc_html( sprintf( /* translators: %s: path. */ __( 'Apache ve LiteSpeed, %s dosyasının en üstüne:', 'kepenkale-store-guard' ), $file ) ); ?></p>
				<pre><?php echo esc_html( $rules ); ?></pre>
			<?php endforeach; ?>
			<p><?php esc_html_e( 'nginx, server bölümünde diğer location ~ satırlarından önce:', 'kepenkale-store-guard' ); ?></p>
			<pre><?php echo esc_html( self::nginx_rules() ); ?></pre>
		</details>
		<?php
	}
}
