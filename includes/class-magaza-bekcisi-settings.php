<?php
/**
 * Settings and the Settings > Mağaza Bekçisi screen.
 *
 * @package MagazaBekcisi
 */

defined( 'ABSPATH' ) || exit;

class Magaza_Bekcisi_Settings {

	const OPTION = 'magaza_bekcisi';
	const PAGE   = 'magaza-bekcisi';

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
		'alerts'              => 1,
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_menu', array( __CLASS__, 'add_page' ) );
		add_action( 'admin_post_magaza_bekcisi_recommended', array( __CLASS__, 'apply_recommended' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MAGAZA_BEKCISI_FILE ), array( __CLASS__, 'add_link' ) );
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
		return '' !== $own ? $own : __( 'Your connection appears to be outside Turkey, so we cannot take your order. If you are in Turkey, turn off your VPN and try again.', 'magaza-bekcisi' );
	}

	/**
	 * Text for visitors when the whole site is closed abroad.
	 *
	 * @return string
	 */
	public static function site_message() {
		return __( 'This store is only open to visitors from Turkey. If you are in Turkey, turn off your VPN and try again.', 'magaza-bekcisi' );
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

		$clean['allowed_ips']  = self::keep_valid_lines( $clean['allowed_ips'], array( 'Magaza_Bekcisi_Visitor', 'parse_range' ) );
		$clean['exempt_paths'] = self::keep_valid_lines(
			$clean['exempt_paths'],
			static function ( $line ) {
				return strlen( $line ) > 1 && '/' === $line[0];
			}
		);

		// Switching on a rule that would close the door behind the person saving it.
		$abroad = ! in_array( Magaza_Bekcisi_Visitor::country(), array( '', 'TR' ), true )
			&& ! Magaza_Bekcisi_Visitor::in_list( Magaza_Bekcisi_Visitor::ip(), explode( "\n", $clean['allowed_ips'] ) );
		if ( $abroad && $clean['foreign_login'] && ! self::get( 'foreign_login' ) ) {
			$clean['foreign_login'] = 0;
			self::add_error( 'locked_out', __( 'Sign-in abroad was not closed, because your own connection appears to be outside Turkey and you would be locked out. Turn off your VPN or add your IP address to the allowed list first.', 'magaza-bekcisi' ) );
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
			self::add_error( 'invalid_lines', sprintf( __( 'These lines are not valid and were left out: %s', 'magaza-bekcisi' ), implode( ', ', $wrong ) ) );
		}
		return implode( "\n", $valid );
	}

	/**
	 * Add a settings error once, WordPress may sanitize the same option twice.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 */
	private static function add_error( $code, $message ) {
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
			wp_die( esc_html__( 'You are not allowed to do this.', 'magaza-bekcisi' ), 403 );
		}
		check_admin_referer( 'magaza_bekcisi_recommended' );
		update_option( self::OPTION, array_merge( self::all(), self::RECOMMENDED ) );
		add_settings_error( self::OPTION, 'recommended', esc_html__( 'Recommended settings applied.', 'magaza-bekcisi' ), 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url() ) );
		exit;
	}

	/**
	 * Address of the settings screen.
	 *
	 * @return string
	 */
	private static function url() {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Add the screen under Settings.
	 */
	public static function add_page() {
		add_options_page( 'Mağaza Bekçisi', 'Mağaza Bekçisi', 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function add_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'magaza-bekcisi' ) . '</a>' );
		return $links;
	}

	/**
	 * Sections and fields of the screen.
	 *
	 * @return array
	 */
	private static function fields() {
		return array(
			array(
				'title'  => __( 'Visitors from abroad', 'magaza-bekcisi' ),
				'fields' => array(
					'foreign_login'  => array(
						'type'  => 'checkbox',
						'label' => __( 'Sign-in', 'magaza-bekcisi' ),
						'text'  => __( 'Close signing in from abroad', 'magaza-bekcisi' ),
						'help'  => __( 'Applies to managers and customers.', 'magaza-bekcisi' ),
					),
					'foreign_orders' => array(
						'type'  => 'checkbox',
						'label' => __( 'Orders', 'magaza-bekcisi' ),
						'text'  => __( 'Close ordering from abroad', 'magaza-bekcisi' ),
						'help'  => __( 'Products stay visible.', 'magaza-bekcisi' ),
					),
					'foreign_site'   => array(
						'type'  => 'checkbox',
						'label' => __( 'Whole site', 'magaza-bekcisi' ),
						'text'  => __( 'Close the whole site abroad', 'magaza-bekcisi' ),
						'help'  => __( 'Google, Bing and Yandex can still visit. Link previews on social media stop working. If you use a page cache, pages already in the cache may still open abroad.', 'magaza-bekcisi' ),
					),
					'order_message'  => array(
						'type'  => 'textarea',
						'label' => __( 'Message for refused orders', 'magaza-bekcisi' ),
						'help'  => __( 'Leave empty for the default text. Adding your phone number helps customers who use a VPN in Turkey.', 'magaza-bekcisi' ),
					),
				),
			),
			array(
				'title'  => __( 'Limits per visitor', 'magaza-bekcisi' ),
				'fields' => array(
					'login_tries'   => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 100,
						'label' => __( 'Wrong passwords before a lock', 'magaza-bekcisi' ),
						'help'  => __( 'Counted over 15 minutes. Half as many abroad. 0 turns it off.', 'magaza-bekcisi' ),
					),
					'login_minutes' => array(
						'type'  => 'number',
						'min'   => 1,
						'max'   => 1440,
						'label' => __( 'Lock time (minutes)', 'magaza-bekcisi' ),
						'help'  => __( 'Twice as long abroad. The third lock in a day lasts 24 hours.', 'magaza-bekcisi' ),
					),
					'order_tries'   => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 1000,
						'label' => __( 'Order attempts in 10 minutes', 'magaza-bekcisi' ),
						'help'  => __( 'Slows down people testing stolen cards. 0 turns it off.', 'magaza-bekcisi' ),
					),
					'rate_turkey'   => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 10000,
						'label' => __( 'Requests per minute, Turkey', 'magaza-bekcisi' ),
						'help'  => __( 'Counts searches, filters and form posts. 120 is a good start, 0 turns it off.', 'magaza-bekcisi' ),
					),
					'rate_foreign'  => array(
						'type'  => 'number',
						'min'   => 0,
						'max'   => 10000,
						'label' => __( 'Requests per minute, abroad', 'magaza-bekcisi' ),
						'help'  => __( '15 is a good start, 0 turns it off.', 'magaza-bekcisi' ),
					),
				),
			),
			array(
				'title'  => __( 'Exceptions', 'magaza-bekcisi' ),
				'fields' => array(
					'allowed_ips'  => array(
						'type'  => 'textarea',
						'label' => __( 'Always allowed IP addresses', 'magaza-bekcisi' ),
						'help'  => __( 'One address or range per line, for example 203.0.113.5 or 203.0.113.0/24.', 'magaza-bekcisi' ),
					),
					'exempt_paths' => array(
						'type'  => 'textarea',
						'label' => __( 'Paths open to everyone', 'magaza-bekcisi' ),
						'help'  => __( 'One per line, starting with /. For services that call your site, such as /wp-json/my-service/. PayTR, iyzico, Geliver and the WooCommerce API are already open.', 'magaza-bekcisi' ),
					),
				),
			),
			array(
				'title'  => __( 'WordPress', 'magaza-bekcisi' ),
				'fields' => array(
					'close_xmlrpc'        => array(
						'type'  => 'checkbox',
						'label' => 'XML-RPC',
						'text'  => __( 'Close XML-RPC and pingbacks', 'magaza-bekcisi' ),
						'help'  => __( 'Leave open if you use Jetpack or the WordPress mobile app.', 'magaza-bekcisi' ),
					),
					'close_app_passwords' => array(
						'type'  => 'checkbox',
						'label' => __( 'Application passwords', 'magaza-bekcisi' ),
						'text'  => __( 'Close application passwords', 'magaza-bekcisi' ),
						'help'  => __( 'Leave open if another program signs in to your site with one.', 'magaza-bekcisi' ),
					),
					'hide_users'          => array(
						'type'  => 'checkbox',
						'label' => __( 'User names', 'magaza-bekcisi' ),
						'text'  => __( 'Hide user names from visitors', 'magaza-bekcisi' ),
						'help'  => __( 'Closes author pages and the public user list.', 'magaza-bekcisi' ),
					),
				),
			),
			array(
				'title'  => __( 'Alerts', 'magaza-bekcisi' ),
				'fields' => array(
					'alerts'      => array(
						'type'  => 'checkbox',
						'label' => __( 'E-mail', 'magaza-bekcisi' ),
						'text'  => __( 'Tell me when a manager signs in from a new network or somebody becomes a manager', 'magaza-bekcisi' ),
						'help'  => '',
					),
					'alert_email' => array(
						'type'  => 'email',
						'label' => __( 'Send to', 'magaza-bekcisi' ),
						'help'  => __( 'Leave empty to use the site administrator address.', 'magaza-bekcisi' ),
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
		$country = Magaza_Bekcisi_Visitor::country();
		if ( 'TR' === $country ) {
			$place = __( 'Turkey', 'magaza-bekcisi' );
		} elseif ( '' === $country ) {
			$place = __( 'country unknown (unknown visitors are never blocked)', 'magaza-bekcisi' );
		} else {
			$place = __( 'outside Turkey', 'magaza-bekcisi' );
		}
		$date = (string) ( Magaza_Bekcisi_Visitor::list_data()['date'] ?? '' );
		?>
		<div class="wrap">
			<h1>Mağaza Bekçisi</h1>
			<?php if ( defined( 'MAGAZA_BEKCISI_ALLOW_FOREIGN' ) && MAGAZA_BEKCISI_ALLOW_FOREIGN ) : ?>
				<div class="notice notice-warning"><p><?php esc_html_e( 'Country rules are off, because MAGAZA_BEKCISI_ALLOW_FOREIGN is set in wp-config.php.', 'magaza-bekcisi' ); ?></p></div>
			<?php endif; ?>
			<p>
				<?php
				/* translators: 1: IP address, 2: country. */
				echo esc_html( sprintf( __( 'Your connection: %1$s, %2$s.', 'magaza-bekcisi' ), Magaza_Bekcisi_Visitor::ip(), $place ) );
				echo ' ';
				/* translators: %s: date. */
				echo esc_html( sprintf( __( 'Turkey IP list: %s.', 'magaza-bekcisi' ), $date ) );
				?>
			</p>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="magaza_bekcisi_recommended">
				<?php wp_nonce_field( 'magaza_bekcisi_recommended' ); ?>
				<p>
					<button type="submit" class="button"><?php esc_html_e( 'Apply recommended settings', 'magaza-bekcisi' ); ?></button>
					<span class="description"><?php esc_html_e( 'For stores that sell only in Turkey: closes sign-in and orders abroad, turns on all limits, closes XML-RPC and application passwords.', 'magaza-bekcisi' ); ?></span>
				</p>
			</form>

			<form action="options.php" method="post">
				<?php settings_fields( self::PAGE ); ?>
				<?php foreach ( self::fields() as $section ) : ?>
					<h2><?php echo esc_html( $section['title'] ); ?></h2>
					<table class="form-table" role="presentation">
						<?php foreach ( $section['fields'] as $key => $field ) : ?>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr( 'mbekci-' . $key ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
								<td><?php self::render_field( $key, $field, $values[ $key ] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</table>
				<?php endforeach; ?>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Locked out?', 'magaza-bekcisi' ); ?></h2>
			<p><?php esc_html_e( 'Add this line to wp-config.php to turn the country rules off, and remove it when you are done:', 'magaza-bekcisi' ); ?></p>
			<p><code>define( 'MAGAZA_BEKCISI_ALLOW_FOREIGN', true );</code></p>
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
		$id   = 'mbekci-' . $key;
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
