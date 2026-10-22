<?php
/**
 * Physical unit conversion.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Document geometry is stored in PostScript points (1/72 inch). Every physical
 * conversion goes through here so rounding is consistent between the editor,
 * the preflight engine and the print file writers.
 */
final class Units {

	public const PT_PER_INCH = 72.0;
	public const MM_PER_INCH = 25.4;

	public static function mmToPt( float $mm ): float {
		return $mm / self::MM_PER_INCH * self::PT_PER_INCH;
	}

	public static function ptToMm( float $pt ): float {
		return $pt / self::PT_PER_INCH * self::MM_PER_INCH;
	}

	public static function inchToPt( float $inch ): float {
		return $inch * self::PT_PER_INCH;
	}

	public static function ptToInch( float $pt ): float {
		return $pt / self::PT_PER_INCH;
	}

	/**
	 * Pixels needed to rasterise a length in points at a target DPI.
	 */
	public static function ptToPx( float $pt, float $dpi ): int {
		return (int) round( $pt / self::PT_PER_INCH * $dpi );
	}

	/**
	 * Effective DPI of a source bitmap placed at a physical size.
	 *
	 * @param int   $source_px Source pixel dimension along one axis.
	 * @param float $placed_pt Placed size in points along the same axis.
	 */
	public static function effectiveDpi( int $source_px, float $placed_pt ): float {
		if ( $placed_pt <= 0.0 ) {
			return 0.0;
		}
		return $source_px / self::ptToInch( $placed_pt );
	}

	public static function ptToCm2( float $width_pt, float $height_pt ): float {
		return self::ptToMm( $width_pt ) * self::ptToMm( $height_pt ) / 100.0;
	}

	/** Units the store can show sizes in (Settings, General, Measurement unit). Storage is always millimetres. */
	public const DISPLAY_UNITS = array( 'mm', 'cm', 'in' );

	private const MM_PER_UNIT = array(
		'mm' => 1.0,
		'cm' => 10.0,
		'in' => 25.4,
	);

	/** Enough decimals that a value shown and saved again without changes keeps its millimetres. */
	private const DECIMALS = array(
		'mm' => 2,
		'cm' => 3,
		'in' => 4,
	);

	/** The unit, or millimetres when it is not one of DISPLAY_UNITS. */
	public static function displayUnit( string $unit ): string {
		return in_array( $unit, self::DISPLAY_UNITS, true ) ? $unit : 'mm';
	}

	public static function mmToDisplay( float $mm, string $unit ): float {
		return $mm / self::MM_PER_UNIT[ self::displayUnit( $unit ) ];
	}

	/** Millimetres for a value entered in the unit, rounded to 0.01 mm; 0 for anything that is not a finite number. */
	public static function displayToMm( float $value, string $unit ): float {
		$mm = $value * self::MM_PER_UNIT[ self::displayUnit( $unit ) ];
		return is_finite( $mm ) ? round( $mm, 2 ) : 0.0;
	}

	/** The value in the unit as a plain number string without trailing zeros (7.874, 20, 0.5). */
	public static function formatDisplay( float $mm, string $unit ): string {
		$text = number_format( self::mmToDisplay( $mm, $unit ), self::DECIMALS[ self::displayUnit( $unit ) ], '.', '' );
		return false !== strpos( $text, '.' ) ? rtrim( rtrim( $text, '0' ), '.' ) : $text;
	}

	/**
	 * Step for size inputs. Any precision is allowed: stored sizes can have two
	 * decimals in mm and four in inches, and a fixed step would make the browser
	 * refuse to save a form that shows them. The server validates and clamps.
	 */
	public static function inputStep( string $unit ): string {
		unset( $unit );
		return 'any';
	}
}
