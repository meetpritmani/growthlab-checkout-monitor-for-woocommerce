<?php
/**
 * Failed order capture.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Logs orders that move to Failed, e.g. declines reported after a redirect or webhook.
 *
 * @since 1.0.0
 */
final class GLCMWC_Capture_Orders {

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Capture_Orders|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Capture_Orders
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {
		add_action( 'woocommerce_order_status_failed', array( $this, 'capture_failed' ), 20, 2 );
	}

	/**
	 * Log a failed order unless this checkout already logged it.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 * @return void
	 */
	public function capture_failed( $order_id, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		// Staff changing the status by hand on the order screen is not a checkout failure.
		if ( is_admin() && ! wp_doing_ajax() && current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		$order_id = (int) $order->get_id();

		if ( GLCMWC_Logger::logged_order( $order_id ) || GLCMWC_Event_Repository::has_recent_order_event( $order_id, 60 ) ) {
			return;
		}

		$customer_id = (int) $order->get_customer_id();

		if ( GLCMWC_Context::instance()->is_ignored_user( $customer_id ) ) {
			return;
		}

		$message = '';
		$notes   = wc_get_order_notes(
			array(
				'order_id' => $order_id,
				'limit'    => 1,
				'orderby'  => 'date_created_gmt',
				'order'    => 'DESC',
			)
		);

		if ( ! empty( $notes ) && isset( $notes[0]->content ) ) {
			$message = (string) $notes[0]->content;
		}

		if ( '' === trim( wp_strip_all_tags( $message ) ) ) {
			$message = __( 'Order status changed to Failed.', 'growthlab-checkout-monitor-for-woocommerce' );
		}

		$created_via = (string) $order->get_created_via();

		GLCMWC_Logger::log(
			array(
				'source'        => 'order_failed',
				'message'       => $message,
				'checkout_type' => 'store-api' === $created_via ? 'block' : ( 'checkout' === $created_via ? 'classic' : '' ),
				'gateway'       => $order->get_payment_method(),
				'order_id'      => $order_id,
				'cart'          => array(
					'cart_total'  => (float) $order->get_total( 'edit' ),
					'currency'    => $order->get_currency(),
					'items_count' => (int) $order->get_item_count(),
				),
				'session_hash'  => (string) $order->get_meta( GLCMWC_Context::ORDER_SESSION_META ),
				'user_id'       => $customer_id,
				'page_path'     => '',
				'skip_ignore'   => true,
			)
		);
	}
}
