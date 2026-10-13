<?php
/**
 * SSRF hardened HTTP client.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Http;

use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Every outbound fetch of a merchant or customer supplied URL goes through
 * here: scheme allowlist, DNS resolution check against private ranges,
 * manual redirect following (max 2, each hop re-validated), timeout and size cap.
 */
final class SafeHttpClient {

	private int $max_bytes     = 20 * 1024 * 1024;
	private int $timeout       = 10;
	public const MAX_REDIRECTS = 2;

	public function __construct( int $max_bytes = 20 * 1024 * 1024, int $timeout = 10 ) {
		$this->max_bytes = $max_bytes;
		$this->timeout   = $timeout;
	}

	/**
	 * @return Result<array{body: string, mime: string, url: string}>
	 */
	public function get( string $url ): Result {
		$current = $url;
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$check = UrlValidator::validate( $current );
			if ( $check->isFail() ) {
				return $check;
			}
			$response = wp_remote_get(
				$current,
				array(
					'timeout'             => $this->timeout,
					'redirection'         => 0,
					'limit_response_size' => $this->max_bytes,
					'user-agent'          => 'Visuaro/' . VISUARO_VERSION . ' (+https://propluginslab.io/)',
					'reject_unsafe_urls'  => true,
				)
			);
			if ( is_wp_error( $response ) ) {
				return Result::fail( 'http_error', $response->get_error_message() );
			}
			$status = (int) wp_remote_retrieve_response_code( $response );
			if ( in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				$location = (string) wp_remote_retrieve_header( $response, 'location' );
				if ( '' === $location ) {
					return Result::fail( 'http_redirect', 'Redirect without a location.' );
				}
				$current = $this->absolute( $location, $current );
				continue;
			}
			if ( $status < 200 || $status >= 300 ) {
				return Result::fail( 'http_status', sprintf( 'The server responded with status %d.', $status ) );
			}
			$body = (string) wp_remote_retrieve_body( $response );
			if ( strlen( $body ) > $this->max_bytes ) {
				return Result::fail( 'http_too_large', 'The remote file is too large.' );
			}
			$mime = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $response, 'content-type' ) )[0] ) );
			return Result::ok(
				array(
					'body' => $body,
					'mime' => $mime,
					'url'  => $current,
				)
			);
		}
		return Result::fail( 'http_redirect', 'Too many redirects.' );
	}

	private function absolute( string $location, string $base ): string {
		if ( preg_match( '#^https?://#i', $location ) ) {
			return $location;
		}
		$parts  = wp_parse_url( $base );
		$origin = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( strncmp( $location, '/', strlen( '/' ) ) === 0 ) {
			return $origin . $location;
		}
		$path = dirname( $parts['path'] ?? '/' );
		return $origin . rtrim( $path, '/' ) . '/' . $location;
	}
}
