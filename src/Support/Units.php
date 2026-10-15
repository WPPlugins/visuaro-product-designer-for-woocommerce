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
}
