<?php
/**
 * Email alerts.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Emails the store owner when failures spike or a new kind of error appears.
 *
 * Runs every 15 minutes through Action Scheduler; each alert type sends at most once an hour.
 *
 * @since 1.0.0
 */
final class GLCMWC_Alerts {

	/**
	 * Option holding alert timestamps.
	 */
	const STATE_OPTION = 'glcmwc_alert_state';

	/**
	 * Spike window, in seconds.
	 */
	const WINDOW = 900;

	/**
	 * Minimum gap between two alerts of the same type, in seconds.
	 */
	const THROTTLE = 3600;

	/**
	 * Single instance.
	 *
	 * @var GLCMWC_Alerts|null
	 */
	protected static $instance = null;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return GLCMWC_Alerts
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
		add_action( 'glcmwc_alert_check', array( $this, 'run' ) );
	}

	/**
	 * Check both alert types.
	 *
	 * @return void
	 */
	public function run() {
		$now   = time();
		$state = wp_parse_args(
			(array) get_option( self::STATE_OPTION, array() ),
			array(
				'last_spike'   => 0,
				'last_issue'   => 0,
				'issues_since' => $now - self::WINDOW,
			)
		);

		$threshold = absint( GLCMWC_Settings::get( 'alert_threshold' ) );

		if ( $threshold > 0 && $now - (int) $state['last_spike'] >= self::THROTTLE ) {
			$count = GLCMWC_Event_Repository::attempts_since( gmdate( 'Y-m-d H:i:s', $now - self::WINDOW ) );

			if ( $count >= $threshold && $this->send_spike( $count ) ) {
				$state['last_spike'] = $now;
			}
		}

		if ( GLCMWC_Settings::get( 'alert_new_issue' ) && $now - (int) $state['last_issue'] >= self::THROTTLE ) {
			$issues = GLCMWC_Event_Repository::new_issues_since( gmdate( 'Y-m-d H:i:s', (int) $state['issues_since'] ) );

			if ( empty( $issues ) ) {
				$state['issues_since'] = $now;
			} elseif ( $this->send_new_issues( $issues ) ) {
				$state['last_issue']   = $now;
				$state['issues_since'] = $now;
			}
		}

		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Send the spike email.
	 *
	 * @param int $count Failed attempts in the window.
	 * @return bool
	 */
	private function send_spike( $count ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: 1: site name, 2: number of failed checkouts. */
		$subject = sprintf( __( '[%1$s] %2$d failed checkouts in the last 15 minutes', 'growthlab-checkout-monitor-for-woocommerce' ), $site, $count );

		$body = sprintf(
			/* translators: %d: number of failed checkouts. */
			__( '%d checkout attempts failed on your store in the last 15 minutes. That is above your alert threshold.', 'growthlab-checkout-monitor-for-woocommerce' ),
			$count
		);
		$body .= "\n\n" . __( 'If you just updated a plugin, theme or payment gateway, check that first.', 'growthlab-checkout-monitor-for-woocommerce' );
		$body .= "\n\n" . __( 'See what failed:', 'growthlab-checkout-monitor-for-woocommerce' ) . ' ' . GLCMWC_Admin_URL::page( 'dashboard' );
		$body .= "\n\n" . $this->footer();

		return wp_mail( GLCMWC_Settings::alert_email(), $subject, $body );
	}

	/**
	 * Send the new-issue email.
	 *
	 * @param array[] $issues Issue rows.
	 * @return bool
	 */
	private function send_new_issues( array $issues ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: 1: site name, 2: number of new checkout errors. */
		$subject = sprintf( _n( '[%1$s] %2$d new checkout error', '[%1$s] %2$d new checkout errors', count( $issues ), 'growthlab-checkout-monitor-for-woocommerce' ), $site, count( $issues ) );

		$lines = array( __( 'New kinds of checkout errors appeared on your store:', 'growthlab-checkout-monitor-for-woocommerce' ), '' );

		foreach ( $issues as $issue ) {
			$lines[] = '- ' . wp_strip_all_tags( (string) $issue['sample_message'] ) . ' (' . sanitize_key( (string) $issue['source'] ) . ')';
		}

		$lines[] = '';
		$lines[] = __( 'Review them:', 'growthlab-checkout-monitor-for-woocommerce' ) . ' ' . GLCMWC_Admin_URL::page( 'issues' );
		$lines[] = '';
		$lines[] = $this->footer();

		return wp_mail( GLCMWC_Settings::alert_email(), $subject, implode( "\n", $lines ) );
	}

	/**
	 * Footer explaining where the email comes from.
	 *
	 * @return string
	 */
	private function footer() {
		return __( 'Sent by GrowthLab Checkout Monitor. Change alert settings:', 'growthlab-checkout-monitor-for-woocommerce' ) . ' ' . GLCMWC_Admin_URL::page( 'settings' );
	}
}
