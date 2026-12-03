<?php
/**
 * Request-level context shared by the capture modules.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Holds the current attempt, session hash and cart snapshot for one request.
 *
 * @since 1.0.0
 */
final class GLCMWC_Context {

	/**
	 * Order meta key that links an order to the checkout session that created it.
	 */
	const ORDER_SESSION_META = '_glcmwc_session';

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Context|null
	 */
	protected static $instance = null;

	/**
	 * Attempt ID for this request.
	 *
	 * @var string
	 */
	private $attempt_id = '';

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Context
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
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'tag_order' ), 5, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'tag_order' ), 5, 1 );
	}

	/**
	 * Attempt ID for the current request: one per Place order click.
	 *
	 * @return string
	 */
	public function attempt_id() {
		if ( '' === $this->attempt_id ) {
			$this->attempt_id = md5( wp_generate_uuid4() );
		}

		return $this->attempt_id;
	}

	/**
	 * Use an attempt ID derived from a client hint (browser events).
	 *
	 * @param string $hint Client-supplied hint; hashed, never stored raw.
	 * @return string
	 */
	public function attempt_from_hint( $hint ) {
		$this->attempt_id = md5( $this->session_hash() . '|' . substr( (string) $hint, 0, 64 ) );

		return $this->attempt_id;
	}

	/**
	 * Hashed identifier for the shopper's WooCommerce session.
	 *
	 * Never the raw session or customer ID: a keyed hash so it cannot be reversed.
	 *
	 * @return string 64 hex characters, or '' when there is no session.
	 */
	public function session_hash() {
		$id = '';

		if ( function_exists( 'WC' ) && WC()->session && is_callable( array( WC()->session, 'get_customer_id' ) ) ) {
			$id = (string) WC()->session->get_customer_id();
		}

		if ( '' === $id && is_user_logged_in() ) {
			$id = (string) get_current_user_id();
		}

		return self::hash_id( $id );
	}

	/**
	 * Keyed hash of a session identifier.
	 *
	 * @param string $id Raw identifier.
	 * @return string
	 */
	public static function hash_id( $id ) {
		return '' === (string) $id ? '' : hash_hmac( 'sha256', (string) $id, wp_salt( 'auth' ) );
	}

	/**
	 * Store the session hash on a new order so later webhook failures and recoveries can be linked.
	 *
	 * @param int|WC_Order $order Order or ID.
	 * @return void
	 */
	public function tag_order( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		$hash  = $this->session_hash();

		if ( ! $order || '' === $hash ) {
			return;
		}

		$order->update_meta_data( self::ORDER_SESSION_META, $hash );
		$order->save_meta_data();
	}

	/**
	 * Whether the current user's role is excluded from logging.
	 *
	 * @param int $user_id Optional user to check instead of the current one.
	 * @return bool
	 */
	public function is_ignored_user( $user_id = 0 ) {
		$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();

		if ( ! $user || ! $user->exists() ) {
			return false;
		}

		$ignored = (array) GLCMWC_Settings::get( 'ignore_roles' );

		return (bool) array_intersect( $ignored, (array) $user->roles );
	}

	/**
	 * Snapshot of the current cart.
	 *
	 * @return array{cart_total: float, currency: string, items_count: int}
	 */
	public function cart_snapshot() {
		$snapshot = array(
			'cart_total'  => 0.0,
			'currency'    => get_woocommerce_currency(),
			'items_count' => 0,
		);

		if ( function_exists( 'WC' ) && WC()->cart ) {
			$snapshot['cart_total']  = (float) WC()->cart->get_total( 'edit' );
			$snapshot['items_count'] = (int) WC()->cart->get_cart_contents_count();
		}

		// On custom REST routes the cart totals are not calculated; read the stored session copy instead.
		if ( function_exists( 'WC' ) && WC()->session ) {
			$totals = WC()->session->get( 'cart_totals' );

			if ( $snapshot['cart_total'] <= 0 && is_array( $totals ) && isset( $totals['total'] ) ) {
				$snapshot['cart_total'] = (float) $totals['total'];
			}

			$items = WC()->session->get( 'cart' );

			if ( 0 === $snapshot['items_count'] && is_array( $items ) ) {
				foreach ( $items as $item ) {
					$snapshot['items_count'] += isset( $item['quantity'] ) ? absint( $item['quantity'] ) : 0;
				}
			}
		}

		return $snapshot;
	}

	/**
	 * Chosen payment method from the session.
	 *
	 * @return string
	 */
	public function chosen_gateway() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			return sanitize_key( (string) WC()->session->get( 'chosen_payment_method' ) );
		}

		return '';
	}

	/**
	 * Browser family and major version from the user agent. Nothing else is kept.
	 *
	 * @return string
	 */
	public function browser() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		$patterns = array(
			'Edge'    => '/Edg(?:e|A|iOS)?\/(\d+)/',
			'Opera'   => '/OPR\/(\d+)/',
			'Samsung' => '/SamsungBrowser\/(\d+)/',
			'Chrome'  => '/(?:Chrome|CriOS)\/(\d+)/',
			'Firefox' => '/(?:Firefox|FxiOS)\/(\d+)/',
			'Safari'  => '/Version\/(\d+).*Safari/',
		);

		foreach ( $patterns as $name => $pattern ) {
			if ( preg_match( $pattern, $ua, $m ) ) {
				return $name . ' ' . $m[1];
			}
		}

		return '' === $ua ? '' : 'Other';
	}

	/**
	 * Path of a URL, query string removed.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	public static function path_only( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );

		return is_string( $path ) ? sanitize_text_field( $path ) : '';
	}
}
