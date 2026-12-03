<?php
/**
 * Retention cleanup.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Deletes events older than the retention setting, once a day.
 *
 * @since 1.0.0
 */
final class GLCMWC_Cleanup {

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Cleanup|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Cleanup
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
		add_action( 'glcmwc_cleanup', array( $this, 'run' ) );
	}

	/**
	 * Purge old rows.
	 *
	 * @return int Events deleted.
	 */
	public function run() {
		$days   = max( 1, absint( GLCMWC_Settings::get( 'retention_days' ) ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return GLCMWC_Event_Repository::purge( $cutoff );
	}
}
