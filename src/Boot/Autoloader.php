<?php
/**
 * Minimal PSR-4 autoloader used when Composer's autoloader is absent.
 *
 * Distribution ZIPs built from WordPress.org do not ship a vendor directory,
 * so the plugin must be able to load itself without Composer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

defined( 'ABSPATH' ) || exit;

final class Autoloader {

	/**
	 * Register a PSR-4 prefix to directory mapping with SPL.
	 *
	 * @param string $base_dir Absolute directory holding the namespace root, with trailing slash.
	 * @param string $prefix   Namespace prefix including the trailing backslash.
	 */
	public static function register( string $base_dir, string $prefix ): void {
		spl_autoload_register(
			static function ( string $class ) use ( $base_dir, $prefix ): void {
				if ( 0 !== strncmp( $class, $prefix, strlen( $prefix ) ) ) {
					return;
				}
				$relative = (string) substr( $class, strlen( $prefix ) );
				$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';
				if ( is_file( $file ) ) {
					require $file;
				}
			}
		);
	}
}
