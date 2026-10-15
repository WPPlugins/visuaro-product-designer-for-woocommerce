<?php
/**
 * Outbound URL validation.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Http;

use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

final class UrlValidator {

	/**
	 * @return Result<array{url: string, host: string, ips: list<string>}>
	 */
	public static function validate( string $url ): Result {
		if ( strlen( $url ) > 2048 ) {
			return Result::fail( 'url_invalid', 'URL is too long.' );
		}
		$parts = wp_parse_url( $url );
		if ( false === $parts || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return Result::fail( 'url_invalid', 'URL is not valid.' );
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return Result::fail( 'url_scheme', 'Only http and https URLs are allowed.' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return Result::fail( 'url_userinfo', 'URLs with credentials are not allowed.' );
		}
		$host = strtolower( (string) $parts['host'] );
		if ( 'localhost' === $host || substr_compare( $host, '.localhost', -strlen( '.localhost' ) ) === 0 || substr_compare( $host, '.local', -strlen( '.local' ) ) === 0 || substr_compare( $host, '.internal', -strlen( '.internal' ) ) === 0 ) {
			return Result::fail( 'url_private', 'Internal hosts are not allowed.' );
		}
		$ips = array();
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips[] = $host;
		} elseif ( filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
			$ips[] = trim( $host, '[]' );
		} else {
			$records = @dns_get_record( $host, DNS_A + DNS_AAAA );
			foreach ( is_array( $records ) ? $records : array() as $record ) {
				if ( ! empty( $record['ip'] ) ) {
					$ips[] = (string) $record['ip'];
				} elseif ( ! empty( $record['ipv6'] ) ) {
					$ips[] = (string) $record['ipv6'];
				}
			}
		}
		if ( array() === $ips ) {
			return Result::fail( 'url_unresolvable', 'The host could not be resolved.' );
		}
		foreach ( $ips as $ip ) {
			if ( ! IpRangeGuard::isPublic( $ip ) ) {
				return Result::fail( 'url_private', 'The host resolves to a private address.' );
			}
		}
		return Result::ok(
			array(
				'url'  => $url,
				'host' => $host,
				'ips'  => $ips,
			)
		);
	}
}
