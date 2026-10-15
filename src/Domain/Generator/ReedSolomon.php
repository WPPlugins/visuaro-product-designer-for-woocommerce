<?php
/**
 * Reed Solomon error correction over GF(256) for QR codes.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Generator;

defined( 'ABSPATH' ) || exit;

final class ReedSolomon {

	/** @var list<int>|null */
	private static ?array $exp = null;

	/** @var list<int>|null */
	private static ?array $log = null;

	private static function tables(): void {
		if ( null !== self::$exp ) {
			return;
		}
		self::$exp = array_fill( 0, 512, 0 );
		self::$log = array_fill( 0, 256, 0 );
		$x         = 1;
		for ( $i = 0; $i < 255; $i++ ) {
			self::$exp[ $i ] = $x;
			self::$log[ $x ] = $i;
			$x             <<= 1;
			if ( $x & 0x100 ) {
				$x ^= 0x11D;
			}
		}
		for ( $i = 255; $i < 512; $i++ ) {
			self::$exp[ $i ] = self::$exp[ $i - 255 ];
		}
	}

	private static function mul( int $a, int $b ): int {
		if ( 0 === $a || 0 === $b ) {
			return 0;
		}
		return self::$exp[ self::$log[ $a ] + self::$log[ $b ] ];
	}

	/**
	 * @param list<int> $data Data codewords.
	 * @return list<int> EC codewords.
	 */
	public static function encode( array $data, int $ec_count ): array {
		self::tables();
		$generator = array( 1 );
		for ( $i = 0; $i < $ec_count; $i++ ) {
			$next = array_fill( 0, count( $generator ) + 1, 0 );
			foreach ( $generator as $j => $coef ) {
				$next[ $j ]     ^= $coef;
				$next[ $j + 1 ] ^= self::mul( $coef, self::$exp[ $i ] );
			}
			$generator = $next;
		}
		$remainder = array_merge( $data, array_fill( 0, $ec_count, 0 ) );
		for ( $i = 0; $i < count( $data ); $i++ ) {
			$coef = $remainder[ $i ];
			if ( 0 === $coef ) {
				continue;
			}
			foreach ( $generator as $j => $g ) {
				$remainder[ $i + $j ] ^= self::mul( $g, $coef );
			}
		}
		return array_slice( $remainder, count( $data ) );
	}
}
