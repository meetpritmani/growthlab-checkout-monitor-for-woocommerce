<?php
/**
 * Block checkout (Store API) capture.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Logs error responses from the Store API checkout route.
 *
 * @since 1.0.0
 */
final class GLCMWC_Capture_Store_API {

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Capture_Store_API|null
	 */
	protected static $instance = null;

	/**
	 * Draft order created for this checkout request.
	 *
	 * @var int
	 */
	private $order_id = 0;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Capture_Store_API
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
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'remember_order' ), 10, 1 );
		add_filter( 'rest_post_dispatch', array( $this, 'capture_response' ), 999, 3 );
	}

	/**
	 * Remember the draft order the Store API is working on.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function remember_order( $order ) {
		if ( $order instanceof WC_Order ) {
			$this->order_id = (int) $order->get_id();
		}
	}

	/**
	 * Log an error response from the checkout route. The response is returned unchanged.
	 *
	 * @param WP_HTTP_Response|mixed $response Response.
	 * @param WP_REST_Server         $server   Server (unused).
	 * @param WP_REST_Request        $request  Request.
	 * @return WP_HTTP_Response|mixed
	 */
	public function capture_response( $response, $server, $request ) {
		unset( $server );

		if ( ! $response instanceof WP_HTTP_Response || ! $request instanceof WP_REST_Request ) {
			return $response;
		}

		if ( 'POST' !== $request->get_method() || ! self::is_checkout_route( $request->get_route() ) ) {
			return $response;
		}

		if ( $response->get_status() < 400 ) {
			return $response;
		}

		$data    = $response->get_data();
		$code    = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : 'http_' . $response->get_status();
		$message = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : '';

		if ( '' === $message ) {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'Checkout request failed with HTTP status %d.', 'growthlab-checkout-monitor-for-woocommerce' ), (int) $response->get_status() );
		}

		$source = false !== strpos( $code, 'payment' ) ? 'payment' : 'store_api';

		GLCMWC_Logger::log(
			array(
				'source'        => $source,
				'message'       => $message,
				'error_code'    => $code,
				'checkout_type' => 'block',
				'gateway'       => sanitize_key( (string) $request->get_param( 'payment_method' ) ),
				'order_id'      => $this->order_id,
			)
		);

		return $response;
	}

	/**
	 * Whether a REST route is the Store API checkout route (any version).
	 *
	 * @param string $route Route.
	 * @return bool
	 */
	public static function is_checkout_route( $route ) {
		return 1 === preg_match( '#^/wc/store(?:/v\d+)?/checkout/?$#', (string) $route );
	}
}
