<?php
/**
 * Deterministic content hash of a design document.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Design;

use Visuaro\ProductDesigner\Support\Arr;

defined( 'ABSPATH' ) || exit;

/**
 * The hash is what the cart, the order and the render cache key on. It is
 * computed over a canonical (key sorted) JSON encoding, so two documents with
 * the same content but different key order share a hash.
 */
final class ContentHash {

	/**
	 * @param array<string, mixed> $document Validated document.
	 */
	public static function of( array $document ): string {
		return hash( 'sha256', self::canonical( $document ) );
	}

	/**
	 * @param mixed $value Value.
	 */
	private static function canonical( $value ): string {
		if ( is_array( $value ) ) {
			if ( Arr::isList( $value ) ) {
				return '[' . implode( ',', array_map( array( self::class, 'canonical' ), $value ) ) . ']';
			}
			ksort( $value );
			$parts = array();
			foreach ( $value as $key => $item ) {
				$parts[] = json_encode( (string) $key ) . ':' . self::canonical( $item );
			}
			return '{' . implode( ',', $parts ) . '}';
		}
		if ( is_float( $value ) ) {
			return rtrim( rtrim( number_format( $value, 4, '.', '' ), '0' ), '.' );
		}
		return (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
