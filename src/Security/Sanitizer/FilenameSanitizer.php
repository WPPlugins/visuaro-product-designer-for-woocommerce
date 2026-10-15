<?php
/**
 * Filename sanitizer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Stored names are always random; this only keeps a display friendly
 * original name for the UI, free of path separators and control characters.
 */
final class FilenameSanitizer {

	public static function displayName( string $name, int $max = 120 ): string {
		$name = basename( str_replace( '\\', '/', $name ) );
		$name = (string) preg_replace( '/[\x00-\x1F\x7F<>:"|?*]/u', '', $name );
		$name = trim( $name, ". \t" );
		return '' === $name ? 'file' : mb_substr( $name, 0, $max );
	}

	/**
	 * Canonical extension for a mime type. Never derived from user input.
	 */
	public static function extensionFor( string $mime ): string {
		switch ( $mime ) {
			case 'image/jpeg':
				return 'jpg';
			case 'image/png':
				return 'png';
			case 'image/gif':
				return 'gif';
			case 'image/webp':
				return 'webp';
			case 'image/avif':
				return 'avif';
			case 'image/heic':
				return 'heic';
			case 'image/tiff':
				return 'tif';
			case 'image/svg+xml':
				return 'svg';
			case 'application/pdf':
				return 'pdf';
			case 'font/ttf':
				return 'ttf';
			case 'font/otf':
				return 'otf';
			case 'font/woff':
				return 'woff';
			case 'font/woff2':
				return 'woff2';
			case 'application/zip':
				return 'zip';
			default:
				return 'bin';
		}
	}
}
