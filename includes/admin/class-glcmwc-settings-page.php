<?php
/**
 * Settings tab.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings API registration and the settings form.
 *
 * @since 1.0.0
 */
final class GLCMWC_Settings_Page {

	/**
	 * Settings group.
	 */
	const GROUP = 'glcmwc_settings_group';

	/**
	 * Register the setting.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			GLCMWC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'GLCMWC_Settings', 'sanitize' ),
				'default'           => GLCMWC_Settings::defaults(),
				'show_in_rest'      => false,
			)
		);

		// Shop managers manage this page, so saving must not require manage_options.
		add_filter(
			'option_page_capability_' . self::GROUP,
			static function () {
				return GLCMWC_Admin::CAP;
			}
		);
	}

	/**
	 * Render the form.
	 *
	 * @return void
	 */
	public static function render() {
		$s     = GLCMWC_Settings::all();
		$name  = GLCMWC_Settings::OPTION;
		$roles = wp_roles()->get_names();

		echo '<form method="post" action="options.php" class="glcmwc-settings">';
		settings_fields( self::GROUP );

		echo '<table class="form-table" role="presentation"><tbody>';

		// Retention.
		echo '<tr><th scope="row"><label for="glcmwc-retention">' . esc_html__( 'Keep data for', 'growthlab-checkout-monitor-for-woocommerce' ) . '</label></th><td>';
		echo '<select id="glcmwc-retention" name="' . esc_attr( $name ) . '[retention_days]">';
		foreach ( GLCMWC_Settings::RETENTION_CHOICES as $days ) {
			/* translators: %d: number of days. */
			echo '<option value="' . esc_attr( $days ) . '"' . selected( (int) $s['retention_days'], $days, false ) . '>' . esc_html( sprintf( _n( '%d day', '%d days', $days, 'growthlab-checkout-monitor-for-woocommerce' ), $days ) ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Older events are deleted automatically once a day.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p></td></tr>';

		// Browser capture.
		echo '<tr><th scope="row">' . esc_html__( 'Browser capture', 'growthlab-checkout-monitor-for-woocommerce' ) . '</th><td><label>';
		echo '<input type="checkbox" name="' . esc_attr( $name ) . '[browser_capture]" value="1"' . checked( 1, (int) $s['browser_capture'], false ) . ' /> ';
		esc_html_e( 'Record JavaScript errors and the error messages shoppers see on the cart and checkout pages', 'growthlab-checkout-monitor-for-woocommerce' );
		echo '</label><p class="description">' . esc_html__( 'Loads a small script (about 2 KB compressed) on those two pages only. Catches block checkout field errors that never reach the server.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p></td></tr>';

		// Ignore roles.
		echo '<tr><th scope="row">' . esc_html__( 'Ignore these roles', 'growthlab-checkout-monitor-for-woocommerce' ) . '</th><td><fieldset>';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Ignore these roles', 'growthlab-checkout-monitor-for-woocommerce' ) . '</legend>';
		foreach ( $roles as $role => $label ) {
			echo '<label class="glcmwc-role"><input type="checkbox" name="' . esc_attr( $name ) . '[ignore_roles][]" value="' . esc_attr( $role ) . '"' . checked( in_array( $role, (array) $s['ignore_roles'], true ), true, false ) . ' /> ' . esc_html( translate_user_role( $label ) ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'Failures by logged-in users with these roles are not recorded, so your own test orders stay out of the data.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p></fieldset></td></tr>';

		// Alert email.
		echo '<tr><th scope="row"><label for="glcmwc-alert-email">' . esc_html__( 'Alert email', 'growthlab-checkout-monitor-for-woocommerce' ) . '</label></th><td>';
		echo '<input type="email" class="regular-text" id="glcmwc-alert-email" name="' . esc_attr( $name ) . '[alert_email]" value="' . esc_attr( $s['alert_email'] ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '" />';
		echo '<p class="description">' . esc_html__( 'Leave empty to use the site admin email.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p></td></tr>';

		// Threshold.
		echo '<tr><th scope="row"><label for="glcmwc-threshold">' . esc_html__( 'Spike alert', 'growthlab-checkout-monitor-for-woocommerce' ) . '</label></th><td>';
		echo '<input type="number" min="0" max="1000" step="1" class="small-text" id="glcmwc-threshold" name="' . esc_attr( $name ) . '[alert_threshold]" value="' . esc_attr( $s['alert_threshold'] ) . '" /> ';
		esc_html_e( 'failed attempts within 15 minutes', 'growthlab-checkout-monitor-for-woocommerce' );
		echo '<p class="description">' . esc_html__( 'Set to 0 to turn spike alerts off. At most one spike email per hour.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p></td></tr>';

		// New issue.
		echo '<tr><th scope="row">' . esc_html__( 'New error alert', 'growthlab-checkout-monitor-for-woocommerce' ) . '</th><td><label>';
		echo '<input type="checkbox" name="' . esc_attr( $name ) . '[alert_new_issue]" value="1"' . checked( 1, (int) $s['alert_new_issue'], false ) . ' /> ';
		esc_html_e( 'Email me when a new kind of checkout error appears', 'growthlab-checkout-monitor-for-woocommerce' );
		echo '</label><p class="description">' . esc_html__( 'Grouped into at most one email per hour.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p></td></tr>';

		// Uninstall.
		echo '<tr><th scope="row">' . esc_html__( 'Uninstall', 'growthlab-checkout-monitor-for-woocommerce' ) . '</th><td><label>';
		echo '<input type="checkbox" name="' . esc_attr( $name ) . '[delete_on_uninstall]" value="1"' . checked( 1, (int) $s['delete_on_uninstall'], false ) . ' /> ';
		esc_html_e( 'Delete all Checkout Monitor data when the plugin is deleted', 'growthlab-checkout-monitor-for-woocommerce' );
		echo '</label></td></tr>';

		echo '</tbody></table>';
		submit_button();
		echo '</form>';

		echo '<hr /><h2>' . esc_html__( 'Check it works', 'growthlab-checkout-monitor-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Log a sample failure to see how it appears in the dashboard, issues and event log.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';
		GLCMWC_Admin::test_button();
	}
}
