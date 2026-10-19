<?php
/**
 * IP address and CIDR range matching.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Matches IPv4 and IPv6 addresses against single addresses and CIDR ranges.
 * Invalid entries (bad address, prefix out of range, garbage) never match and
 * never throw, so a typo in a setting cannot break a request.
 */
final class IpMatcher {

	/**
	 * @param string|list<string> $list Comma or newline separated entries, or a list.
	 */
	public static function inList( string $ip, $list ): bool {
		foreach ( self::entries( $list ) as $entry ) {
			if ( self::matches( $ip, $entry ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string|list<string> $list Comma or newline separated entries, or a list.
	 * @return list<string>
	 */
	public static function entries( $list ): array {
		$items = is_array( $list ) ? $list : preg_split( '/[\s,]+/', (string) $list );
		$out   = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			$item = trim( (string) $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	public static function matches( string $ip, string $entry ): bool {
		$ip_bin = @inet_pton( trim( $ip ) );
		if ( false === $ip_bin || '' === $ip_bin ) {
			return false;
		}
		$entry = trim( $entry );
		if ( strpos( $entry, '/' ) === false ) {
			$entry_bin = @inet_pton( $entry );
			return false !== $entry_bin && '' !== $entry_bin && hash_equals( $entry_bin, $ip_bin );
		}
		list( $network, $bits ) = explode( '/', $entry, 2 );
		$net_bin                = @inet_pton( trim( $network ) );
		if ( false === $net_bin || '' === $net_bin || strlen( $net_bin ) !== strlen( $ip_bin ) || ! preg_match( '/^\d{1,3}$/', trim( $bits ) ) ) {
			return false;
		}
		$prefix = (int) trim( $bits );
		$max    = strlen( $ip_bin ) * 8;
		if ( $prefix < 0 || $prefix > $max ) {
			return false;
		}
		$full = intdiv( $prefix, 8 );
		if ( substr( $ip_bin, 0, $full ) !== substr( $net_bin, 0, $full ) ) {
			return false;
		}
		$rest = $prefix % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $ip_bin[ $full ] ) & $mask ) === ( ord( $net_bin[ $full ] ) & $mask );
	}
}
