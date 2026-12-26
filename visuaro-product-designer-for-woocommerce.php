<?php
/**
 * Plugin Name:       Visuaro - Product Designer for WooCommerce
 * Plugin URI:        https://propluginslab.io/shop/plugins/free-plugins/visuaro-product-designer-for-woocommerce-free/
 * Description:       Let customers design t-shirts, mugs, posters, stickers and any custom product in the browser, then generate print ready vector PDF, SVG and 300 DPI PNG files automatically.
 * Version:           1.7.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            ProPluginsLab
 * Author URI:        https://propluginslab.io/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       visuaro-product-designer-for-woocommerce
 * Domain Path:       /languages
 * WC requires at least: 8.5
 * WC tested up to:   11.4.1
 *
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'visuaro_pro_edition_is_active' ) ) {
	/**
	 * Whether the Pro edition is active.
	 *
	 * Pro is a standalone superset of this plugin, not an add-on. When Pro is
	 * active this file loads nothing at all, so the two never collide even if
	 * both happen to be enabled at the same moment.
	 *
	 * @return bool
	 */
	function visuaro_pro_edition_is_active() {
		$pro = 'visuaro-product-designer-for-woocommerce-pro/visuaro-product-designer-for-woocommerce-pro.php';
		if ( in_array( $pro, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			if ( isset( $network[ $pro ] ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( visuaro_pro_edition_is_active() || defined( 'VISUARO_VERSION' ) ) {
	// WooCommerce checks every active plugin, also one that is standing by.
	add_action(
		'before_woocommerce_init',
		static function () {
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
			}
		}
	);
	// Shown only on the Plugins screen, where the reader can act on it.
	add_action(
		'admin_notices',
		static function () {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( null === $screen || 'plugins' !== $screen->id || ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-info"><p>';
			esc_html_e( 'Visuaro - Product Designer for WooCommerce Pro is active, so this free edition is standing by and doing nothing. You can safely deactivate it. Your designs, templates and settings are shared and stay in place.', 'visuaro-product-designer-for-woocommerce' );
			echo '</p></div>';
		}
	);
	return;
}

define( 'VISUARO_VERSION', '1.7.0' );
define( 'VISUARO_EDITION', 'free' );
define( 'VISUARO_FILE', __FILE__ );
define( 'VISUARO_PATH', plugin_dir_path( __FILE__ ) );
define( 'VISUARO_URL', plugin_dir_url( __FILE__ ) );
define( 'VISUARO_ASSETS_URL', VISUARO_URL . 'assets/' );
define( 'VISUARO_BASENAME', plugin_basename( __FILE__ ) );
define( 'VISUARO_MIN_PHP', '7.4' );
define( 'VISUARO_MIN_WP', '6.4' );
define( 'VISUARO_MIN_WC', '8.5' );

if ( version_compare( PHP_VERSION, VISUARO_MIN_PHP, '<' ) ) {
	require_once VISUARO_PATH . 'src/Boot/LegacyPhpNotice.php';
	return;
}

if ( file_exists( VISUARO_PATH . 'vendor/autoload.php' ) ) {
	require_once VISUARO_PATH . 'vendor/autoload.php';
} else {
	require_once VISUARO_PATH . 'src/Boot/Autoloader.php';
	Visuaro\ProductDesigner\Boot\Autoloader::register( VISUARO_PATH . 'src/', 'Visuaro\\ProductDesigner\\' );
}

require_once VISUARO_PATH . 'src/Boot/functions.php';

Visuaro\ProductDesigner\Boot\Plugin::boot( VISUARO_FILE );
