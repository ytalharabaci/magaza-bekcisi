<?php
/**
 * E-mails the store owner about manager sign-ins from a new network, new managers, new plugins and changed
 * payment or protection settings.
 *
 * @package Kepenkale
 */

defined( 'ABSPATH' ) || exit;

class Kepenkale_Alerts {

	const NETWORKS_KEY = '_kepenkale_networks';

	/**
	 * Address in use when the request started: whoever changes the address cannot redirect the alert about it.
	 *
	 * @var string
	 */
	private static $to = '';

	/**
	 * Lines for the e-mail about changed settings.
	 *
	 * @var string[]
	 */
	private static $changes = array();

	/**
	 * Changed field names by option, for options that may belong to a payment method.
	 *
	 * @var array<string, string[]>
	 */
	private static $fields = array();

	/**
	 * Our own settings when the request started.
	 *
	 * @var array
	 */
	private static $rules = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		$to       = Kepenkale_Settings::get( 'alert_email' );
		self::$to = (string) ( $to ? $to : get_option( 'admin_email' ) );
		add_action( 'admin_post_kepenkale_test_mail', array( __CLASS__, 'handle_test' ) );
		if ( ! Kepenkale_Settings::get( 'alerts' ) ) {
			return;
		}
		self::$rules = Kepenkale_Settings::all();
		add_action( 'updated_option', array( __CLASS__, 'on_option' ), 10, 3 );
		add_action( 'added_option', array( __CLASS__, 'on_new_option' ), 10, 2 );
		add_action( 'shutdown', array( __CLASS__, 'send_changes' ), 5 );
		add_action( 'wp_login', array( __CLASS__, 'on_login' ), 20, 2 );
		add_action( 'add_user_role', array( __CLASS__, 'on_role' ), 10, 2 );
		add_action( 'set_user_role', array( __CLASS__, 'on_role' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_install' ), 10, 2 );
		register_deactivation_hook( KEPENKALE_FILE, array( __CLASS__, 'on_deactivation' ) );
	}

	/**
	 * A manager signed in. Only a hash of the first part of the address is kept, so a home
	 * connection whose address changes daily does not send a message every morning.
	 *
	 * @param string  $login Login name.
	 * @param WP_User $user  User.
	 */
	public static function on_login( $login, $user ) {
		$ip = Kepenkale_Visitor::ip();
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
			__( 'Yönetim paneline yeni bir ağdan giriş yapıldı', 'kepenkale-store-guard' ),
			sprintf(
				/* translators: 1: user name, 2: IP address, 3: date. */
				__( "Kullanıcı: %1\$s\nIP: %2\$s\nTarih: %3\$s\n\nBu siz değilseniz şifrenizi hemen değiştirin ve profil sayfanızdan diğer oturumları kapatın.", 'kepenkale-store-guard' ),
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
			__( 'Bir kullanıcıya yönetici yetkisi verildi', 'kepenkale-store-guard' ),
			sprintf(
				/* translators: 1: user name, 2: role, 3: date. */
				__( "Kullanıcı: %1\$s\nYetki: %2\$s\nTarih: %3\$s\n\nBunu siz yapmadıysanız hesabı silin ve tüm şifreleri değiştirin.", 'kepenkale-store-guard' ),
				$user ? $user->user_login : $user_id,
				$role,
				wp_date( 'd.m.Y H:i' )
			)
		);
	}

	/**
	 * A plugin or theme was installed. Its files can run even when nobody activates it. Updates are not reported.
	 *
	 * @param WP_Upgrader $upgrader Installer.
	 * @param array       $extra    What was done.
	 */
	public static function on_install( $upgrader, $extra ) {
		if ( 'install' !== ( $extra['action'] ?? '' ) ) {
			return;
		}
		if ( 'plugin' === ( $extra['type'] ?? '' ) ) {
			/* translators: %s: plugin name. */
			self::$changes[] = sprintf( __( 'Yeni eklenti kuruldu: %s', 'kepenkale-store-guard' ), wp_strip_all_tags( $upgrader->new_plugin_data['Name'] ?? '?' ) );
		} elseif ( 'theme' === ( $extra['type'] ?? '' ) ) {
			/* translators: %s: theme name. */
			self::$changes[] = sprintf( __( 'Yeni tema kuruldu: %s', 'kepenkale-store-guard' ), wp_strip_all_tags( $upgrader->new_theme_data['Name'] ?? '?' ) );
		}
	}

	/**
	 * Somebody switched this plugin off. Updates do not come here.
	 */
	public static function on_deactivation() {
		self::$changes[] = __( 'Kepenkale eklentisi kapatıldı', 'kepenkale-store-guard' );
	}

	/**
	 * Note our own rules that were switched off or got new exceptions. Only the end result counts: file
	 * protection switches itself off again when the server refuses it.
	 */
	private static function compare_rules() {
		$new = Kepenkale_Settings::all();
		if ( $new === self::$rules ) {
			return;
		}
		foreach ( Kepenkale_Settings::fields() as $section ) {
			foreach ( $section['fields'] as $key => $field ) {
				if ( in_array( $key, array( 'allowed_ips', 'exempt_paths' ), true ) ) {
					if ( array_diff( explode( "\n", $new[ $key ] ), explode( "\n", self::$rules[ $key ] ) ) ) {
						/* translators: %s: setting. */
						self::$changes[] = sprintf( __( 'Yeni istisna eklendi: %s', 'kepenkale-store-guard' ), $field['label'] );
					}
				} elseif ( 'alerts' !== $key && in_array( $field['type'], array( 'checkbox', 'number' ), true ) && self::$rules[ $key ] && ! $new[ $key ] ) {
					/* translators: %s: setting. */
					self::$changes[] = sprintf( __( 'Koruma kapatıldı: %s', 'kepenkale-store-guard' ), $field['text'] ?? $field['label'] );
				}
			}
		}
		self::$rules = $new;
	}

	/**
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 */
	public static function on_new_option( $option, $value ) {
		self::on_option( $option, '', $value );
	}

	/**
	 * Note a change that decides where money or control goes. Setting values may be secret keys, so only
	 * harmless ones are written out.
	 *
	 * @param string $option Option name.
	 * @param mixed  $old    Old value.
	 * @param mixed  $value  New value.
	 */
	public static function on_option( $option, $old, $value ) {
		if ( 'woocommerce_bacs_accounts' === $option ) {
			$from = self::accounts( $old );
			$to   = self::accounts( $value );
			if ( array_keys( $from ) !== array_keys( $to ) ) {
				/* translators: 1: old accounts, 2: new accounts. */
				self::$changes[] = sprintf( __( 'Havale hesapları (IBAN): %1$s → %2$s', 'kepenkale-store-guard' ), $from ? implode( ', ', $from ) : '-', $to ? implode( ', ', $to ) : '-' );
			}
			return;
		}

		if ( Kepenkale_Settings::OPTION === $option ) {
			$old   = array_merge( Kepenkale_Settings::DEFAULTS, (array) $old );
			$value = array_merge( Kepenkale_Settings::DEFAULTS, (array) $value );
			if ( $old['alerts'] && ! $value['alerts'] ) {
				self::$changes[] = __( 'Kepenkale uyarıları kapatıldı', 'kepenkale-store-guard' );
			}
			if ( $old['alert_email'] !== $value['alert_email'] ) {
				/* translators: %s: e-mail address. */
				self::$changes[] = sprintf( __( 'Uyarıların gönderileceği adres: %s', 'kepenkale-store-guard' ), $value['alert_email'] ? $value['alert_email'] : get_option( 'admin_email' ) );
			}
			return;
		}

		if ( in_array( $option, array( 'admin_email', 'users_can_register', 'default_role', 'siteurl', 'home' ), true ) ) {
			if ( is_scalar( $old ) && is_scalar( $value ) ) {
				self::$changes[] = self::label( $option ) . ': ' . ( '' === (string) $old ? '-' : $old ) . ' → ' . ( '' === (string) $value ? '-' : $value );
			}
			return;
		}

		/**
		 * Filters other options to watch, for payment plugins that store settings under their own name.
		 *
		 * @param array<string, string> $options Label by option name.
		 */
		$more = (array) apply_filters( 'kepenkale_watched_options', array() );
		if ( isset( $more[ $option ] ) ) {
			self::$changes[] = (string) $more[ $option ];
		} elseif ( preg_match( '/^woocommerce_.+_settings$/', $option ) && ! wp_doing_cron() ) {
			$old   = (array) $old;
			$value = (array) $value;
			foreach ( array_keys( $old + $value ) as $field ) {
				if ( ( $old[ $field ] ?? '' ) !== ( $value[ $field ] ?? '' ) ) {
					self::$fields[ $option ][] = (string) $field;
				}
			}
		}
	}

	/**
	 * Name of a site setting. Asked for only when one changes: this runs on every option update, also
	 * before WordPress is ready to load texts.
	 *
	 * @param string $option Option name.
	 * @return string
	 */
	private static function label( $option ) {
		$labels = array(
			'admin_email'        => __( 'Site yöneticisinin e-posta adresi', 'kepenkale-store-guard' ),
			'users_can_register' => __( 'Herkes üye olabilir', 'kepenkale-store-guard' ),
			'default_role'       => __( 'Yeni üyelerin yetkisi', 'kepenkale-store-guard' ),
			'siteurl'            => __( 'WordPress adresi', 'kepenkale-store-guard' ),
			'home'               => __( 'Site adresi', 'kepenkale-store-guard' ),
		);
		return $labels[ $option ];
	}

	/**
	 * Bank accounts in a comparable form.
	 *
	 * @param mixed $accounts Value of woocommerce_bacs_accounts.
	 * @return array<string, string> Last four digits by full details, sorted.
	 */
	private static function accounts( $accounts ) {
		$list = array();
		foreach ( is_array( $accounts ) ? $accounts : array() as $account ) {
			$account = (array) $account;
			$number  = strtoupper( preg_replace( '/\s+/', '', (string) ( ! empty( $account['iban'] ) ? $account['iban'] : ( $account['account_number'] ?? '' ) ) ) );
			$list[ trim( (string) ( $account['account_name'] ?? '' ) ) . '|' . $number ] = '…' . substr( $number, -4 );
		}
		ksort( $list );
		return $list;
	}

	/**
	 * One e-mail for everything that changed in this request.
	 */
	public static function send_changes() {
		// Shipping methods and e-mails share the option name pattern, so ask WooCommerce which are payment methods.
		if ( self::$fields && function_exists( 'WC' ) && did_action( 'woocommerce_init' ) ) {
			$fields = self::$fields;
			foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
				$option = $gateway->get_option_key();
				if ( ! isset( $fields[ $option ] ) ) {
					continue;
				}
				// A plugin renewing its own token on visitor requests must not send a message every hour.
				$key = 'kepenkale_pay_' . md5( $option . implode( ',', $fields[ $option ] ) );
				if ( ! is_user_logged_in() ) {
					if ( get_transient( $key ) ) {
						continue;
					}
					set_transient( $key, 1, DAY_IN_SECONDS );
				}
				$names = array();
				foreach ( $fields[ $option ] as $field ) {
					$title   = wp_strip_all_tags( (string) ( $gateway->form_fields[ $field ]['title'] ?? '' ) );
					$names[] = '' !== $title ? $title : $field;
				}
				/* translators: 1: payment method, 2: changed fields. */
				self::$changes[] = sprintf( __( 'Ödeme yöntemi “%1$s”: %2$s', 'kepenkale-store-guard' ), wp_strip_all_tags( $gateway->get_method_title() ), implode( ', ', $names ) );
			}
		}
		self::compare_rules();
		if ( ! self::$changes ) {
			return;
		}
		$user = wp_get_current_user();
		$ip   = Kepenkale_Visitor::ip();
		self::send(
			__( 'Önemli bir ayar değişti', 'kepenkale-store-guard' ),
			sprintf(
				/* translators: 1: list of changes, 2: user name, 3: IP address, 4: date. */
				__( "%1\$s\n\nKullanıcı: %2\$s\nIP: %3\$s\nTarih: %4\$s\n\nBunu siz yapmadıysanız ayarı hemen düzeltin, tüm şifreleri değiştirin ve yönetici hesaplarını denetleyin.", 'kepenkale-store-guard' ),
				'- ' . implode( "\n- ", array_unique( self::$changes ) ),
				$user->exists() ? $user->user_login : __( 'oturum açılmamış', 'kepenkale-store-guard' ),
				'' !== $ip ? $ip : '-',
				wp_date( 'd.m.Y H:i' )
			)
		);
		self::$changes = array();
	}

	/**
	 * "Send a test e-mail" button.
	 */
	public static function handle_test() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'kepenkale-store-guard' ), 403 );
		}
		check_admin_referer( 'kepenkale_test_mail' );
		$reason = '';
		add_action(
			'wp_mail_failed',
			static function ( $error ) use ( &$reason ) {
				$reason = $error->get_error_message();
			}
		);
		$sent = self::send(
			__( 'Deneme e-postası', 'kepenkale-store-guard' ),
			__( 'Bu e-postayı okuyorsanız Kepenkale uyarıları size ulaşıyor. Spam klasöründe bulduysanız e-posta ayarlarınızı gözden geçirin.', 'kepenkale-store-guard' )
		);
		if ( $sent ) {
			/* translators: %s: e-mail address. */
			$text = sprintf( __( 'Deneme e-postası %s adresine gönderildi. Birkaç dakika içinde gelmezse spam klasörüne ve SMTP eklentinizin kayıtlarına bakın.', 'kepenkale-store-guard' ), self::$to );
		} else {
			/* translators: %s: reason. */
			$text = sprintf( __( 'Deneme e-postası gönderilemedi. SMTP eklentinizin ayarlarını denetleyin. %s', 'kepenkale-store-guard' ), wp_strip_all_tags( $reason ) );
		}
		Kepenkale_Settings::redirect_with_notice( 'test_mail', $text, $sent ? 'success' : 'error' );
	}

	/**
	 * Print the test button.
	 */
	public static function render_test() {
		?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="kepenkale_test_mail">
			<?php wp_nonce_field( 'kepenkale_test_mail' ); ?>
			<p>
				<button type="submit" class="button"><?php esc_html_e( 'Deneme e-postası gönder', 'kepenkale-store-guard' ); ?></button>
				<span class="description">
					<?php
					/* translators: %s: e-mail address. */
					echo esc_html( sprintf( __( 'Kayıtlı adrese gider: %s. Adresi değiştirdiyseniz önce kaydedin.', 'kepenkale-store-guard' ), self::$to ) );
					?>
				</span>
			</p>
		</form>
		<?php
	}

	/**
	 * @param string $subject Subject.
	 * @param string $message Plain text body.
	 * @return bool Whether the message was handed over. It may still be lost on the way.
	 */
	private static function send( $subject, $message ) {
		/* translators: %s: what happened. */
		$subject = sprintf( __( 'Kepenkale’den haber var: %s', 'kepenkale-store-guard' ), $subject );
		// The sender is often the store's order address, so the message has to say who wrote it.
		$message .= "\n\n-- \n" . sprintf(
			/* translators: 1: site address, 2: address of the settings screen. */
			__( "Bu e-postayı %1\$s sitenizdeki Kepenkale eklentisi gönderdi.\nUyarı ayarları: %2\$s", 'kepenkale-store-guard' ),
			home_url(),
			Kepenkale_Settings::url()
		);
		return wp_mail( self::$to, '[' . wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) . '] ' . $subject, $message );
	}
}
