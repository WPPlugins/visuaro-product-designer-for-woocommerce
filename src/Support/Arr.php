<?php
/**
 * Array helpers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Small, dependency free array utilities used across layers.
 */
final class Arr {

	/**
	 * Read a nested value with dot notation, returning a default when absent.
	 *
	 * @param array<string|int, mixed> $array   Source.
	 * @param string                   $path    Dot separated path.
	 * @param mixed                    $default Fallback.
	 * @return mixed
	 */
	public static function get( array $array, string $path, $default = null ) {
		$current = $array;
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $current ) || ! array_key_exists( $segment, $current ) ) {
				return $default;
			}
			$current = $current[ $segment ];
		}
		return $current;
	}

	/**
	 * Keep only the allowed keys.
	 *
	 * @param array<string, mixed> $array Source.
	 * @param list<string>         $keys  Allowed keys.
	 * @return array<string, mixed>
	 */
	public static function only( array $array, array $keys ): array {
		return array_intersect_key( $array, array_flip( $keys ) );
	}

	/**
	 * Whether the array is a list with sequential integer keys.
	 *
	 * @param array<mixed> $array Source.
	 */
	public static function isList( array $array ): bool {
		if ( array() === $array ) {
			return true;
		}
		$expected = 0;
		foreach ( $array as $key => $unused ) {
			if ( $key !== $expected ) {
				return false;
			}
			++$expected;
		}
		return true;
	}

	/**
	 * Recursively cast to plain arrays, dropping objects that are not JSON like.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function toArray( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::toArray( $item );
			}
		}
		return $value;
	}
}
