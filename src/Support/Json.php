<?php
/**
 * JSON helpers with strict failure semantics.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

use JsonException;

defined( 'ABSPATH' ) || exit;

final class Json {

	/** Depth cap protects against deeply nested payloads exhausting the stack. */
	public const MAX_DEPTH = 64;

	/**
	 * Decode to an associative array, or null on any error.
	 *
	 * @return array<string|int, mixed>|null
	 */
	public static function decode( string $json ): ?array {
		try {
			$data = json_decode( $json, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING );
		} catch ( JsonException $exception ) {
			return null;
		}
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Encode without escaping slashes or unicode, for compact storage.
	 *
	 * @param mixed $value Value.
	 */
	public static function encode( $value ): string {
		try {
			return json_encode( $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE, self::MAX_DEPTH );
		} catch ( JsonException $exception ) {
			return '{}';
		}
	}

	/**
	 * Compress large JSON blobs for storage. Small payloads are stored plain
	 * so they stay greppable in the database.
	 */
	public static function pack( string $json ): string {
		if ( strlen( $json ) < 32768 || ! function_exists( 'gzcompress' ) ) {
			return $json;
		}
		$compressed = gzcompress( $json, 6 );
		return false === $compressed ? $json : 'gz:' . base64_encode( $compressed ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Compact storage encoding of design JSON.
	}

	public static function unpack( string $stored ): string {
		if ( strncmp( $stored, 'gz:', strlen( 'gz:' ) ) === 0 && function_exists( 'gzuncompress' ) ) {
			$raw = base64_decode( (string) substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Compact storage encoding of design JSON.
			if ( false !== $raw ) {
				$out = @gzuncompress( $raw );
				if ( false !== $out ) {
					return $out;
				}
			}
			return '{}';
		}
		return $stored;
	}
}
