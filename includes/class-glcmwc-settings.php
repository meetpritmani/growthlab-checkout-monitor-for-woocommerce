<?php
/**
 * Settings storage and defaults.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the single settings option.
 *
 * @since 1.0.0
 */
final class GLCMWC_Settings {

	/**
	 * Option name. Stored as one array, not autoloaded.
	 */
	const OPTION = 'glcmwc_settings';

	/**
	 * Retention choices offered in the UI, in days.
	 *
	 * @var int[]
	 */
	const RETENTION_CHOICES = array( 7, 30, 60, 90 );

	/**
	 * Request-level cache of the merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'retention_days'      => 30,
			'browser_capture'     => 1,
			'ignore_roles'        => array( 'administrator', 'shop_manager' ),
			'alert_email'         => '',
			'alert_threshold'     => 5,
			'alert_new_issue'     => 1,
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * All settings merged over the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		}

		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Drop the request cache, e.g. after the option is saved.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Address that receives alert emails.
	 *
	 * @return string
	 */
	public static function alert_email() {
		$email = (string) self::get( 'alert_email' );

		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Recovery window in seconds: a later order within this window recovers a failure.
	 *
	 * @return int
	 */
	public static function recovery_window() {
		/**
		 * Filters how long after a failed attempt a successful order still counts as a recovery.
		 *
		 * @since 1.0.0
		 *
		 * @param int $seconds Window in seconds. Default one hour.
		 */
		return (int) apply_filters( 'glcmwc_recovery_window', HOUR_IN_SECONDS );
	}

	/**
	 * Sanitize callback for the Settings API.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array();

		$retention                = isset( $input['retention_days'] ) ? absint( $input['retention_days'] ) : $defaults['retention_days'];
		$clean['retention_days']  = in_array( $retention, self::RETENTION_CHOICES, true ) ? $retention : $defaults['retention_days'];
		$clean['browser_capture'] = empty( $input['browser_capture'] ) ? 0 : 1;

		$roles                 = isset( $input['ignore_roles'] ) && is_array( $input['ignore_roles'] ) ? array_map( 'sanitize_key', $input['ignore_roles'] ) : array();
		$known_roles           = array_keys( wp_roles()->get_names() );
		$clean['ignore_roles'] = array_values( array_intersect( $roles, $known_roles ) );

		$email                = isset( $input['alert_email'] ) ? sanitize_email( $input['alert_email'] ) : '';
		$clean['alert_email'] = is_email( $email ) ? $email : '';

		$threshold                = isset( $input['alert_threshold'] ) ? absint( $input['alert_threshold'] ) : $defaults['alert_threshold'];
		$clean['alert_threshold'] = min( 1000, $threshold );

		$clean['alert_new_issue']     = empty( $input['alert_new_issue'] ) ? 0 : 1;
		$clean['delete_on_uninstall'] = empty( $input['delete_on_uninstall'] ) ? 0 : 1;

		self::flush();

		return $clean;
	}
}
