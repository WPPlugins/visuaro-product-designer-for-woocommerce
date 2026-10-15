<?php
/**
 * Guard clauses.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

final class Assert {

	public static function that( bool $condition, string $message ): void {
		if ( ! $condition ) {
			throw new InvalidArgumentException( esc_html( $message ) );
		}
	}

	/**
	 * @param list<string> $allowed Allowed values.
	 */
	public static function inList( string $value, array $allowed, string $label ): void {
		if ( ! in_array( $value, $allowed, true ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( '%s must be one of: %s', $label, implode( ', ', $allowed ) ) ) );
		}
	}

	public static function finite( float $value, string $label ): void {
		if ( ! is_finite( $value ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( '%s must be a finite number', $label ) ) );
		}
	}
}
