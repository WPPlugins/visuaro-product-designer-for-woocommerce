<?php
/**
 * Temporary file helper that works outside wp-admin.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

final class TempFile {

	/**
	 * Create an empty temporary file. wp_tempnam() lives in wp-admin/includes/file.php,
	 * which REST, cron and CLI requests do not load, so it is required on demand.
	 */
	public static function create( string $prefix = 'visuaro' ): string {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		return wp_tempnam( $prefix );
	}
}
