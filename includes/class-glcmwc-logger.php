<?php
/**
 * Builds and stores one failure event.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Single entry point every capture module calls.
 *
 * @since 1.0.0
 */
final class GLCMWC_Logger {

	/**
	 * Fingerprints already logged in this request, keyed by attempt.
	 *
	 * @var array<string, bool>
	 */
	private static $seen = array();

	/**
	 * Order IDs that already have an event in this request.
	 *
	 * @var array<int, bool>
	 */
	private static $orders = array();

	/**
	 * Log a failure.
	 *
	 * @param array $args {
	 *     Event arguments.
	 *
	 *     @type string $source        One of GLCMWC_Event_Repository::SOURCES. Required.
	 *     @type string $message       Raw message. Required.
	 *     @type string $error_code    Optional code.
	 *     @type string $checkout_type classic, block or ''.
	 *     @type string $gateway       Payment method ID.
	 *     @type int    $order_id      Order ID if one exists.
	 *     @type array  $cart          Override cart snapshot (cart_total, currency, items_count).
	 *     @type string $session_hash  Override session hash.
	 *     @type int    $user_id       Override user ID.
	 *     @type string $page_path     Override page path.
	 *     @type bool   $skip_ignore   Skip the ignored-role check (test events).
	 * }
	 * @return int Event ID, or 0 when nothing was stored.
	 */
	public static function log( array $args ) {
		$context = GLCMWC_Context::instance();

		$args = wp_parse_args(
			$args,
			array(
				'source'        => '',
				'message'       => '',
				'error_code'    => '',
				'checkout_type' => '',
				'gateway'       => '',
				'order_id'      => 0,
				'cart'          => null,
				'session_hash'  => null,
				'user_id'       => null,
				'page_path'     => null,
				'skip_ignore'   => false,
			)
		);

		if ( ! in_array( $args['source'], GLCMWC_Event_Repository::SOURCES, true ) ) {
			return 0;
		}

		$user_id = null === $args['user_id'] ? get_current_user_id() : absint( $args['user_id'] );

		if ( ! $args['skip_ignore'] && $context->is_ignored_user( $user_id ) ) {
			return 0;
		}

		/**
		 * Filters whether an event should be stored.
		 *
		 * @since 1.0.0
		 *
		 * @param bool  $store Whether to store. Default true.
		 * @param array $args  Event arguments.
		 */
		if ( ! apply_filters( 'glcmwc_should_log', true, $args ) ) {
			return 0;
		}

		$message = GLCMWC_Fingerprint::clean( $args['message'] );

		if ( '' === $message ) {
			return 0;
		}

		$code        = sanitize_text_field( (string) $args['error_code'] );
		$fingerprint = GLCMWC_Fingerprint::hash( $args['source'], $code, $message );
		$attempt     = $context->attempt_id();
		$seen_key    = $attempt . '|' . $fingerprint;

		if ( isset( self::$seen[ $seen_key ] ) ) {
			return 0;
		}

		self::$seen[ $seen_key ] = true;

		$cart = is_array( $args['cart'] ) ? wp_parse_args( $args['cart'], $context->cart_snapshot() ) : $context->cart_snapshot();

		$order_id = absint( $args['order_id'] );

		if ( $order_id ) {
			self::$orders[ $order_id ] = true;
		}

		$session_hash = null === $args['session_hash'] ? $context->session_hash() : (string) $args['session_hash'];

		if ( null === $args['page_path'] ) {
			$referer   = wp_get_referer();
			$page_path = GLCMWC_Context::path_only( $referer ? $referer : '' );
		} else {
			$page_path = GLCMWC_Context::path_only( $args['page_path'] );
		}

		return GLCMWC_Event_Repository::insert(
			array(
				'attempt_id'    => $attempt,
				'session_hash'  => $session_hash,
				'fingerprint'   => $fingerprint,
				'source'        => $args['source'],
				'checkout_type' => in_array( $args['checkout_type'], array( 'classic', 'block' ), true ) ? $args['checkout_type'] : '',
				'gateway'       => sanitize_key( (string) $args['gateway'] ),
				'error_code'    => $code,
				'message'       => $message,
				'order_id'      => $order_id,
				'cart_total'    => (float) $cart['cart_total'],
				'currency'      => strtoupper( sanitize_key( (string) $cart['currency'] ) ),
				'items_count'   => (int) $cart['items_count'],
				'customer_type' => $user_id ? 'registered' : 'guest',
				'user_id'       => $user_id,
				'page_path'     => $page_path,
				'browser'       => $context->browser(),
			)
		);
	}

	/**
	 * Whether this request already logged an event for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function logged_order( $order_id ) {
		return isset( self::$orders[ absint( $order_id ) ] );
	}
}
