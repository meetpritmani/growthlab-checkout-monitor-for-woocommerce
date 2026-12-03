<?php
/**
 * Plugin bootstrap.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every module together and guards against running without WooCommerce.
 *
 * @since 1.0.0
 */
final class GLCMWC_Plugin {

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Hook the bootstrap into WordPress.
	 */
	protected function __construct() {
		require_once GLCMWC_PLUGIN_DIR . 'includes/class-glcmwc-settings.php';

		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	/**
	 * Declare compatibility with WooCommerce feature flags.
	 *
	 * @return void
	 */
	public function declare_compatibility() {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', GLCMWC_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', GLCMWC_PLUGIN_FILE, true );
	}

	/**
	 * Load includes and start modules.
	 *
	 * @return void
	 */
	public function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_woocommerce_notice' ) );

			return;
		}

		$this->includes();

		GLCMWC_Install::maybe_upgrade();
		add_action( 'init', array( 'GLCMWC_Install', 'schedule_jobs' ) );

		GLCMWC_Context::instance();
		GLCMWC_Capture_Classic::instance();
		GLCMWC_Capture_Store_API::instance();
		GLCMWC_Capture_Orders::instance();
		GLCMWC_Recovery::instance();
		GLCMWC_REST::instance();
		GLCMWC_Browser::instance();
		GLCMWC_Alerts::instance();
		GLCMWC_Cleanup::instance();
		GLCMWC_Privacy::instance();

		if ( is_admin() ) {
			GLCMWC_Admin::instance();
		}
	}

	/**
	 * Require every class file.
	 *
	 * @return void
	 */
	private function includes() {
		$dir = GLCMWC_PLUGIN_DIR . 'includes/';

		require_once $dir . 'class-glcmwc-fingerprint.php';
		require_once $dir . 'class-glcmwc-event-repository.php';
		require_once $dir . 'class-glcmwc-context.php';
		require_once $dir . 'class-glcmwc-logger.php';
		require_once $dir . 'class-glcmwc-capture-classic.php';
		require_once $dir . 'class-glcmwc-capture-store-api.php';
		require_once $dir . 'class-glcmwc-capture-orders.php';
		require_once $dir . 'class-glcmwc-recovery.php';
		require_once $dir . 'class-glcmwc-rest.php';
		require_once $dir . 'class-glcmwc-browser.php';
		require_once $dir . 'class-glcmwc-admin-url.php';
		require_once $dir . 'class-glcmwc-alerts.php';
		require_once $dir . 'class-glcmwc-cleanup.php';
		require_once $dir . 'class-glcmwc-privacy.php';

		if ( is_admin() ) {
			require_once $dir . 'admin/class-glcmwc-admin.php';
			require_once $dir . 'admin/class-glcmwc-dashboard.php';
			require_once $dir . 'admin/class-glcmwc-issues-table.php';
			require_once $dir . 'admin/class-glcmwc-events-table.php';
			require_once $dir . 'admin/class-glcmwc-settings-page.php';
			require_once $dir . 'admin/class-glcmwc-export.php';
		}
	}

	/**
	 * Admin notice shown when WooCommerce is not active.
	 *
	 * @return void
	 */
	public function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		echo '<div class="notice notice-error"><p>';
		esc_html_e( 'GrowthLab Checkout Monitor needs WooCommerce to be installed and active.', 'growthlab-checkout-monitor-for-woocommerce' );
		echo '</p></div>';
	}
}
