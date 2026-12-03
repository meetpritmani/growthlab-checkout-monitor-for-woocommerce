<?php
/**
 * Recovery tracking.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Marks failed attempts as recovered when the same shopper's order goes through.
 *
 * @since 1.0.0
 */
final class GLCMWC_Recovery {

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Recovery|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Recovery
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
		add_action( 'woocommerce_order_status_changed', array( $this, 'maybe_recover' ), 20, 4 );
	}

	/**
	 * Statuses that mean the order went through.
	 *
	 * @return string[]
	 */
	public static function success_statuses() {
		/**
		 * Filters which order statuses count as a successful checkout.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $statuses Status slugs without the wc- prefix.
		 */
		return (array) apply_filters( 'glcmwc_success_statuses', array( 'processing', 'completed', 'on-hold' ) );
	}

	/**
	 * Recover the session's failures when an order reaches a success status.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 * @return void
	 */
	public function maybe_recover( $order_id, $from, $to, $order = null ) {
		$success = self::success_statuses();

		if ( ! in_array( $to, $success, true ) || in_array( $from, $success, true ) ) {
			return;
		}

		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$session = (string) $order->get_meta( GLCMWC_Context::ORDER_SESSION_META );

		// Fall back to the live session only on the shopper's own request, never an admin screen.
		if ( '' === $session && ! ( is_admin() && ! wp_doing_ajax() ) ) {
			$session = GLCMWC_Context::instance()->session_hash();
		}

		GLCMWC_Event_Repository::mark_recovered( $session, (int) $order->get_id(), GLCMWC_Settings::recovery_window() );
	}
}
