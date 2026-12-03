<?php
/**
 * Classic (shortcode) checkout capture.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Logs every error notice added while a classic checkout request runs.
 *
 * Validation errors, coupon and stock errors, gateway messages and exceptions all end
 * up as error notices, so filtering woocommerce_add_error during the request catches them.
 *
 * @since 1.0.0
 */
final class GLCMWC_Capture_Classic {

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Capture_Classic|null
	 */
	protected static $instance = null;

	/**
	 * Whether a classic checkout request is running.
	 *
	 * @var bool
	 */
	private $in_checkout = false;

	/**
	 * Order created in this request, if any. Errors after it are payment errors.
	 *
	 * @var int
	 */
	private $order_id = 0;

	/**
	 * Cleaned message => WP_Error code, from checkout validation.
	 *
	 * @var array<string, string>
	 */
	private $codes = array();

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Capture_Classic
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
		add_action( 'wc_ajax_checkout', array( $this, 'start' ), 1 );
		add_action( 'woocommerce_before_checkout_process', array( $this, 'start' ), 1 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'collect_codes' ), 999, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'order_created' ), 1, 1 );
		add_filter( 'woocommerce_add_error', array( $this, 'capture_notice' ), 999 );
	}

	/**
	 * Mark the start of a classic checkout request.
	 *
	 * @return void
	 */
	public function start() {
		// The Store API runs its own checkout; it is captured separately.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		$this->in_checkout = true;
	}

	/**
	 * Remember the codes behind validation errors so notices can carry them.
	 *
	 * @param array    $data   Posted checkout data (unused).
	 * @param WP_Error $errors Validation errors.
	 * @return void
	 */
	public function collect_codes( $data, $errors ) {
		unset( $data );

		if ( ! $errors instanceof WP_Error ) {
			return;
		}

		foreach ( $errors->get_error_codes() as $code ) {
			foreach ( $errors->get_error_messages( $code ) as $message ) {
				$this->codes[ GLCMWC_Fingerprint::clean( $message ) ] = (string) $code;
			}
		}
	}

	/**
	 * An order exists from here on; later errors come from payment.
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function order_created( $order_id ) {
		$this->order_id = absint( $order_id );
	}

	/**
	 * Log an error notice added during checkout. The message is returned unchanged.
	 *
	 * @param string $message Notice text.
	 * @return string
	 */
	public function capture_notice( $message ) {
		if ( ! $this->in_checkout || ! is_string( $message ) || '' === $message ) {
			return $message;
		}

		$clean   = GLCMWC_Fingerprint::clean( $message );
		$code    = isset( $this->codes[ $clean ] ) ? $this->codes[ $clean ] : '';
		$gateway = GLCMWC_Context::instance()->chosen_gateway();
		$source  = 'validation';

		if ( $this->order_id ) {
			$source = 'payment';
			$order  = wc_get_order( $this->order_id );

			if ( $order ) {
				$gateway = $order->get_payment_method();
			}
		}

		GLCMWC_Logger::log(
			array(
				'source'        => $source,
				'message'       => $message,
				'error_code'    => $code,
				'checkout_type' => 'classic',
				'gateway'       => $gateway,
				'order_id'      => $this->order_id,
			)
		);

		return $message;
	}
}
