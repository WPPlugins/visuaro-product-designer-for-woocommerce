<?php
/**
 * String helpers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

final class Str {

	public static function startsWith( string $haystack, string $needle ): bool {
		return '' !== $needle && strncmp( $haystack, $needle, strlen( $needle ) ) === 0;
	}

	/**
	 * Cryptographically random URL safe token.
	 *
	 * @param int $bytes Entropy in bytes, the output is twice as long in hex.
	 */
	public static function randomToken( int $bytes = 16 ): string {
		return bin2hex( random_bytes( $bytes ) );
	}

	public static function base64UrlEncode( string $data ): string {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL safe token encoding.
	}

	/**
	 * @return string|false
	 */
	public static function base64UrlDecode( string $data ) {
		$padded = strtr( $data, '-_', '+/' );
		$pad    = strlen( $padded ) % 4;
		if ( $pad ) {
			$padded .= str_repeat( '=', 4 - $pad );
		}
		return base64_decode( $padded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- URL safe token encoding.
	}

	/**
	 * A lower case slug limited to letters, digits, hyphen and underscore.
	 */
	public static function slug( string $value, int $max = 64 ): string {
		$value = strtolower( trim( $value ) );
		$value = (string) preg_replace( '/[^a-z0-9_-]+/', '-', $value );
		$value = trim( $value, '-' );
		return (string) substr( $value, 0, $max );
	}

	/**
	 * Truncate to a byte safe multibyte length.
	 */
	public static function limit( string $value, int $max ): string {
		return mb_strlen( $value ) > $max ? mb_substr( $value, 0, $max ) : $value;
	}
}
