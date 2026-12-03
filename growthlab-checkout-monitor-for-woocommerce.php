<?php
/**
 * Plugin Name:       GrowthLab Checkout Monitor for WooCommerce
 * Plugin URI:        https://github.com/meetpritmani/growthlab-checkout-monitor-for-woocommerce
 * Description:       Logs every failed WooCommerce checkout attempt — validation errors, payment declines, Store API errors and checkout JavaScript crashes — and shows how much revenue they cost.
 * Version:           1.0.0
 * Author:            meetpritmani
 * Author URI:        https://github.com/meetpritmani
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       growthlab-checkout-monitor-for-woocommerce
 * Domain Path:       /languages
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.0
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'GLCMWC_VERSION', '1.0.0' );
define( 'GLCMWC_DB_VERSION', '1.0.0' );
define( 'GLCMWC_PLUGIN_FILE', __FILE__ );
define( 'GLCMWC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GLCMWC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GLCMWC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once GLCMWC_PLUGIN_DIR . 'includes/class-glcmwc-install.php';
require_once GLCMWC_PLUGIN_DIR . 'includes/class-glcmwc-plugin.php';

register_activation_hook( GLCMWC_PLUGIN_FILE, array( 'GLCMWC_Install', 'activate' ) );
register_deactivation_hook( GLCMWC_PLUGIN_FILE, array( 'GLCMWC_Install', 'deactivate' ) );

GLCMWC_Plugin::instance();
