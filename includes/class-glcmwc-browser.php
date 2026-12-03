<?php
/**
 * Front-end script loader.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the small capture script on the cart and checkout pages only.
 *
 * @since 1.0.0
 */
final class GLCMWC_Browser {

	/**
	 * Script handle.
	 */
	const HANDLE = 'glcmwc-checkout';

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Browser|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Browser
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
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue the capture script where it is needed.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! GLCMWC_Settings::get( 'browser_capture' ) ) {
			return;
		}

		$is_checkout = function_exists( 'is_checkout' ) && is_checkout() && ! is_wc_endpoint_url( 'order-received' );
		$is_cart     = function_exists( 'is_cart' ) && is_cart();

		if ( ! $is_checkout && ! $is_cart ) {
			return;
		}

		if ( GLCMWC_Context::instance()->is_ignored_user() ) {
			return;
		}

		$page_id       = $is_checkout ? wc_get_page_id( 'checkout' ) : wc_get_page_id( 'cart' );
		$block_name    = $is_checkout ? 'woocommerce/checkout' : 'woocommerce/cart';
		$checkout_type = $is_checkout ? ( has_block( $block_name, $page_id ) ? 'block' : 'classic' ) : '';

		wp_enqueue_script(
			self::HANDLE,
			GLCMWC_PLUGIN_URL . 'assets/js/glcmwc-checkout.js',
			array(),
			GLCMWC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$config = array(
			'endpoint'     => esc_url_raw( rest_url( GLCMWC_REST::NAMESPACE_V1 . '/event' ) ),
			'nonce'        => wp_create_nonce( GLCMWC_REST::NONCE_ACTION ),
			'restNonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'page'         => $is_checkout ? 'checkout' : 'cart',
			'checkoutType' => $checkout_type,
		);

		wp_add_inline_script( self::HANDLE, 'window.glcmwcConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
