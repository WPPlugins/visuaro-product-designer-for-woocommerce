<?php
/**
 * Code 128 barcode encoder (subset B with C compression for digit runs).
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Generator;

defined( 'ABSPATH' ) || exit;

final class Code128Encoder {

	/** @var list<string> Bar widths per symbol value 0..106. */
	private const PATTERNS = array(
		'212222',
		'222122',
		'222221',
		'121223',
		'121322',
		'131222',
		'122213',
		'122312',
		'132212',
		'221213',
		'221312',
		'231212',
		'112232',
		'122132',
		'122231',
		'113222',
		'123122',
		'123221',
		'223211',
		'221132',
		'221231',
		'213212',
		'223112',
		'312131',
		'311222',
		'321122',
		'321221',
		'312212',
		'322112',
		'322211',
		'212123',
		'212321',
		'232121',
		'111323',
		'131123',
		'131321',
		'112313',
		'132113',
		'132311',
		'211313',
		'231113',
		'231311',
		'112133',
		'112331',
		'132131',
		'113123',
		'113321',
		'133121',
		'313121',
		'211331',
		'231131',
		'213113',
		'213311',
		'213131',
		'311123',
		'311321',
		'331121',
		'312113',
		'312311',
		'332111',
		'314111',
		'221411',
		'431111',
		'111224',
		'111422',
		'121124',
		'121421',
		'141122',
		'141221',
		'112214',
		'112412',
		'122114',
		'122411',
		'142112',
		'142211',
		'241211',
		'221114',
		'413111',
		'241112',
		'134111',
		'111242',
		'121142',
		'121241',
		'114212',
		'124112',
		'124211',
		'411212',
		'421112',
		'421211',
		'212141',
		'214121',
		'412121',
		'111143',
		'111341',
		'131141',
		'114113',
		'114311',
		'411113',
		'411311',
		'113141',
		'114131',
		'311141',
		'411131',
		'211412',
		'211214',
		'211232',
		'2331112',
	);

	/**
	 * @return list<array{0:int,1:int}>|null List of [barWidth, spaceWidth] module pairs, or null when unsupported characters are present.
	 */
	public static function encode( string $text ): ?array {
		if ( '' === $text || strlen( $text ) > 80 || preg_match( '/[^\x20-\x7E]/', $text ) ) {
			return null;
		}
		$values = array( 104 );
		$i      = 0;
		$len    = strlen( $text );
		$mode_c = false;
		while ( $i < $len ) {
			$digits = 0;
			while ( $i + $digits < $len && ctype_digit( $text[ $i + $digits ] ) ) {
				++$digits;
			}
			if ( $digits >= 4 ) {
				if ( ! $mode_c ) {
					$values[] = 99;
					$mode_c   = true;
				}
				$pairs = intdiv( $digits, 2 );
				for ( $p = 0; $p < $pairs; $p++ ) {
					$values[] = (int) substr( $text, $i, 2 );
					$i       += 2;
				}
				continue;
			}
			if ( $mode_c ) {
				$values[] = 100;
				$mode_c   = false;
			}
			$values[] = ord( $text[ $i ] ) - 32;
			++$i;
		}
		$sum = $values[0];
		for ( $k = 1; $k < count( $values ); $k++ ) {
			$sum += $values[ $k ] * $k;
		}
		$values[] = $sum % 103;
		$values[] = 106;
		$bars     = array();
		foreach ( $values as $value ) {
			$pattern = self::PATTERNS[ $value ];
			$digits  = str_split( $pattern );
			for ( $d = 0; $d < count( $digits ); $d += 2 ) {
				$bars[] = array( (int) $digits[ $d ], (int) ( $digits[ $d + 1 ] ?? 0 ) );
			}
		}
		return $bars;
	}
}
