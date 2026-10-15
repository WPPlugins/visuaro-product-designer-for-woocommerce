<?php
/**
 * QR code encoder (byte mode, versions 1 to 40, all EC levels).
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Self contained ISO 18004 encoder. Returns a boolean module matrix that the
 * writers turn into vector rectangles, so QR codes print as crisp vectors.
 */
final class QrCodeEncoder {

	/** @var array<string, int> */
	private const EC_INDEX = array(
		'L' => 0,
		'M' => 1,
		'Q' => 2,
		'H' => 3,
	);

	/** @var list<array{0:int,1:int,2:int,3:int}> total codewords per level and blocks: [ecPerBlock, group1Blocks, group1Data, group2Blocks] indexed [version-1][ec] */
	private const TABLE = array(
		array( array( 7, 1, 19, 0 ), array( 10, 1, 16, 0 ), array( 13, 1, 13, 0 ), array( 17, 1, 9, 0 ) ),
		array( array( 10, 1, 34, 0 ), array( 16, 1, 28, 0 ), array( 22, 1, 22, 0 ), array( 28, 1, 16, 0 ) ),
		array( array( 15, 1, 55, 0 ), array( 26, 1, 44, 0 ), array( 18, 2, 17, 0 ), array( 22, 2, 13, 0 ) ),
		array( array( 20, 1, 80, 0 ), array( 18, 2, 32, 0 ), array( 26, 2, 24, 0 ), array( 16, 4, 9, 0 ) ),
		array( array( 26, 1, 108, 0 ), array( 24, 2, 43, 0 ), array( 18, 2, 15, 2 ), array( 22, 2, 11, 2 ) ),
		array( array( 18, 2, 68, 0 ), array( 16, 4, 27, 0 ), array( 24, 4, 19, 0 ), array( 28, 4, 15, 0 ) ),
		array( array( 20, 2, 78, 0 ), array( 18, 4, 31, 0 ), array( 18, 2, 14, 4 ), array( 26, 4, 13, 1 ) ),
		array( array( 24, 2, 97, 0 ), array( 22, 2, 38, 2 ), array( 22, 4, 18, 2 ), array( 26, 4, 14, 2 ) ),
		array( array( 30, 2, 116, 0 ), array( 22, 3, 36, 2 ), array( 20, 4, 16, 4 ), array( 24, 4, 12, 4 ) ),
		array( array( 18, 2, 68, 2 ), array( 26, 4, 43, 1 ), array( 24, 6, 19, 2 ), array( 28, 6, 15, 2 ) ),
	);

	/** @var list<int> Alignment pattern centres per version. */
	private const ALIGN = array( array(), array( 6, 18 ), array( 6, 22 ), array( 6, 26 ), array( 6, 30 ), array( 6, 34 ), array( 6, 22, 38 ), array( 6, 24, 42 ), array( 6, 26, 46 ), array( 6, 28, 50 ) );

	/**
	 * @return list<list<bool>>|null Matrix, or null when the payload is too long (max version 10, about 270 bytes at level L).
	 */
	public static function encode( string $data, string $level = 'M' ): ?array {
		$ec      = self::EC_INDEX[ $level ] ?? 1;
		$version = null;
		$bytes   = strlen( $data );
		for ( $v = 1; $v <= 10; $v++ ) {
			$row      = self::TABLE[ $v - 1 ][ $ec ];
			$capacity = $row[1] * $row[2] + $row[3] * ( $row[2] + 1 );
			$header   = $v < 10 ? 2 : 3;
			if ( $capacity - $header >= $bytes ) {
				$version = $v;
				break;
			}
		}
		if ( null === $version ) {
			return null;
		}
		$row   = self::TABLE[ $version - 1 ][ $ec ];
		$total = $row[1] * $row[2] + $row[3] * ( $row[2] + 1 );
		$bits  = '0100' . str_pad( decbin( $bytes ), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT );
		foreach ( str_split( $data ) as $char ) {
			$bits .= str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}
		$bits = (string) substr( $bits . '0000', 0, min( strlen( $bits ) + 4, $total * 8 ) );
		$bits = str_pad( $bits, (int) ( ceil( strlen( $bits ) / 8 ) * 8 ), '0' );
		$pad  = array( 0xEC, 0x11 );
		$i    = 0;
		while ( strlen( $bits ) < $total * 8 ) {
			$bits .= str_pad( decbin( $pad[ $i++ % 2 ] ), 8, '0', STR_PAD_LEFT );
		}
		$codewords = array_map( 'bindec', str_split( $bits, 8 ) );

		$blocks    = array();
		$ec_blocks = array();
		$offset    = 0;
		for ( $b = 0; $b < $row[1] + $row[3]; $b++ ) {
			$size        = $b < $row[1] ? $row[2] : $row[2] + 1;
			$block       = array_slice( $codewords, $offset, $size );
			$offset     += $size;
			$blocks[]    = $block;
			$ec_blocks[] = ReedSolomon::encode( $block, $row[0] );
		}
		$interleaved = array();
		$max         = $row[2] + ( $row[3] > 0 ? 1 : 0 );
		for ( $i = 0; $i < $max; $i++ ) {
			foreach ( $blocks as $block ) {
				if ( isset( $block[ $i ] ) ) {
					$interleaved[] = $block[ $i ];
				}
			}
		}
		for ( $i = 0; $i < $row[0]; $i++ ) {
			foreach ( $ec_blocks as $block ) {
				$interleaved[] = $block[ $i ];
			}
		}
		return QrMatrix::build( $version, $ec, $interleaved, self::ALIGN[ $version - 1 ] );
	}
}
