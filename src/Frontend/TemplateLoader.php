<?php
/**
 * Theme overridable template loader.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Looks for yourtheme/visuaro/{file} first, then the plugin's templates directory.
 */
final class TemplateLoader {

	/**
	 * @param array<string, mixed> $vars Variables extracted into the template scope.
	 */
	public static function render( string $file, array $vars = array() ): void {
		$file  = ltrim( str_replace( '..', '', $file ), '/' );
		$theme = locate_template( array( 'visuaro/' . $file ) );
		$path  = '' !== $theme ? $theme : VISUARO_PATH . 'templates/' . $file;
		/**
		 * Filter the resolved template path.
		 *
		 * @since 1.0.0
		 * @param string $path Path.
		 * @param string $file Relative file.
		 */
		$path = (string) apply_filters( 'visuaro/template/path', $path, $file );
		if ( ! is_file( $path ) ) {
			return;
		}
		foreach ( $vars as $name => $value ) {
			if ( is_string( $name ) && preg_match( '/^[a-z_][a-z0-9_]*$/', $name ) ) {
				${$name} = $value;
			}
		}
		include $path;
	}
}
