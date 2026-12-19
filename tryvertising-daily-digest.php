<?php
/**
 * Plugin Name:       Tryvertising Daily Digest
 * Description:       One email each morning with yesterday's orders, even on zero-order days, so the store owner does not need to log in to check. Pro adds a sales summary, low-stock list, pending counts, top products, a weekly digest, extra recipients, and a CSV attachment.
 * Version:           1.0.1
 * Author:            Pieter Lombard
 * Author URI:        https://profiles.wordpress.org/zentraglow/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tryvertising-daily-digest
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 8.8
 * WC tested up to:   11.2.1
 * Requires Plugins: woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TVDD_VERSION', '1.0.1' );
define( 'TVDD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TVDD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare WooCommerce HPOS compatibility.
 * All order/product reads go through wc_get_orders() and
 * wc_get_products(), never through direct order-table SQL.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

/**
 * Pro gate. In the free build this is always false: Pro files are
 * not shipped here at all. In the Pro build, the Pro main file
 * defines TVDD_PRO_ENABLED and this returns true. Do not ship Pro
 * code in this folder.
 *
 * @return bool
 */
if ( ! function_exists( 'tvdd_is_pro' ) ) {
	function tvdd_is_pro() {
		return false;
	}
}

require_once TVDD_PLUGIN_DIR . 'includes/settings.php';
require_once TVDD_PLUGIN_DIR . 'includes/digest.php';
require_once TVDD_PLUGIN_DIR . 'includes/email.php';

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Tryvertising Daily Digest requires WooCommerce to be installed and active.', 'tryvertising-daily-digest' ) . '</p></div>';
				}
			);
			return;
		}
	}
);

/** Schedule the daily digest on activation; clear it on deactivation. */
register_activation_hook(
	__FILE__,
	function () {
		tvdd_schedule_next_digest();
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'tvdd_daily_digest' );
	}
);
add_action( 'tvdd_daily_digest', 'tvdd_run_daily_digest' );
