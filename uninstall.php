<?php
/**
 * Uninstall: remove data only when the store owner opted in.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'glcmwc_cleanup', array(), 'glcmwc' );
	as_unschedule_all_actions( 'glcmwc_alert_check', array(), 'glcmwc' );
}

$glcmwc_settings = get_option( 'glcmwc_settings', array() );

if ( ! is_array( $glcmwc_settings ) || empty( $glcmwc_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'glcmwc_events' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'glcmwc_issues' ) );

delete_option( 'glcmwc_settings' );
delete_option( 'glcmwc_db_version' );
delete_option( 'glcmwc_alert_state' );

foreach ( array( 1, 7, 30 ) as $glcmwc_days ) {
	delete_transient( 'glcmwc_dash_summary_' . $glcmwc_days );
	delete_transient( 'glcmwc_dash_series_' . $glcmwc_days );
}
