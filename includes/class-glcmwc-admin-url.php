<?php
/**
 * Admin URL helper.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds links to the plugin's admin screens. Available outside wp-admin (cron, alerts).
 *
 * @since 1.0.0
 */
final class GLCMWC_Admin_URL {

	/**
	 * Admin page slug.
	 */
	const SLUG = 'glcmwc';

	/**
	 * URL of one tab.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function page( $tab = 'dashboard', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => sanitize_key( $tab ),
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}
}
