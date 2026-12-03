<?php
/**
 * REST endpoint for browser-side events.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Receives JavaScript errors and visible error notices from the cart and checkout pages.
 *
 * The route must accept guests, so it is protected by a nonce, a strict field whitelist,
 * a payload size cap and a per-session rate limit.
 *
 * @since 1.0.0
 */
final class GLCMWC_REST {

	/**
	 * REST namespace.
	 */
	const NAMESPACE_V1 = 'glcmwc/v1';

	/**
	 * Nonce action for browser events.
	 */
	const NONCE_ACTION = 'glcmwc_event';

	/**
	 * Largest accepted request body, in bytes.
	 */
	const MAX_BODY = 4096;

	/**
	 * Events allowed per shopper session per window.
	 */
	const RATE_LIMIT = 20;

	/**
	 * Events allowed per IP address per window (covers clients that drop cookies).
	 */
	const RATE_LIMIT_IP = 60;

	/**
	 * Rate-limit window, in seconds.
	 */
	const RATE_WINDOW = 600;

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_REST|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_REST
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
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/event',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'glcmwc_nonce'  => array(
						'type'     => 'string',
						'required' => true,
					),
					'type'          => array(
						'type'     => 'string',
						'enum'     => array( 'js', 'notice' ),
						'required' => true,
					),
					'message'       => array(
						'type'              => 'string',
						'required'          => true,
						'maxLength'         => 1000,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'file'          => array(
						'type'              => 'string',
						'maxLength'         => 500,
						'sanitize_callback' => 'esc_url_raw',
					),
					'line'          => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
					'page'          => array(
						'type' => 'string',
						'enum' => array( 'cart', 'checkout' ),
					),
					'checkout_type' => array(
						'type' => 'string',
						'enum' => array( 'classic', 'block', '' ),
					),
					'attempt'       => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z0-9_-]{1,64}$',
					),
					'url'           => array(
						'type'              => 'string',
						'maxLength'         => 2000,
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
	}

	/**
	 * Permission check: capture enabled, body small enough, valid nonce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function permission( $request ) {
		if ( ! GLCMWC_Settings::get( 'browser_capture' ) ) {
			return new WP_Error( 'glcmwc_disabled', __( 'Browser capture is turned off.', 'growthlab-checkout-monitor-for-woocommerce' ), array( 'status' => 403 ) );
		}

		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return new WP_Error( 'glcmwc_too_large', __( 'Payload too large.', 'growthlab-checkout-monitor-for-woocommerce' ), array( 'status' => 413 ) );
		}

		$nonce = (string) $request->get_param( 'glcmwc_nonce' );

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return new WP_Error( 'glcmwc_bad_nonce', __( 'Invalid or expired request.', 'growthlab-checkout-monitor-for-woocommerce' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * Store one browser event.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle( $request ) {
		// The Store API is not loaded on custom REST routes; the cart and session are needed here.
		if ( function_exists( 'wc_load_cart' ) && function_exists( 'WC' ) && null === WC()->cart ) {
			wc_load_cart();
		}

		$context = GLCMWC_Context::instance();

		if ( ! $this->within_rate_limit() ) {
			return new WP_REST_Response( array( 'logged' => false ), 429 );
		}

		$type    = (string) $request->get_param( 'type' );
		$message = (string) $request->get_param( 'message' );
		$clean   = GLCMWC_Fingerprint::clean( $message );

		if ( '' === $clean ) {
			return new WP_REST_Response( array( 'logged' => false ), 200 );
		}

		// Server capture wins: a notice the server already logged is not stored twice.
		if ( 'notice' === $type && GLCMWC_Event_Repository::has_recent_duplicate( $context->session_hash(), $clean, 30 ) ) {
			return new WP_REST_Response( array( 'logged' => false ), 200 );
		}

		$attempt = (string) $request->get_param( 'attempt' );
		$context->attempt_from_hint( '' !== $attempt ? $attempt : wp_generate_uuid4() );

		$code = 'notice' === $type ? 'visible_notice' : 'js_error';

		if ( 'js' === $type ) {
			$file = GLCMWC_Context::path_only( (string) $request->get_param( 'file' ) );
			$line = absint( $request->get_param( 'line' ) );

			if ( '' !== $file ) {
				$message .= ' (' . $file . ( $line ? ':' . $line : '' ) . ')';
			}
		}

		$id = GLCMWC_Logger::log(
			array(
				'source'        => 'notice' === $type ? 'notice' : 'js',
				'message'       => $message,
				'error_code'    => $code,
				'checkout_type' => (string) $request->get_param( 'checkout_type' ),
				'gateway'       => $context->chosen_gateway(),
				'page_path'     => (string) $request->get_param( 'url' ),
			)
		);

		return new WP_REST_Response( array( 'logged' => $id > 0 ), 200 );
	}

	/**
	 * Count this request against the per-IP limit and, when a real session exists, the per-session limit.
	 *
	 * @return bool True when still within both limits.
	 */
	private function within_rate_limit() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		if ( ! $this->bump( 'ip:' . $ip, self::RATE_LIMIT_IP ) ) {
			return false;
		}

		if ( function_exists( 'WC' ) && WC()->session && WC()->session->has_session() ) {
			return $this->bump( 'session:' . GLCMWC_Context::instance()->session_hash(), self::RATE_LIMIT );
		}

		return true;
	}

	/**
	 * Increment one counter.
	 *
	 * @param string $who   Identifier (hashed before use).
	 * @param int    $limit Maximum per window.
	 * @return bool True when the counter was still under the limit.
	 */
	private function bump( $who, $limit ) {
		$key   = 'glcmwc_rl_' . substr( GLCMWC_Context::hash_id( $who ), 0, 24 );
		$count = (int) get_transient( $key );

		if ( $count >= $limit ) {
			return false;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );

		return true;
	}
}
