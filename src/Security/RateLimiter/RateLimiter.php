<?php
/**
 * Sliding window rate limiter.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\RateLimiter;

use Visuaro\ProductDesigner\Security\Policy\IpMatcher;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Sliding window counter: hits are counted per fixed window with an atomic
 * increment (see AtomicCounter), and the previous window is weighted by how
 * much of it still overlaps the sliding window. Keys combine the bucket with
 * the user id or the client IP so a single abusive guest cannot exhaust a
 * shared limit.
 */
final class RateLimiter {

	private AtomicCounter $counter;

	public function __construct( ?AtomicCounter $counter = null ) {
		$this->counter = $counter ?? new AtomicCounter();
	}

	/**
	 * @return Result<int> Remaining hits when allowed, otherwise fail with retry data.
	 */
	public function hit( string $bucket, int $limit, int $window_seconds, ?string $identity = null ): Result {
		$identity = $identity ?? $this->identity();
		$window   = max( 1, $window_seconds );
		$now      = time();
		$slot     = intdiv( $now, $window );
		$base     = 'visuaro_t_rl_' . hash( 'sha256', $bucket . '|' . $identity . '|' . $window );
		$current  = $this->counter->increment( $base . '_' . $slot, 2 * $window );
		$previous = $this->counter->get( $base . '_' . ( $slot - 1 ) );
		$elapsed  = $now - $slot * $window;
		$weighted = $previous * ( 1 - $elapsed / $window ) + $current;
		if ( $weighted > $limit ) {
			return Result::fail(
				'rate_limited',
				'Too many requests. Please wait a moment and try again.',
				array(
					'status'      => 429,
					'retry_after' => max( 1, $window - $elapsed ),
				)
			);
		}
		return Result::ok( max( 0, (int) floor( $limit - $weighted ) ) );
	}

	public function identity(): string {
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			return 'u:' . $user_id;
		}
		return 'ip:' . self::clientIp();
	}

	/**
	 * Client IP. Forwarded headers (CF-Connecting-IP, X-Forwarded-For) are
	 * only read when REMOTE_ADDR is a trusted proxy, listed in the
	 * VISUARO_TRUSTED_PROXIES constant, the trusted_proxies setting or the
	 * visuaro/security/trusted_proxies filter. Otherwise REMOTE_ADDR is used.
	 */
	public static function clientIp(): string {
		$server = array();
		foreach ( array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $name ) {
			if ( isset( $_SERVER[ $name ] ) ) {
				$server[ $name ] = sanitize_text_field( wp_unslash( (string) $_SERVER[ $name ] ) );
			}
		}
		$remote = (string) ( $server['REMOTE_ADDR'] ?? '' );
		$ip     = self::resolveClientIp( $server, self::trustedProxies() );
		/**
		 * Filter the detected client IP, for sites behind a trusted proxy.
		 *
		 * @since 1.0.0
		 * @param string $ip Detected IP.
		 */
		$ip = (string) apply_filters( 'visuaro/security/client_ip', $ip );
		/**
		 * Filter the client IP used for rate limits, the audit log and the admin allow list.
		 *
		 * @since 1.2.0
		 * @param string $ip     Detected IP.
		 * @param string $remote REMOTE_ADDR as received.
		 */
		$ip = (string) apply_filters( 'visuaro/rate_limit/client_ip', $ip, $remote );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/**
	 * Trusted reverse proxies: addresses or CIDR ranges.
	 *
	 * @return list<string>
	 */
	public static function trustedProxies(): array {
		$list = array();
		if ( defined( 'VISUARO_TRUSTED_PROXIES' ) ) {
			$list = array_merge( $list, IpMatcher::entries( is_array( constant( 'VISUARO_TRUSTED_PROXIES' ) ) ? array_map( 'strval', (array) constant( 'VISUARO_TRUSTED_PROXIES' ) ) : (string) constant( 'VISUARO_TRUSTED_PROXIES' ) ) );
		}
		$settings = get_option( 'visuaro_settings', array() );
		if ( is_array( $settings ) && isset( $settings['trusted_proxies'] ) ) {
			$list = array_merge( $list, IpMatcher::entries( is_array( $settings['trusted_proxies'] ) ? array_map( 'strval', $settings['trusted_proxies'] ) : (string) $settings['trusted_proxies'] ) );
		}
		/**
		 * Filter the trusted reverse proxies (addresses or CIDR ranges). Forwarded
		 * client IP headers are only honoured when the request comes from one of them.
		 *
		 * @since 1.2.0
		 * @param list<string> $list Trusted proxies.
		 */
		$list = apply_filters( 'visuaro/security/trusted_proxies', $list );
		return is_array( $list ) ? IpMatcher::entries( array_map( 'strval', $list ) ) : array();
	}

	/**
	 * Pure resolution of the client address from server variables.
	 *
	 * @param array<string, string> $server  REMOTE_ADDR and HTTP_* headers.
	 * @param list<string>          $trusted Trusted proxies.
	 */
	public static function resolveClientIp( array $server, array $trusted ): string {
		$remote = trim( (string) ( $server['REMOTE_ADDR'] ?? '' ) );
		if ( ! filter_var( $remote, FILTER_VALIDATE_IP ) ) {
			return '0.0.0.0';
		}
		if ( array() === $trusted || ! IpMatcher::inList( $remote, $trusted ) ) {
			return $remote;
		}
		$cf = trim( (string) ( $server['HTTP_CF_CONNECTING_IP'] ?? '' ) );
		if ( '' !== $cf && filter_var( $cf, FILTER_VALIDATE_IP ) ) {
			return $cf;
		}
		$forwarded = (string) ( $server['HTTP_X_FORWARDED_FOR'] ?? '' );
		if ( '' !== $forwarded ) {
			// Walk from the nearest hop back; the first address that is not a trusted proxy is the client.
			$hops = array_reverse( array_map( 'trim', explode( ',', $forwarded ) ) );
			foreach ( $hops as $hop ) {
				$hop = self::stripPort( $hop );
				if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) {
					return $remote;
				}
				if ( ! IpMatcher::inList( $hop, $trusted ) ) {
					return $hop;
				}
			}
		}
		$real = trim( (string) ( $server['HTTP_X_REAL_IP'] ?? '' ) );
		if ( '' !== $real && filter_var( $real, FILTER_VALIDATE_IP ) ) {
			return $real;
		}
		return $remote;
	}

	private static function stripPort( string $hop ): string {
		if ( preg_match( '/^\[([0-9a-fA-F:.]+)\](?::\d+)?$/', $hop, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):\d+$/', $hop, $m ) ) {
			return $m[1];
		}
		return $hop;
	}
}
