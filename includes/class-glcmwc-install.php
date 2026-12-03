<?php
/**
 * Installation, upgrades and scheduled jobs.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the custom tables and manages scheduled actions.
 *
 * @since 1.0.0
 */
final class GLCMWC_Install {

	/**
	 * Option that stores the installed database schema version.
	 */
	const DB_VERSION_OPTION = 'glcmwc_db_version';

	/**
	 * Action Scheduler group for every job this plugin schedules.
	 */
	const AS_GROUP = 'glcmwc';

	/**
	 * Activation callback.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		update_option( self::DB_VERSION_OPTION, GLCMWC_DB_VERSION, false );

		if ( false === get_option( GLCMWC_Settings::OPTION, false ) ) {
			add_option( GLCMWC_Settings::OPTION, GLCMWC_Settings::defaults(), '', false );
		}
	}

	/**
	 * Deactivation callback: stop scheduled jobs. Data stays until uninstall.
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'glcmwc_cleanup', array(), self::AS_GROUP );
			as_unschedule_all_actions( 'glcmwc_alert_check', array(), self::AS_GROUP );
		}
	}

	/**
	 * Run schema upgrades when the stored version is behind the code.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== GLCMWC_DB_VERSION ) {
			self::activate();
		}
	}

	/**
	 * Schedule the recurring jobs once Action Scheduler is ready.
	 *
	 * @return void
	 */
	public static function schedule_jobs() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}

		if ( false === as_has_scheduled_action( 'glcmwc_cleanup', array(), self::AS_GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, 'glcmwc_cleanup', array(), self::AS_GROUP );
		}

		if ( false === as_has_scheduled_action( 'glcmwc_alert_check', array(), self::AS_GROUP ) ) {
			as_schedule_recurring_action( time() + 15 * MINUTE_IN_SECONDS, 15 * MINUTE_IN_SECONDS, 'glcmwc_alert_check', array(), self::AS_GROUP );
		}
	}

	/**
	 * Name of the events table, with the site prefix.
	 *
	 * @return string
	 */
	public static function events_table() {
		global $wpdb;

		return $wpdb->prefix . 'glcmwc_events';
	}

	/**
	 * Name of the issues table, with the site prefix.
	 *
	 * @return string
	 */
	public static function issues_table() {
		global $wpdb;

		return $wpdb->prefix . 'glcmwc_issues';
	}

	/**
	 * Create or update both tables with dbDelta.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$events  = self::events_table();
		$issues  = self::issues_table();

		$sql = "CREATE TABLE {$events} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  attempt_id char(32) NOT NULL,
  session_hash char(64) NOT NULL,
  fingerprint char(32) NOT NULL,
  source varchar(20) NOT NULL,
  checkout_type varchar(10) NOT NULL DEFAULT '',
  gateway varchar(100) NOT NULL DEFAULT '',
  error_code varchar(100) NOT NULL DEFAULT '',
  message text NOT NULL,
  order_id bigint(20) unsigned DEFAULT NULL,
  cart_total decimal(19,4) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT '',
  items_count smallint(5) unsigned NOT NULL DEFAULT 0,
  customer_type varchar(10) NOT NULL DEFAULT 'guest',
  user_id bigint(20) unsigned DEFAULT NULL,
  page_path varchar(255) NOT NULL DEFAULT '',
  browser varchar(50) NOT NULL DEFAULT '',
  recovered_order_id bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY fingerprint (fingerprint),
  KEY session_hash (session_hash),
  KEY source_created (source,created_at),
  KEY order_id (order_id),
  KEY user_id (user_id)
) {$collate};
CREATE TABLE {$issues} (
  fingerprint char(32) NOT NULL,
  source varchar(20) NOT NULL,
  error_code varchar(100) NOT NULL DEFAULT '',
  sample_message text NOT NULL,
  first_seen datetime NOT NULL,
  last_seen datetime NOT NULL,
  event_count int(10) unsigned NOT NULL DEFAULT 0,
  status varchar(10) NOT NULL DEFAULT 'open',
  PRIMARY KEY  (fingerprint),
  KEY last_seen (last_seen),
  KEY status (status)
) {$collate};";

		dbDelta( $sql );
	}
}
