<?php
/**
 * CSV export.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Streams the filtered event log as CSV.
 *
 * @since 1.0.0
 */
final class GLCMWC_Export {

	/**
	 * Handle admin-post.php?action=glcmwc_export.
	 *
	 * @return void
	 */
	public static function download() {
		if ( ! current_user_can( GLCMWC_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'growthlab-checkout-monitor-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'glcmwc_export' );

		$filters  = GLCMWC_Events_Table::read_filters();
		$filename = 'checkout-monitor-events-' . gmdate( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'X-Content-Type-Options: nosniff' );

		// Streaming to the response body, not the filesystem.
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( false === $out ) {
			exit;
		}

		fputcsv( $out, array( 'id', 'time_utc', 'source', 'error_code', 'message', 'gateway', 'checkout_type', 'cart_total', 'currency', 'items', 'customer_type', 'order_id', 'recovered_order_id', 'page', 'browser' ) );

		GLCMWC_Event_Repository::each_event(
			$filters,
			static function ( $rows ) use ( $out ) {
				foreach ( $rows as $row ) {
					fputcsv(
						$out,
						array_map(
							array( __CLASS__, 'safe_cell' ),
							array(
								$row['id'],
								$row['created_at'],
								$row['source'],
								$row['error_code'],
								$row['message'],
								$row['gateway'],
								$row['checkout_type'],
								$row['cart_total'],
								$row['currency'],
								$row['items_count'],
								$row['customer_type'],
								$row['order_id'],
								$row['recovered_order_id'],
								$row['page_path'],
								$row['browser'],
							)
						)
					);
				}
			}
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Neutralise spreadsheet formula injection.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function safe_cell( $value ) {
		$value = (string) $value;

		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}

		return $value;
	}
}
