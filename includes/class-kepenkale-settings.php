<?php
/**
 * Settings and the Settings > Kepenkale screen.
 *
 * @package Kepenkale
 */

defined( 'ABSPATH' ) || exit;

class Kepenkale_Settings {

	const OPTION = 'kepenkale';
	const PAGE   = 'kepenkale-store-guard';

	/**
	 * Out of the box nothing is closed by country: the owner decides that on the settings screen.
	 */
	const DEFAULTS = array(
		'foreign_login'       => 0,
		'foreign_orders'      => 0,
		'foreign_site'        => 0,
		'order_message'       => '',
		'allowed_ips'         => '',
		'exempt_paths'        => '',
		'login_tries'         => 5,
		'login_minutes'       => 30,
		'order_tries'         => 10,
		'rate_turkey'         => 0,
		'rate_foreign'        => 0,
		'close_xmlrpc'        => 0,
		'close_app_passwords' => 0,
		'hide_users'          => 1,
		'protect_files'       => 0,
		'close_file_editor'   => 0,
		'security_headers'    => 0,
		'alerts'              => 1,
		'alert_email'         => '',
	);

	/**
	 * What the "recommended settings" button switches on.
	 */
	const RECOMMENDED = array(
		'foreign_login'       => 1,
		'foreign_orders'      => 1,
		'login_tries'         => 5,
		'login_minutes'       => 30,
		'order_tries'         => 10,
		'rate_turkey'         => 120,
		'rate_foreign'        => 15,
		'close_xmlrpc'        => 1,
		'close_app_passwords' => 1,
		'hide_users'          => 1,
		'protect_files'       => 1,
		'close_file_editor'   => 1,
		'alerts'              => 1,
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_kepenkale_recommended', array( __CLASS__, 'apply_recommended' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KEPENKALE_FILE ), array( __CLASS__, 'add_link' ) );
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public static function all() {
		return array_merge( self::DEFAULTS, (array) get_option( self::OPTION, array() ) );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key in DEFAULTS.
	 * @return mixed
	 */
	public static function get( $key ) {
		return self::all()[ $key ];
	}

	/**
	 * A multi-line setting as a list.
	 *
	 * @param string $key Key in DEFAULTS.
	 * @return string[]
	 */
	public static function lines( $key ) {
		return array_filter( array_map( 'trim', explode( "\n", (string) self::get( $key ) ) ) );
	}

	/**
	 * Text for shoppers whose order is refused because of their country.
	 *
	 * @return string
	 */
	public static function order_message() {
		$own = (string) self::get( 'order_message' );
		return '' !== $own ? $own : __( 'Bağlantınız yurt dışından görünüyor, bu yüzden sipariş alamıyoruz. Türkiye’deyseniz VPN’i kapatıp yeniden deneyin.', 'kepenkale-store-guard' );
	}

	/**
	 * Text for visitors when the whole site is closed abroad.
	 *
	 * @return string
	 */
	public static function site_message() {
		return __( 'Bu mağaza yalnızca Türkiye’den açılır. Türkiye’deyseniz VPN’i kapatıp yeniden deneyin.', 'kepenkale-store-guard' );
	}

	/**
	 * Register the option.
	 */
	public static function register() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
			)
		);
	}

	/**
	 * Clean submitted settings and keep the owner from locking themselves out.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array();
		foreach ( self::fields() as $section ) {
			foreach ( $section['fields'] as $key => $field ) {
				$value = $input[ $key ] ?? '';
				$value = is_scalar( $value ) ? (string) $value : '';
				switch ( $field['type'] ) {
					case 'checkbox':
						$clean[ $key ] = empty( $value ) ? 0 : 1;
						break;
					case 'number':
						$clean[ $key ] = min( $field['max'], max( $field['min'], (int) $value ) );
						break;
					case 'email':
						$clean[ $key ] = sanitize_email( $value );
						break;
					default:
						$clean[ $key ] = sanitize_textarea_field( $value );
				}
			}
		}

		$clean['allowed_ips']  = self::keep_valid_lines( $clean['allowed_ips'], array( 'Kepenkale_Visitor', 'parse_range' ) );
		$clean['exempt_paths'] = self::keep_valid_lines(
			$clean['exempt_paths'],
			static function ( $line ) {
				return strlen( $line ) > 1 && '/' === $line[0];
			}
		);

		// Switching on a rule that would close the door behind the person saving it.
		$abroad = ! in_array( Kepenkale_Visitor::country(), array( '', 'TR' ), true )
			&& ! Kepenkale_Visitor::in_list( Kepenkale_Visitor::ip(), explode( "\n", $clean['allowed_ips'] ) );
		if ( $abroad && $clean['foreign_login'] && ! self::get( 'foreign_login' ) ) {
			$clean['foreign_login'] = 0;
			self::add_error( 'locked_out', __( 'Yurt dışından giriş kapatılmadı. Sizin bağlantınız da yurt dışından görünüyor, kapatılsaydı panele giremezdiniz. Önce VPN’i kapatın ya da IP adresinizi izin verilenlere ekleyin.', 'kepenkale-store-guard' ) );
		}
		return $clean;
	}

	/**
	 * Drop invalid lines and say which ones.
	 *
	 * @param string   $text     Lines.
	 * @param callable $is_valid Test for one line.
	 * @return string
	 */
	private static function keep_valid_lines( $text, $is_valid ) {
		$lines = array_unique( array_filter( array_map( 'trim', explode( "\n", $text ) ) ) );
		$valid = array_filter( $lines, $is_valid );
		$wrong = array_diff( $lines, $valid );
		if ( $wrong ) {
			/* translators: %s: comma separated list of lines. */
			self::add_error( 'invalid_lines', sprintf( __( 'Şu satırlar geçerli değil, kaydedilmedi: %s', 'kepenkale-store-guard' ), implode( ', ', $wrong ) ) );
		}
		return implode( "\n", $valid );
	}

	/**
	 * Add a settings error once, WordPress may sanitize the same option twice.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 */
	public static function add_error( $code, $message ) {
		static $shown = array();
		if ( ! isset( $shown[ $message ] ) && function_exists( 'add_settings_error' ) ) {
			$shown[ $message ] = true;
			add_settings_error( self::OPTION, $code, esc_html( $message ) );
		}
	}

	/**
	 * Save the recommended settings, keeping the owner's texts and lists.
	 */
	public static function apply_recommended() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Bu işlem için yetkiniz yok.', 'kepenkale-store-guard' ), 403 );
		}
		check_admin_referer( 'kepenkale_recommended' );
		update_option( self::OPTION, array_merge( self::all(), self::RECOMMENDED ) );
		self::redirect_with_notice( 'recommended', __( 'Önerilen ayarlar uygulandı.', 'kepenkale-store-guard' ), 'success' );
	}

	/**
	 * Go back to the settings screen and show a message there.
	 *
	 * @param string $code Code.
	 * @param string $text Message.
	 * @param string $type success or error.
	 */
	public static function redirect_with_notice( $code, $text, $type ) {
		add_settings_error( self::OPTION, $code, esc_html( $text ), $type );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url() ) );
		exit;
	}

	/**
	 * Address of the settings screen.
	 *
	 * @return string
	 */
	public static function url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Add the screen under Settings.
	 */
	public static function add_page() {
		add_options_page( 'Kepenkale Mağaza Bekçisi', 'Kepenkale', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function add_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Ayarlar', 'kepenkale-store-guard' ) . '</a>' );
		return $links;
	}

	/**
	 * Sections and fields of the screen.
	 *
	 * @return array
	 */
	public static function fields() {
		return array(
			array(
				'title'  => __( 'Yurt dışından gelenler', 'kepenkale-store-guard' ),
				'fields' => array(
					'foreign_login'  => array(
						'type'  => 'checkbox',
						'label' => __( 'Giriş', 'kepenkale-store-guard' ),
						'text'  => __( 'Yurt dışından girişi kapat', 'kepenkale-store-guard' ),
						'help'  => __( 'Yöneticiler ve müşteriler için geçerlidir.', 'kepenkale-store-guard' ),
					),
					'foreign_orders' => array(
						'type'  => 'checkbox',
						'label' => __( 'Sipariş', 'kepenkale-store-guard' ),
						'text'  => __( 'Yurt dışından siparişi kapat', 'kepenkale-store-guard' ),
						'help'  => __( 'Ürünler görünmeye devam eder.', 'kepenkale-store-guard' ),
					),
					'foreign_site'   => array(
						'type'  => 'checkbox',
						'label' => __( 'Tüm site', 'kepenkale-store-guard' ),
						'text'  => __( 'Siteyi yurt dışına tamamen kapat', 'kepenkale-store-guard' ),
						'help'  => __( 'Google, Bing ve Yandex siteye girmeye devam eder. Sosyal medyadaki bağlantı önizlemeleri çalışmaz. Sayfa önbelleği kullanıyorsanız önbellekteki sayfalar yurt dışından yine açılabilir.', 'kepenkale-store-guard' ),
					),
					'order_message'  => array(
						'type'  => 'textarea',
						'label' => __( 'Sipariş alınmadığında gösterilecek mesaj', 'kepenkale-store-guard' ),
						'help'  => __( 'Hazır metin için boş bırakın. Telefon numaranızı yazarsanız Türkiye’de VPN kullanan müşteriler size ulaşabilir.', 'kepenkale-store-guard' ),
					),
				),
			),
			array(
				'title'  => __( 'Ziyaretçi başına sınırlar', 'kepenkale-store-guard' ),
				'fields' => array(
					'login_tries'   => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 100,
						'label' => __( 'Kilitlenmeden önceki hatalı şifre sayısı', 'kepenkale-store-guard' ),
						'help'  => __( '15 dakika içinde sayılır. Yurt dışında yarısı uygulanır. 0 yazarsanız kapanır.', 'kepenkale-store-guard' ),
					),
					'login_minutes' => array(
						'type'  => 'number',
						'min'   => 1,
						'max'   => 1440,
						'label' => __( 'Kilit süresi (dakika)', 'kepenkale-store-guard' ),
						'help'  => __( 'Yurt dışında iki katı uygulanır. Bir gün içindeki üçüncü kilit 24 saat sürer.', 'kepenkale-store-guard' ),
					),
					'order_tries'   => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 1000,
						'label' => __( '10 dakikadaki sipariş denemesi', 'kepenkale-store-guard' ),
						'help'  => __( 'Çalıntı kart deneyenleri yavaşlatır. 0 yazarsanız kapanır.', 'kepenkale-store-guard' ),
					),
					'rate_turkey'   => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 10000,
						'label' => __( 'Dakikadaki istek, Türkiye', 'kepenkale-store-guard' ),
						'help'  => __( 'Arama, filtre ve form gönderimleri sayılır. 120 iyi bir başlangıçtır, 0 yazarsanız kapanır.', 'kepenkale-store-guard' ),
					),
					'rate_foreign'  => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 10000,
						'label' => __( 'Dakikadaki istek, yurt dışı', 'kepenkale-store-guard' ),
						'help'  => __( '15 iyi bir başlangıçtır, 0 yazarsanız kapanır.', 'kepenkale-store-guard' ),
					),
				),
			),
			array(
				'title'  => __( 'İstisnalar', 'kepenkale-store-guard' ),
				'fields' => array(
					'allowed_ips'  => array(
						'type'  => 'textarea',
						'label' => __( 'Her zaman izin verilen IP adresleri', 'kepenkale-store-guard' ),
						'help'  => __( 'Her satıra bir adres ya da aralık yazın. Örnek: 203.0.113.5 veya 203.0.113.0/24.', 'kepenkale-store-guard' ),
					),
					'exempt_paths' => array(
						'type'  => 'textarea',
						'label' => __( 'Herkese açık yollar', 'kepenkale-store-guard' ),
						'help'  => __( 'Her satıra bir yol yazın, / ile başlasın. Sitenize bağlanan servisler içindir. Örnek: /wp-json/servis-adi/. PayTR, iyzico, Geliver ve WooCommerce API zaten açıktır.', 'kepenkale-store-guard' ),
					),
				),
			),
			array(
				'title'  => __( 'WordPress', 'kepenkale-store-guard' ),
				'fields' => array(
					'close_xmlrpc'        => array(
						'type'  => 'checkbox',
						'label' => 'XML-RPC',
						'text'  => __( 'XML-RPC ve pingback’i kapat', 'kepenkale-store-guard' ),
						'help'  => __( 'Jetpack ya da WordPress mobil uygulamasını kullanıyorsanız açık bırakın.', 'kepenkale-store-guard' ),
					),
					'close_app_passwords' => array(
						'type'  => 'checkbox',
						'label' => __( 'Uygulama şifreleri', 'kepenkale-store-guard' ),
						'text'  => __( 'Uygulama şifrelerini kapat', 'kepenkale-store-guard' ),
						'help'  => __( 'Başka bir program sitenize bu şifreyle bağlanıyorsa açık bırakın.', 'kepenkale-store-guard' ),
					),
					'hide_users'          => array(
						'type'  => 'checkbox',
						'label' => __( 'Kullanıcı adları', 'kepenkale-store-guard' ),
						'text'  => __( 'Kullanıcı adlarını ziyaretçilerden gizle', 'kepenkale-store-guard' ),
						'help'  => __( 'Yazar sayfalarını ve herkese açık kullanıcı listesini kapatır.', 'kepenkale-store-guard' ),
					),
				),
			),
			array(
				'title'  => __( 'Dosyalar', 'kepenkale-store-guard' ),
				'fields' => array(
					'protect_files'     => array(
						'type'  => 'checkbox',
						'label' => __( 'Kritik dosyalar', 'kepenkale-store-guard' ),
						'text'  => __( 'Ayar dosyalarını ve yedekleri internete kapat', 'kepenkale-store-guard' ),
						'help'  => __( '.htaccess dosyasına kural yazar: wp-config, .env, .git, .log ve .sql gibi dosyalar açılmaz, yüklemeler klasöründe PHP çalışmaz, klasör içerikleri listelenmez. Kendi kurallarınıza dokunmaz. Site bozulursa kurallar geri alınır.', 'kepenkale-store-guard' ),
					),
					'close_file_editor' => array(
						'type'  => 'checkbox',
						'label' => __( 'Kod düzenleyici', 'kepenkale-store-guard' ),
						'text'  => __( 'Panelden tema ve eklenti kodu düzenlemeyi kapat', 'kepenkale-store-guard' ),
						'help'  => __( 'Güncellemeler ve yeni eklenti yükleme çalışmaya devam eder.', 'kepenkale-store-guard' ),
					),
					'security_headers'  => array(
						'type'  => 'checkbox',
						'label' => __( 'Güvenlik başlıkları', 'kepenkale-store-guard' ),
						'text'  => __( 'Sitenin başka sitelerde çerçeve içinde açılmasını engelle', 'kepenkale-store-guard' ),
						'help'  => __( 'X-Frame-Options, X-Content-Type-Options ve Referrer-Policy başlıklarını ekler. Sunucunuz birini zaten gönderiyorsa onu eklemez. Açtıktan sonra bir kartlı ödeme deneyin.', 'kepenkale-store-guard' ),
					),
				),
			),
			array(
				'title'  => __( 'Uyarılar', 'kepenkale-store-guard' ),
				'fields' => array(
					'alerts'      => array(
						'type'  => 'checkbox',
						'label' => __( 'E-posta', 'kepenkale-store-guard' ),
						'text'  => __( 'Önemli değişiklikleri haber ver', 'kepenkale-store-guard' ),
						'help'  => __( 'Yeni bir ağdan yönetici girişi, yeni yönetici, yeni eklenti ya da tema, havale hesabı (IBAN), ödeme yöntemi, site adresi ve üyelik ayarı değişiklikleri, bu ekranda kapatılan korumalar. Uyarı ayarları değişirse eski adrese de haber verilir.', 'kepenkale-store-guard' ),
					),
					'alert_email' => array(
						'type'  => 'email',
						'label' => __( 'Gönderilecek adres', 'kepenkale-store-guard' ),
						'help'  => __( 'Boş bırakırsanız site yöneticisinin adresi kullanılır. Uyarıların size ulaşması için FluentSMTP gibi bir SMTP eklentisi kurulu ve ayarlı olmalı. Gönderen adresi de oradan ayarlanır.', 'kepenkale-store-guard' ),
					),
				),
			),
		);
	}

	/**
	 * Print the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$values  = self::all();
		$country = Kepenkale_Visitor::country();
		if ( 'TR' === $country ) {
			$place = __( 'Türkiye', 'kepenkale-store-guard' );
		} elseif ( '' === $country ) {
			$place = __( 'ülke belirlenemedi (belirlenemeyenler engellenmez)', 'kepenkale-store-guard' );
		} else {
			$place = __( 'yurt dışı', 'kepenkale-store-guard' );
		}
		$date = (string) ( Kepenkale_Visitor::list_data()['date'] ?? '' );
		?>
		<div class="wrap">
			<h1>Kepenkale Mağaza Bekçisi</h1>
			<?php if ( defined( 'KEPENKALE_ALLOW_FOREIGN' ) && KEPENKALE_ALLOW_FOREIGN ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Ülke kuralları şu an kapalı, çünkü wp-config.php dosyasında KEPENKALE_ALLOW_FOREIGN satırı var.', 'kepenkale-store-guard' ); ?></p></div>
			<?php endif; ?>
			<?php if ( defined( 'KEPENKALE_UNLOCK' ) && KEPENKALE_UNLOCK ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Hatalı şifre sınırı şu an kapalı, çünkü wp-config.php dosyasında KEPENKALE_UNLOCK satırı var.', 'kepenkale-store-guard' ); ?></p></div>
			<?php endif; ?>
			<?php if ( Kepenkale_Visitor::is_internal() ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Sunucunuz ziyaretçilerin gerçek IP adresini göremiyor, bu yüzden ülke kuralları ve sınırlar çalışmaz. Barındırma firmanızdan gerçek ziyaretçi adresini iletmesini isteyin. Site kendi bilgisayarınızda çalışıyorsa bu uyarı normaldir.', 'kepenkale-store-guard' ); ?></p></div>
			<?php endif; ?>
			<p>
				<?php
				/* translators: 1: IP address, 2: country. */
				echo esc_html( sprintf( __( 'Bağlantınız: %1$s, %2$s.', 'kepenkale-store-guard' ), Kepenkale_Visitor::ip(), $place ) );
				echo ' ';
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Türkiye IP listesinin tarihi: %s.', 'kepenkale-store-guard' ), $date ) );
				?>
			</p>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="kepenkale_recommended">
				<?php wp_nonce_field( 'kepenkale_recommended' ); ?>
				<p>
					<button type="submit" class="button"><?php esc_html_e( 'Önerilen ayarları uygula', 'kepenkale-store-guard' ); ?></button>
					<span class="description"><?php esc_html_e( 'Yalnızca Türkiye’ye satış yapan mağazalar için: yurt dışından girişi ve siparişi kapatır, tüm sınırları açar, XML-RPC, uygulama şifreleri ve kod düzenleyiciyi kapatır, .htaccess dosyasına koruma kuralları yazar.', 'kepenkale-store-guard' ); ?></span>
				</p>
			</form>

			<form action="options.php" method="post">
				<?php settings_fields( self::PAGE ); ?>
				<?php foreach ( self::fields() as $section ) : ?>
					<h2><?php echo esc_html( $section['title'] ); ?></h2>
					<table class="form-table" role="presentation">
						<?php foreach ( $section['fields'] as $key => $field ) : ?>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr( 'kepenkale-' . $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
								<td><?php self::render_field( $key, $field, $values[ $key ] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</table>
				<?php endforeach; ?>
				<?php submit_button(); ?>
			</form>

			<?php Kepenkale_Alerts::render_test(); ?>

			<?php Kepenkale_Files::render(); ?>

			<h2><?php esc_html_e( 'Panele giremiyor musunuz?', 'kepenkale-store-guard' ); ?></h2>
			<p><?php esc_html_e( 'wp-config.php dosyasına size uyan satırı ekleyin, işiniz bitince silin. Yurt dışındaysanız:', 'kepenkale-store-guard' ); ?></p>
			<p><code>define( 'KEPENKALE_ALLOW_FOREIGN', true );</code></p>
			<p><?php esc_html_e( 'Hatalı şifre yüzünden kilitlendiyseniz:', 'kepenkale-store-guard' ); ?></p>
			<p><code>define( 'KEPENKALE_UNLOCK', true );</code></p>
		</div>
		<?php
	}

	/**
	 * Print one field.
	 *
	 * @param string $key   Setting key.
	 * @param array  $field Field definition.
	 * @param mixed  $value Current value.
	 */
	private static function render_field( $key, $field, $value ) {
		$id   = 'kepenkale-' . $key;
		$name = self::OPTION . '[' . $key . ']';
		switch ( $field['type'] ) {
			case 'checkbox':
				printf( '<label><input type="checkbox" id="%s" name="%s" value="1" %s> %s</label>', esc_attr( $id ), esc_attr( $name ), checked( $value, 1, false ), esc_html( $field['text'] ) );
				break;
			case 'number':
				printf( '<input type="number" class="small-text" id="%s" name="%s" value="%d" min="%d" max="%d">', esc_attr( $id ), esc_attr( $name ), (int) $value, (int) $field['min'], (int) $field['max'] );
				break;
			case 'textarea':
				printf( '<textarea class="large-text" rows="3" id="%s" name="%s"%s>%s</textarea>', esc_attr( $id ), esc_attr( $name ), 'order_message' === $key ? ' placeholder="' . esc_attr( self::order_message() ) . '"' : '', esc_textarea( $value ) );
				break;
			default:
				printf( '<input type="email" class="regular-text" id="%s" name="%s" value="%s" placeholder="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ), esc_attr( get_option( 'admin_email' ) ) );
		}
		if ( '' !== $field['help'] ) {
			echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
		}
	}
}
