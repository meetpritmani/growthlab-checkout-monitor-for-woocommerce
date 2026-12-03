<?php
/**
 * Privacy tools integration.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Suggested policy text plus personal data export and erasure for logged-in shoppers.
 *
 * Guests are stored only as a keyed hash of their session, so there is nothing to look up by email.
 *
 * @since 1.0.0
 */
final class GLCMWC_Privacy {

	/**
	 * Rows handled per export or erase page.
	 */
	const BATCH = 100;

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Privacy|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Privacy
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
		add_action( 'admin_init', array( $this, 'policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/**
	 * Add suggested privacy policy text.
	 *
	 * @return void
	 */
	public function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'When a checkout attempt fails, this store records the error message shown, the payment method chosen, the cart total and item count, the browser family and version, and the page address without query parameters. Card numbers, email addresses and phone numbers are masked before anything is saved.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';
		$content .= '<p>' . esc_html__( 'For logged-in customers the account ID is stored with the record. For guests only a one-way hash of the shopping session is stored. IP addresses are not stored. Records are deleted automatically after the retention period set by the store, and none of this data is sent to any third party.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';

		wp_add_privacy_policy_content( __( 'GrowthLab Checkout Monitor', 'growthlab-checkout-monitor-for-woocommerce' ), wp_kses_post( $content ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['glcmwc'] = array(
			'exporter_friendly_name' => __( 'Checkout Monitor records', 'growthlab-checkout-monitor-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);

		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['glcmwc'] = array(
			'eraser_friendly_name' => __( 'Checkout Monitor records', 'growthlab-checkout-monitor-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Export a user's records.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page, 1-based.
	 * @return array
	 */
	public function export( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );

		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$rows = GLCMWC_Event_Repository::events_for_user( (int) $user->ID, absint( $page ), self::BATCH );
		$data = array();

		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'glcmwc',
				'group_label' => __( 'Failed checkout attempts', 'growthlab-checkout-monitor-for-woocommerce' ),
				'item_id'     => 'glcmwc-' . (int) $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date (UTC)', 'growthlab-checkout-monitor-for-woocommerce' ),
						'value' => $row['created_at'],
					),
					array(
						'name'  => __( 'Error', 'growthlab-checkout-monitor-for-woocommerce' ),
						'value' => $row['message'],
					),
					array(
						'name'  => __( 'Payment method', 'growthlab-checkout-monitor-for-woocommerce' ),
						'value' => $row['gateway'],
					),
					array(
						'name'  => __( 'Cart total', 'growthlab-checkout-monitor-for-woocommerce' ),
						'value' => $row['cart_total'] . ' ' . $row['currency'],
					),
					array(
						'name'  => __( 'Browser', 'growthlab-checkout-monitor-for-woocommerce' ),
						'value' => $row['browser'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::BATCH,
		);
	}

	/**
	 * Erase a user's records.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused; each call deletes the next batch).
	 * @return array
	 */
	public function erase( $email, $page = 1 ) {
		unset( $page );

		$user = get_user_by( 'email', $email );

		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$deleted = GLCMWC_Event_Repository::delete_for_user( (int) $user->ID, self::BATCH );

		return array(
			'items_removed'  => $deleted > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $deleted < self::BATCH,
		);
	}
}
