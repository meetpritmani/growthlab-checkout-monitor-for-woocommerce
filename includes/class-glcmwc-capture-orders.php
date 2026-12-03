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
	 * Orders that failed in this request, logged at shutdown.
	 *
	 * @var int[]
	 */
	private $pending = array();

	/**
	 * Queue a failed order. Logging waits until the end of the request, so a checkout
	 * that reports the same failure as a notice is logged once, with the shopper's message.
	 *
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 * @return void
	 */
	public function capture_failed( $order_id, $order = null ) {
		unset( $order );

		// Staff changing the status by hand on the order screen is not a checkout failure.
		if ( is_admin() && ! wp_doing_ajax() && current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		if ( empty( $this->pending ) ) {
			add_action( 'shutdown', array( $this, 'flush' ), 1 );
		}

		$this->pending[ absint( $order_id ) ] = absint( $order_id );
	}

	/**
	 * Log queued failed orders that nothing else logged.
	 *
	 * @return void
	 */
	public function flush() {
		foreach ( $this->pending as $order_id ) {
			$this->log_order( $order_id );
		}

		$this->pending = array();
	}

	/**
	 * Log one failed order unless it already has an event.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	private function log_order( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order || ! $order->has_status( 'failed' ) ) {
			return;
		}

		if ( GLCMWC_Logger::logged_order( $order_id ) || GLCMWC_Event_Repository::has_recent_order_event( $order_id, 60 ) ) {
			return;
		}

		$customer_id = (int) $order->get_customer_id();

		if ( GLCMWC_Context::instance()->is_ignored_user( $customer_id ) ) {
			return;
		}

		$message     = self::failure_note( $order_id );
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

	/**
	 * The most useful recent order note: the gateway's reason, not email or status bookkeeping.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function failure_note( $order_id ) {
		$notes = wc_get_order_notes(
			array(
				'order_id' => $order_id,
				'limit'    => 5,
				'orderby'  => 'date_created_gmt',
				'order'    => 'DESC',
			)
		);

		foreach ( (array) $notes as $note ) {
			$text = trim( wp_strip_all_tags( isset( $note->content ) ? (string) $note->content : '' ) );

			// Skip WooCommerce's own "Email ... sent" bookkeeping notes.
			if ( '' === $text || 1 === preg_match( '/^Email\s/u', $text ) ) {
				continue;
			}

			// Drop the trailing status-change sentence WooCommerce appends to gateway notes.
			$reason = trim( (string) preg_replace( '/\s*Order status changed from .+ to .+\.$/u', '', $text ) );

			return '' !== $reason ? $reason : $text;
		}

		return __( 'Order status changed to Failed.', 'growthlab-checkout-monitor-for-woocommerce' );
	}
}
