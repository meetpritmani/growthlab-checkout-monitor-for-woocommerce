<?php
/**
 * Admin menu, routing and actions.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers WooCommerce → Checkout Monitor and dispatches its tabs and actions.
 *
 * @since 1.0.0
 */
final class GLCMWC_Admin {

	/**
	 * Capability required for every screen and action.
	 */
	const CAP = 'manage_woocommerce';

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Admin|null
	 */
	protected static $instance = null;

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Admin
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
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_init', array( 'GLCMWC_Settings_Page', 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_glcmwc_test_event', array( $this, 'test_event' ) );
		add_action( 'admin_post_glcmwc_export', array( 'GLCMWC_Export', 'download' ) );
		add_filter( 'plugin_action_links_' . GLCMWC_PLUGIN_BASENAME, array( $this, 'action_links' ) );
	}

	/**
	 * Add the submenu under WooCommerce.
	 *
	 * @return void
	 */
	public function menu() {
		$this->hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Checkout Monitor', 'growthlab-checkout-monitor-for-woocommerce' ),
			__( 'Checkout Monitor', 'growthlab-checkout-monitor-for-woocommerce' ),
			self::CAP,
			GLCMWC_Admin_URL::SLUG,
			array( $this, 'render' )
		);

		if ( '' !== $this->hook ) {
			add_action( 'load-' . $this->hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Runs before output: handle bulk issue actions so we can redirect.
	 *
	 * @return void
	 */
	public function load() {
		if ( 'issues' === self::current_tab() ) {
			GLCMWC_Issues_Table::handle_bulk_action();
		}
	}

	/**
	 * Admin styles on this page only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}

		wp_enqueue_style( 'glcmwc-admin', GLCMWC_PLUGIN_URL . 'assets/css/glcmwc-admin.css', array(), GLCMWC_VERSION );
	}

	/**
	 * Plugins screen links.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( GLCMWC_Admin_URL::page( 'dashboard' ) ) . '">' . esc_html__( 'Dashboard', 'growthlab-checkout-monitor-for-woocommerce' ) . '</a>',
			'<a href="' . esc_url( GLCMWC_Admin_URL::page( 'settings' ) ) . '">' . esc_html__( 'Settings', 'growthlab-checkout-monitor-for-woocommerce' ) . '</a>'
		);

		return $links;
	}

	/**
	 * Current tab from the query string, whitelisted.
	 *
	 * @return string
	 */
	public static function current_tab() {
		// Read-only routing value, whitelisted below.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return in_array( $tab, array( 'dashboard', 'issues', 'events', 'settings' ), true ) ? $tab : 'dashboard';
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'growthlab-checkout-monitor-for-woocommerce' ) );
		}

		$tab  = self::current_tab();
		$tabs = array(
			'dashboard' => __( 'Dashboard', 'growthlab-checkout-monitor-for-woocommerce' ),
			'issues'    => __( 'Issues', 'growthlab-checkout-monitor-for-woocommerce' ),
			'events'    => __( 'Event log', 'growthlab-checkout-monitor-for-woocommerce' ),
			'settings'  => __( 'Settings', 'growthlab-checkout-monitor-for-woocommerce' ),
		);

		echo '<div class="wrap glcmwc-wrap">';
		echo '<h1>' . esc_html__( 'Checkout Monitor', 'growthlab-checkout-monitor-for-woocommerce' ) . '</h1>';

		$this->notices();

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( GLCMWC_Admin_URL::page( $slug ) ),
				$slug === $tab ? ' nav-tab-active' : '',
				$slug === $tab ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		switch ( $tab ) {
			case 'issues':
				GLCMWC_Issues_Table::render_page();
				break;
			case 'events':
				GLCMWC_Events_Table::render_page();
				break;
			case 'settings':
				GLCMWC_Settings_Page::render();
				break;
			default:
				GLCMWC_Dashboard::render();
		}

		echo '</div>';
	}

	/**
	 * Show a notice after a redirect. Only known keys are displayed.
	 *
	 * @return void
	 */
	private function notices() {
		// Display-only flag set by our own redirects; whitelisted.
		$key = isset( $_GET['glcmwc_notice'] ) ? sanitize_key( wp_unslash( $_GET['glcmwc_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$messages = array(
			'test_logged' => __( 'Test failure logged. It now shows in the dashboard and event log.', 'growthlab-checkout-monitor-for-woocommerce' ),
			'updated'     => __( 'Issues updated.', 'growthlab-checkout-monitor-for-woocommerce' ),
		);

		if ( isset( $messages[ $key ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $key ] ) . '</p></div>';
		}
	}

	/**
	 * Log a sample event so the owner can see the plugin working.
	 *
	 * @return void
	 */
	public function test_event() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'growthlab-checkout-monitor-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'glcmwc_test_event' );

		GLCMWC_Logger::log(
			array(
				'source'        => 'validation',
				'message'       => __( 'Test failure from GrowthLab Checkout Monitor. You can resolve or ignore this issue.', 'growthlab-checkout-monitor-for-woocommerce' ),
				'error_code'    => 'glcmwc_test',
				'checkout_type' => '',
				'gateway'       => 'test',
				'cart'          => array(
					'cart_total'  => 0,
					'currency'    => get_woocommerce_currency(),
					'items_count' => 0,
				),
				'session_hash'  => '',
				'user_id'       => 0,
				'page_path'     => '',
				'skip_ignore'   => true,
			)
		);

		wp_safe_redirect( GLCMWC_Admin_URL::page( 'dashboard', array( 'glcmwc_notice' => 'test_logged' ) ) );
		exit;
	}

	/**
	 * Button that logs a test failure.
	 *
	 * @return void
	 */
	public static function test_button() {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="glcmwc-inline-form">';
		echo '<input type="hidden" name="action" value="glcmwc_test_event" />';
		wp_nonce_field( 'glcmwc_test_event' );
		submit_button( __( 'Send test failure', 'growthlab-checkout-monitor-for-woocommerce' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Human label for a source.
	 *
	 * @param string $source Source slug.
	 * @return string
	 */
	public static function source_label( $source ) {
		$labels = array(
			'validation'   => __( 'Checkout error', 'growthlab-checkout-monitor-for-woocommerce' ),
			'payment'      => __( 'Payment', 'growthlab-checkout-monitor-for-woocommerce' ),
			'store_api'    => __( 'Block checkout', 'growthlab-checkout-monitor-for-woocommerce' ),
			'order_failed' => __( 'Order failed', 'growthlab-checkout-monitor-for-woocommerce' ),
			'js'           => __( 'JavaScript', 'growthlab-checkout-monitor-for-woocommerce' ),
			'notice'       => __( 'Visible notice', 'growthlab-checkout-monitor-for-woocommerce' ),
		);

		return isset( $labels[ $source ] ) ? $labels[ $source ] : $source;
	}

	/**
	 * Human label for an issue status.
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'open'     => __( 'Open', 'growthlab-checkout-monitor-for-woocommerce' ),
			'resolved' => __( 'Resolved', 'growthlab-checkout-monitor-for-woocommerce' ),
			'ignored'  => __( 'Ignored', 'growthlab-checkout-monitor-for-woocommerce' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Human label for a gateway ID.
	 *
	 * @param string $gateway Gateway ID.
	 * @return string
	 */
	public static function gateway_label( $gateway ) {
		if ( '' === $gateway ) {
			return '—';
		}

		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			$gateways = WC()->payment_gateways()->payment_gateways();

			if ( isset( $gateways[ $gateway ] ) ) {
				return wp_strip_all_tags( $gateways[ $gateway ]->get_title() );
			}
		}

		return $gateway;
	}

	/**
	 * Format amounts per currency as HTML (escaped by wc_price).
	 *
	 * @param array<string, float> $amounts Currency => amount.
	 * @return string
	 */
	public static function money( array $amounts ) {
		if ( empty( $amounts ) ) {
			return wc_price( 0 );
		}

		$parts = array();
		foreach ( $amounts as $currency => $amount ) {
			$parts[] = wc_price( $amount, array( 'currency' => $currency ) );
		}

		return implode( ' + ', $parts );
	}

	/**
	 * Local date and time for a UTC MySQL datetime.
	 *
	 * @param string $gmt UTC datetime.
	 * @return string
	 */
	public static function local_time( $gmt ) {
		$timestamp = strtotime( $gmt . ' UTC' );

		if ( ! $timestamp ) {
			return '';
		}

		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
