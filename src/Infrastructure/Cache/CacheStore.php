<?php
/**
 * Object cache facade with a version key.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * All keys are prefixed with a group version so a single bump invalidates
 * everything, which is the only reliable strategy on caches without wildcard delete.
 */
final class CacheStore {

	public const GROUP = 'visuaro';

	private ?int $version = null;

	private function version(): int {
		if ( null === $this->version ) {
			$stored = wp_cache_get( 'cache_version', self::GROUP );
			if ( ! is_int( $stored ) ) {
				$stored = (int) get_option( 'visuaro_cache_version', 1 );
				wp_cache_set( 'cache_version', $stored, self::GROUP );
			}
			$this->version = $stored;
		}
		return $this->version;
	}

	private function key( string $key ): string {
		return 'v' . $this->version() . ':' . $key;
	}

	/**
	 * @return mixed
	 */
	public function get( string $key ) {
		$value = wp_cache_get( $this->key( $key ), self::GROUP, false, $found );
		if ( $found ) {
			return $value;
		}
		if ( ! wp_using_ext_object_cache() ) {
			return get_transient( 'visuaro_t_' . md5( $this->key( $key ) ) );
		}
		return null;
	}

	/**
	 * @param mixed $value
	 */
	public function set( string $key, $value, int $ttl = 300 ): void {
		wp_cache_set( $this->key( $key ), $value, self::GROUP, $ttl );
		if ( ! wp_using_ext_object_cache() && $ttl > 0 ) {
			set_transient( 'visuaro_t_' . md5( $this->key( $key ) ), $value, $ttl );
		}
	}

	public function delete( string $key ): void {
		wp_cache_delete( $this->key( $key ), self::GROUP );
		delete_transient( 'visuaro_t_' . md5( $this->key( $key ) ) );
	}

	/**
	 * Invalidate everything cached by the plugin, on every backend.
	 */
	public function flush(): void {
		$next = $this->version() + 1;
		update_option( 'visuaro_cache_version', $next, false );
		wp_cache_set( 'cache_version', $next, self::GROUP );
		$this->version = $next;
		foreach ( array( 'pricing_rules_all', 'fonts_active' ) as $legacy ) {
			wp_cache_delete( $legacy, self::GROUP );
		}
		/**
		 * Fires after the plugin cache is flushed, so page cache bridges can purge too.
		 *
		 * @since 1.0.0
		 */
		do_action( 'visuaro/cache/flushed' );
	}
}
