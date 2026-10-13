<?php
/**
 * Fired when the plugin is uninstalled from the Plugins screen.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	return;
}

// The free and Pro editions share their data. While the other edition is
// still installed, removing this one must not delete anything.
if ( file_exists( WP_PLUGIN_DIR . '/visuaro-product-designer-for-woocommerce-pro/visuaro-product-designer-for-woocommerce-pro.php' ) ) {
	return;
}

if ( ! defined( 'VISUARO_PATH' ) ) {
	define( 'VISUARO_PATH', plugin_dir_path( __FILE__ ) );
}

if ( file_exists( VISUARO_PATH . 'vendor/autoload.php' ) ) {
	require_once VISUARO_PATH . 'vendor/autoload.php';
} else {
	require_once VISUARO_PATH . 'src/Boot/Autoloader.php';
	Visuaro\ProductDesigner\Boot\Autoloader::register( VISUARO_PATH . 'src/', 'Visuaro\\ProductDesigner\\' );
}

Visuaro\ProductDesigner\Boot\Uninstaller::uninstall();
