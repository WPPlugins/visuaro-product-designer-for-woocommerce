<?php
/**
 * Bar patterns for the supported barcode symbologies.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

use Visuaro\ProductDesigner\Domain\Generator\Code128Encoder;

defined( 'ABSPATH' ) || exit;

/**
 * Encodes a barcode layer as a list of [bar, space] module widths, the format
 * Code128Encoder already returns, so every writer draws bars the same way.
 * EAN-13 and UPC-A take 12/13 or 11/12 digits (a missing check digit is
 * added, a wrong one is corrected), Code 39 takes 0-9, A-Z and - . space $ / + %
 * with a 3:1 wide to narrow ratio. Data a symbology cannot carry falls back to
 * Code 128 so the layer still prints a scannable code.
 */
final class BarcodeBars {

	private const EAN_L = array( '0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011' );
	private const EAN_G = array( '0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111' );
	private const EAN_R = array( '1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100' );
	private const EAN_PARITY = array( 'LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL' );

	/** Code 39 elements, bar first, 1 = wide. */
	private const CODE39 = array(
		'0' => '000110100',
		'1' => '100100001',
		'2' => '001100001',
		'3' => '101100000',
		'4' => '000110001',
		'5' => '100110000',
		'6' => '001110000',
		'7' => '000100101',
		'8' => '100100100',
		'9' => '001100100',
		'A' => '100001001',
		'B' => '001001001',
		'C' => '101001000',
		'D' => '000011001',
		'E' => '100011000',
		'F' => '001011000',
		'G' => '000001101',
		'H' => '100001100',
		'I' => '001001100',
		'J' => '000011100',
		'K' => '100000011',
		'L' => '001000011',
		'M' => '101000010',
		'N' => '000010011',
		'O' => '100010010',
		'P' => '001010010',
		'Q' => '000000111',
		'R' => '100000110',
		'S' => '001000110',
		'T' => '000010110',
		'U' => '110000001',
		'V' => '011000001',
		'W' => '111000000',
		'X' => '010010001',
		'Y' => '110010000',
		'Z' => '011010000',
		'-' => '010000101',
		'.' => '110000100',
		' ' => '011000100',
		'$' => '010101000',
		'/' => '010100010',
		'+' => '010001010',
		'%' => '000101010',
		'*' => '010010100',
	);

	/**
	 * @param array<string, mixed> $layer Barcode layer.
	 * @return list<array{0: int, 1: int}>|null
	 */
	public static function forLayer( array $layer ): ?array {
		return self::encode( (string) ( $layer['symbology'] ?? 'code128' ), (string) ( $layer['data'] ?? '' ) );
	}

	/**
	 * @return list<array{0: int, 1: int}>|null [bar, space] module widths.
	 */
	public static function encode( string $symbology, string $data ): ?array {
		$bars = null;
		switch ( strtolower( $symbology ) ) {
			case 'ean13':
				$bars = self::ean13( $data );
				break;
			case 'upca':
				$bars = self::upca( $data );
				break;
			case 'code39':
				$bars = self::code39( $data );
				break;
		}
		return $bars ?? Code128Encoder::encode( $data );
	}

	/** EAN-13 check digit for the first 12 digits. */
	public static function eanCheckDigit( string $digits12 ): int {
		$sum = 0;
		for ( $i = 0; $i < 12; $i++ ) {
			$sum += (int) $digits12[ $i ] * ( 0 === $i % 2 ? 1 : 3 );
		}
		return ( 10 - $sum % 10 ) % 10;
	}

	/**
	 * @return list<array{0: int, 1: int}>|null
	 */
	public static function ean13( string $data ): ?array {
		$digits = (string) preg_replace( '/\s+/', '', $data );
		if ( ! preg_match( '/^\d{12,13}$/', $digits ) ) {
			return null;
		}
		$digits = substr( $digits, 0, 12 ) . self::eanCheckDigit( $digits );
		$parity = self::EAN_PARITY[ (int) $digits[0] ];
		$bits   = '101';
		for ( $i = 1; $i <= 6; $i++ ) {
			$bits .= 'L' === $parity[ $i - 1 ] ? self::EAN_L[ (int) $digits[ $i ] ] : self::EAN_G[ (int) $digits[ $i ] ];
		}
		$bits .= '01010';
		for ( $i = 7; $i <= 12; $i++ ) {
			$bits .= self::EAN_R[ (int) $digits[ $i ] ];
		}
		return self::runs( $bits . '101' );
	}

	/**
	 * UPC-A is EAN-13 with a leading zero.
	 *
	 * @return list<array{0: int, 1: int}>|null
	 */
	public static function upca( string $data ): ?array {
		$digits = (string) preg_replace( '/\s+/', '', $data );
		if ( ! preg_match( '/^\d{11,12}$/', $digits ) ) {
			return null;
		}
		return self::ean13( '0' . substr( $digits, 0, 11 ) );
	}

	/**
	 * @return list<array{0: int, 1: int}>|null
	 */
	public static function code39( string $data ): ?array {
		$text = strtoupper( trim( $data, " *\t\n\r" ) );
		if ( '' === $text || strlen( $text ) > 80 || false !== strpos( $text, '*' ) ) {
			return null;
		}
		$out = array();
		foreach ( str_split( '*' . $text . '*' ) as $char ) {
			if ( ! isset( self::CODE39[ $char ] ) ) {
				return null;
			}
			$pattern = self::CODE39[ $char ];
			for ( $e = 0; $e < 9; $e += 2 ) {
				$bar   = '1' === $pattern[ $e ] ? 3 : 1;
				$space = 8 === $e ? 1 : ( '1' === $pattern[ $e + 1 ] ? 3 : 1 );
				$out[] = array( $bar, $space );
			}
		}
		$last            = count( $out ) - 1;
		$out[ $last ][1] = 0;
		return $out;
	}

	/**
	 * Module string (1 = bar) to [bar, space] runs; the string starts with a bar.
	 *
	 * @return list<array{0: int, 1: int}>
	 */
	private static function runs( string $bits ): array {
		$out = array();
		preg_match_all( '/(1+)(0*)/', $bits, $m, PREG_SET_ORDER );
		foreach ( $m as $run ) {
			$out[] = array( strlen( $run[1] ), strlen( $run[2] ) );
		}
		return $out;
	}
}
