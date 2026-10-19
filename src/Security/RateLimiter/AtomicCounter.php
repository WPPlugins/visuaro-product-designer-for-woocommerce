<?php
/**
 * Expiring counter with atomic increments.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * Uses wp_cache_incr() when a persistent object cache (Redis, Memcached) is
 * present. Otherwise the counter is a transient row in the options table
 * incremented by a single INSERT ... ON DUPLICATE KEY UPDATE, which MySQL
 * applies atomically, so concurrent requests cannot both read the same value
 * and write it back. The rows use transient names, so WordPress removes them
 * with its daily expired transient cleanup.
 */
final class AtomicCounter {

	private const GROUP = 'visuaro_rl';

	/**
	 * Add one and return the new value. The counter expires $ttl seconds after it was first created.
	 */
	public function increment( string $key, int $ttl ): int {
		$ttl = max( 1, $ttl );
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, self::GROUP, $ttl );
			$value = wp_cache_incr( $key, 1, self::GROUP );
			if ( false === $value ) {
				wp_cache_set( $key, 1, self::GROUP, $ttl );
				return 1;
			}
			return (int) $value;
		}
		$wpdb = $this->db();
		if ( null === $wpdb ) {
			$value = (int) get_transient( $key ) + 1;
			set_transient( $key, $value, $ttl );
			return $value;
		}
		$name    = '_transient_' . $key;
		$timeout = '_transient_timeout_' . $key;
		$expires = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counter must be read from the database to stay atomic.
		if ( null !== $expires && (int) $expires < time() ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN (%s, %s)", $name, $timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Expired counter.
			$expires = null;
		}
		if ( null === $expires ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $timeout, (string) ( time() + $ttl ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counter expiry.
		}
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = CAST(option_value AS UNSIGNED) + 1", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic increment.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh value after the increment.
	}

	/**
	 * Current value, 0 when missing or expired.
	 */
	public function get( string $key ): int {
		if ( wp_using_ext_object_cache() ) {
			return (int) wp_cache_get( $key, self::GROUP );
		}
		$wpdb = $this->db();
		if ( null === $wpdb ) {
			return (int) get_transient( $key );
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name IN (%s, %s)", '_transient_' . $key, '_transient_timeout_' . $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counter must be read from the database.
		$map  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$map[ (string) $row['option_name'] ] = (string) $row['option_value'];
		}
		if ( isset( $map[ '_transient_timeout_' . $key ] ) && (int) $map[ '_transient_timeout_' . $key ] < time() ) {
			return 0;
		}
		return (int) ( $map[ '_transient_' . $key ] ?? 0 );
	}

	/**
	 * @return \wpdb|null
	 */
	private function db() {
		global $wpdb;
		return isset( $wpdb ) && is_object( $wpdb ) && class_exists( 'wpdb', false ) && $wpdb instanceof \wpdb ? $wpdb : null;
	}
}
