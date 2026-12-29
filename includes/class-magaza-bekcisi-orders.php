<?php
/**
 * Order rules: closed abroad (optional) and limited per address, which slows down stolen card testing.
 *
 * Covers the classic checkout, the checkout block (Store API) and the "pay for order" page.
 * Payment provider callbacks use other addresses and never reach these checks.
 *
 * @package MagazaBekcisi
 */

defined( 'ABSPATH' ) || exit;

class Magaza_Bekcisi_Orders {

	const WINDOW = 600; // Attempts are counted over 10 minutes.

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'show_notice' ), 5 );
		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'show_block_notice' ) );
		add_action( 'woocommerce_before_checkout_process', array( __CLASS__, 'check_classic' ), 1 );
		add_action( 'woocommerce_before_pay_action', array( __CLASS__, 'check_pay_page' ), 1 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'check_store_api' ), 10, 3 );
	}

	/**
	 * Whether orders are closed for this visitor.
	 *
	 * @return bool
	 */
	private static function is_closed() {
		return Magaza_Bekcisi_Settings::get( 'foreign_orders' ) && Magaza_Bekcisi_Visitor::is_foreign() && ! current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Count this attempt and say why it is refused.
	 *
	 * @return string Reason, '' when the order may go on.
	 */
	private static function refusal() {
		if ( self::is_closed() ) {
			return Magaza_Bekcisi_Settings::order_message();
		}
		$limit = (int) Magaza_Bekcisi_Settings::get( 'order_tries' );
		$id    = Magaza_Bekcisi_Visitor::counter_id();
		if ( $limit < 1 || '' === $id || Magaza_Bekcisi_Visitor::is_allowed_ip() || current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}
		Magaza_Bekcisi_Visitor::hold();
		// The time runs from the first attempt: many shoppers can share one mobile address.
		$seen = (array) get_transient( 'mbekci_order_' . $id );
		if ( ( $seen['end'] ?? 0 ) <= time() ) {
			$seen = array(
				'end'   => time() + self::WINDOW,
				'count' => 0,
			);
		}
		++$seen['count'];
		set_transient( 'mbekci_order_' . $id, $seen, $seen['end'] - time() );
		Magaza_Bekcisi_Visitor::release();
		return $seen['count'] > $limit ? __( 'Çok fazla sipariş denemesi yapıldı. Lütfen 10 dakika sonra yeniden deneyin.', 'magaza-bekcisi' ) : '';
	}

	/**
	 * Tell the shopper before the form is filled in, not after.
	 */
	public static function show_notice() {
		if ( self::is_closed() ) {
			wc_print_notice( esc_html( Magaza_Bekcisi_Settings::order_message() ), 'error' );
		}
	}

	/**
	 * The same for the checkout block, which does not run the hooks of the classic form.
	 *
	 * @param string $html Block.
	 * @return string
	 */
	public static function show_block_notice( $html ) {
		return self::is_closed() ? wc_print_notice( esc_html( Magaza_Bekcisi_Settings::order_message() ), 'error', array(), true ) . $html : $html;
	}

	/**
	 * Classic checkout.
	 *
	 * @throws Exception When refused, WooCommerce shows the message to the shopper.
	 */
	public static function check_classic() {
		$reason = self::refusal();
		if ( '' !== $reason ) {
			throw new Exception( esc_html( $reason ) );
		}
	}

	/**
	 * Payment page of an existing order.
	 */
	public static function check_pay_page() {
		$reason = self::refusal();
		if ( '' !== $reason ) {
			wc_add_notice( esc_html( $reason ), 'error' );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}
	}

	/**
	 * Checkout block, also when the request is wrapped in a batch. WordPress ignores the case of a route.
	 *
	 * @param mixed           $response Response so far.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function check_store_api( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || 'POST' !== $request->get_method() || ! preg_match( '#^/wc/store(/v\d+)?/checkout(/|$)#i', $request->get_route() ) ) {
			return $response;
		}
		$reason = self::refusal();
		return '' === $reason ? $response : new WP_Error( 'magaza_bekcisi_order_refused', $reason, array( 'status' => 403 ) );
	}
}
