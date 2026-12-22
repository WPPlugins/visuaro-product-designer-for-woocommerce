<?php
/**
 * Private and reserved IP range guard.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Http;

defined( 'ABSPATH' ) || exit;

final class IpRangeGuard {

	/**
	 * Whether the address is publicly routable. Everything private, loopback,
	 * link local, multicast or reserved is rejected to stop SSRF.
	 */
	public static function isPublic( string $ip ): bool {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$long    = ip2long( $ip );
			$blocked = array(
				array( '0.0.0.0', 8 ),
				array( '10.0.0.0', 8 ),
				array( '100.64.0.0', 10 ),
				array( '127.0.0.0', 8 ),
				array( '169.254.0.0', 16 ),
				array( '172.16.0.0', 12 ),
				array( '192.0.0.0', 24 ),
				array( '192.0.2.0', 24 ),
				array( '192.168.0.0', 16 ),
				array( '198.18.0.0', 15 ),
				array( '198.51.100.0', 24 ),
				array( '203.0.113.0', 24 ),
				array( '224.0.0.0', 3 ),
			);
			foreach ( $blocked as list( $network, $bits ) ) {
				$mask = -1 << ( 32 - $bits );
				if ( ( $long & $mask ) === ( ip2long( $network ) & $mask ) ) {
					return false;
				}
			}
			return true;
		}
		$packed = inet_pton( $ip );
		if ( false === $packed ) {
			return false;
		}
		$hex = bin2hex( $packed );
		if ( strncmp( $hex, '00000000000000000000ffff', strlen( '00000000000000000000ffff' ) ) === 0 ) {
			return self::isPublic( long2ip( (int) hexdec( (string) substr( $hex, 24 ) ) ) );
		}
		// Addresses that carry an IPv4 address (NAT64 and 6to4) are as public as that address.
		if ( strncmp( $hex, '0064ff9b0000000000000000', 24 ) === 0 ) {
			return self::isPublic( long2ip( (int) hexdec( substr( $hex, 24 ) ) ) );
		}
		if ( strncmp( $hex, '2002', 4 ) === 0 ) {
			return self::isPublic( long2ip( (int) hexdec( substr( $hex, 4, 8 ) ) ) );
		}
		// Local NAT64, Teredo and documentation ranges.
		foreach ( array( '0064ff9b0001', '20010000', '20010db8' ) as $prefix ) {
			if ( strncmp( $hex, $prefix, strlen( $prefix ) ) === 0 ) {
				return false;
			}
		}
		$first = hexdec( substr( $hex, 0, 2 ) );
		if ( 0xfc === ( $first & 0xfe ) || 0xff === $first ) {
			return false;
		}
		if ( 'fe' === substr( $hex, 0, 2 ) && in_array( substr( $hex, 2, 1 ), array( '8', '9', 'a', 'b', 'c', 'd', 'e', 'f' ), true ) ) {
			return false;
		}
		if ( '0000000000000000000000000000000' === substr( $hex, 0, 31 ) ) {
			return false;
		}
		return true;
	}
}
