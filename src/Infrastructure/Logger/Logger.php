<?php
/**
 * Logger.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Writes to the WooCommerce log (source "visuaro") and redacts keys that
 * look like secrets or personal data before they hit disk.
 */
final class Logger {

	/** @var list<string> */
	private const REDACT = array( 'password', 'secret', 'token', 'api_key', 'email', 'authorization', 'cookie' );

	/**
	 * @param array<string, mixed> $context Context.
	 */
	public function info( string $message, array $context = array() ): void {
		$this->write( 'info', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->write( 'warning', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	public function error( string $message, array $context = array() ): void {
		$this->write( 'error', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context Context.
	 */
	private function write( string $level, string $message, array $context ): void {
		foreach ( $context as $key => $value ) {
			foreach ( self::REDACT as $needle ) {
				if ( strpos( strtolower( (string) $key ), $needle ) !== false ) {
					$context[ $key ] = '[redacted]';
				}
			}
		}
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array_merge( $context, array( 'source' => 'visuaro' ) ) );
			return;
		}
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( sprintf( '[visuaro:%s] %s %s', $level, $message, wp_json_encode( $context ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
