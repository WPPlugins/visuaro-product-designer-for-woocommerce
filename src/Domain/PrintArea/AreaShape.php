<?php
/**
 * Print area outline as path data, shared by every writer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\PrintArea;

use Visuaro\ProductDesigner\Domain\Transform\PathData;
use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * Areas are rectangles, ellipses or an arbitrary closed path stored in
 * millimetres relative to the area's top left corner. This class returns the
 * outline in points (document units) with an optional outset for bleed, so
 * the canvas, PDF, SVG and raster writers clip identically.
 */
final class AreaShape {

	/** True when the writer can use a plain rectangle. */
	public static function isRect( PrintArea $area ): bool {
		return 'ellipse' !== $area->shape && ( 'path' !== $area->shape || null === $area->path || '' === trim( $area->path ) );
	}

	/**
	 * Outline in points. Returns null for plain rectangles.
	 *
	 * @param float $outset Extra distance in points (bleed) added around the shape.
	 */
	public static function pathPt( PrintArea $area, float $outset = 0.0 ): ?string {
		$w = $area->widthPt();
		$h = $area->heightPt();
		if ( 'ellipse' === $area->shape ) {
			return self::ellipse( $w / 2, $h / 2, $w / 2 + $outset, $h / 2 + $outset );
		}
		if ( self::isRect( $area ) ) {
			return null;
		}
		$scale  = Units::mmToPt( 1.0 );
		$parsed = PathData::parse( (string) $area->path );
		$out    = array();
		foreach ( $parsed->segments() as list( $cmd, $values ) ) {
			$nums = array();
			foreach ( $values as $v ) {
				$nums[] = self::n( (float) $v * $scale );
			}
			$out[] = 'Z' === $cmd ? 'Z' : $cmd . implode( ' ', $nums );
		}
		$d = implode( ' ', $out );
		return $outset > 0 ? self::grow( $d, $outset, $w, $h ) : $d;
	}

	/**
	 * Flattened polygons in points, for raster masks and DXF style output.
	 *
	 * @return list<list<array{0: float, 1: float}>>
	 */
	public static function polygonsPt( PrintArea $area, float $outset = 0.0 ): array {
		$d = self::pathPt( $area, $outset );
		if ( null === $d ) {
			$w = $area->widthPt() + $outset;
			$h = $area->heightPt() + $outset;
			return array( array( array( -$outset, -$outset ), array( $w, -$outset ), array( $w, $h ), array( -$outset, $h ) ) );
		}
		return PathData::parse( $d )->flatten( 16 );
	}

	/** Cheap outset for bleed: scale the path about its centre. Fine for the few millimetres bleed needs. */
	private static function grow( string $d, float $outset, float $w, float $h ): string {
		$sx  = ( $w + 2 * $outset ) / max( 0.001, $w );
		$sy  = ( $h + 2 * $outset ) / max( 0.001, $h );
		$out = array();
		foreach ( PathData::parse( $d )->segments() as list( $cmd, $values ) ) {
			$nums = array();
			foreach ( array_values( $values ) as $i => $v ) {
				$nums[] = self::n( 0 === $i % 2 ? ( (float) $v - $w / 2 ) * $sx + $w / 2 : ( (float) $v - $h / 2 ) * $sy + $h / 2 );
			}
			$out[] = 'Z' === $cmd ? 'Z' : $cmd . implode( ' ', $nums );
		}
		return implode( ' ', $out );
	}

	public static function ellipse( float $cx, float $cy, float $rx, float $ry ): string {
		$k = 0.552284749831;
		return sprintf(
			'M%s %s C%s %s %s %s %s %s C%s %s %s %s %s %s C%s %s %s %s %s %s C%s %s %s %s %s %s Z',
			self::n( $cx + $rx ),
			self::n( $cy ),
			self::n( $cx + $rx ),
			self::n( $cy + $ry * $k ),
			self::n( $cx + $rx * $k ),
			self::n( $cy + $ry ),
			self::n( $cx ),
			self::n( $cy + $ry ),
			self::n( $cx - $rx * $k ),
			self::n( $cy + $ry ),
			self::n( $cx - $rx ),
			self::n( $cy + $ry * $k ),
			self::n( $cx - $rx ),
			self::n( $cy ),
			self::n( $cx - $rx ),
			self::n( $cy - $ry * $k ),
			self::n( $cx - $rx * $k ),
			self::n( $cy - $ry ),
			self::n( $cx ),
			self::n( $cy - $ry ),
			self::n( $cx + $rx * $k ),
			self::n( $cy - $ry ),
			self::n( $cx + $rx ),
			self::n( $cy - $ry * $k ),
			self::n( $cx + $rx ),
			self::n( $cy )
		);
	}

	private static function n( float $v ): string {
		return rtrim( rtrim( number_format( $v, 3, '.', '' ), '0' ), '.' ) ?: '0';
	}
}
