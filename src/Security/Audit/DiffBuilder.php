<?php
/**
 * Shallow diff builder for audit entries.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Audit;

defined( 'ABSPATH' ) || exit;

final class DiffBuilder {

	/** @var list<string> Keys whose values are never logged. */
	private const REDACTED = array( 'password', 'secret', 'api_key', 'token', 'config' );

	/**
	 * @param array<string, mixed> $before Before.
	 * @param array<string, mixed> $after  After.
	 * @return array<string, array{from: mixed, to: mixed}>
	 */
	public static function diff( array $before, array $after ): array {
		$diff = array();
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $key ) {
			$old = $before[ $key ] ?? null;
			$new = $after[ $key ] ?? null;
			if ( $old === $new ) {
				continue;
			}
			$redact                = in_array( strtolower( (string) $key ), self::REDACTED, true );
			$diff[ (string) $key ] = array(
				'from' => $redact ? '[redacted]' : self::summarise( $old ),
				'to'   => $redact ? '[redacted]' : self::summarise( $new ),
			);
		}
		return $diff;
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	private static function summarise( $value ) {
		if ( is_array( $value ) ) {
			return sprintf( '[array of %d]', count( $value ) );
		}
		if ( is_string( $value ) && strlen( $value ) > 200 ) {
			return substr( $value, 0, 200 ) . '...';
		}
		return $value;
	}
}
