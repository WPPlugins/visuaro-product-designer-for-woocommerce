<?php
/**
 * Sliding window rate limiter.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\RateLimiter;

use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Backed by the object cache (Redis or Memcached when present, otherwise the
 * transient table). Keys combine the bucket with the user id or the client IP
 * so a single abusive guest cannot exhaust a shared limit.
 */
final class RateLimiter {

	/**
	 * @return Result<int> Remaining hits when allowed, otherwise fail with retry data.
	 */
	public function hit( string $bucket, int $limit, int $window_seconds, ?string $identity = null ): Result {
		$identity = $identity ?? $this->identity();
		$key      = 'visuaro_t_rl_' . hash( 'sha256', $bucket . '|' . $identity );
		$now      = time();
		$state    = wp_using_ext_object_cache() ? wp_cache_get( $key, 'visuaro' ) : get_transient( $key );
		$hits     = is_array( $state ) ? array_values( array_filter( $state, static fn( $t ): bool => is_int( $t ) && $t > $now - $window_seconds ) ) : array();

		if ( count( $hits ) >= $limit ) {
			$oldest      = min( $hits );
			$retry_after = max( 1, $oldest + $window_seconds - $now );
			return Result::fail(
				'rate_limited',
				'Too many requests. Please wait a moment and try again.',
				array(
					'status'      => 429,
					'retry_after' => $retry_after,
				)
			);
		}
		$hits[] = $now;
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $key, $hits, 'visuaro', $window_seconds );
		} else {
			set_transient( $key, $hits, $window_seconds );
		}
		return Result::ok( $limit - count( $hits ) );
	}

	public function identity(): string {
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			return 'u:' . $user_id;
		}
		return 'ip:' . self::clientIp();
	}

	/**
	 * Client IP honouring reverse proxies only when the site declares one.
	 */
	public static function clientIp(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filter the detected client IP, for sites behind a trusted proxy.
		 *
		 * @since 1.0.0
		 * @param string $ip Detected IP.
		 */
		$ip = (string) apply_filters( 'visuaro/security/client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}
}
