<?php
/**
 * Shown when the host runs a PHP version older than the minimum.
 *
 * This file intentionally avoids modern syntax so it parses on PHP 5.6+.
 *
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_notices',
	function () {
		echo '<div class="notice notice-error"><p>';
		echo esc_html(
			sprintf(
				/* translators: 1: required PHP version, 2: current PHP version */
				__( 'Visuaro Product Designer requires PHP %1$s or newer. Your server runs PHP %2$s. The plugin is inactive until PHP is upgraded.', 'visuaro-product-designer-for-woocommerce' ),
				VISUARO_MIN_PHP,
				PHP_VERSION
			)
		);
		echo '</p></div>';
	}
);
