<?php
/**
 * Reads the start of a local file.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Type detection and DPI headers only need the first bytes of an upload, and
 * WP_Filesystem has no partial read, so this one helper reads them directly.
 */
final class LocalFile {

	/**
	 * First $bytes bytes of a local file, or null when it cannot be read.
	 */
	public static function head( string $path, int $bytes ): ?string {
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Partial read of a local file (upload headers); WP_Filesystem cannot read part of a file.
		$handle = fopen( $path, 'rb' );
		if ( false === $handle ) {
			return null;
		}
		$head = fread( $handle, max( 1, $bytes ) );
		fclose( $handle );
		// phpcs:enable
		return false === $head ? null : $head;
	}
}
