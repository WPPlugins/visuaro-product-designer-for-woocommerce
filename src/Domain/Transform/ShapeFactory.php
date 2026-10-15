<?php
/**
 * Shape layer to path conversion.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Transform;

defined( 'ABSPATH' ) || exit;

/**
 * Produces SVG path data in the layer's local box (0,0)-(w,h) for every
 * shape kind, so all writers (PDF, SVG, raster) share one geometry source.
 * The editor has an identical TypeScript implementation.
 */
final class ShapeFactory {

	/**
	 * @param array<string, mixed> $layer Shape layer.
	 */
	public static function pathFor( array $layer ): string {
		$w = max( 0.0, (float) ( $layer['width'] ?? 0 ) );
		$h = max( 0.0, (float) ( $layer['height'] ?? 0 ) );
		switch ( (string) ( $layer['shape'] ?? 'rect' ) ) {
			case 'ellipse':
				return self::ellipse( $w, $h );
			case 'triangle':
				return sprintf( 'M%s 0 L%s %s L0 %s Z', self::n( $w / 2 ), self::n( $w ), self::n( $h ), self::n( $h ) );
			case 'polygon':
				return self::polygon( $w, $h, max( 3, (int) ( $layer['sides'] ?? 5 ) ) );
			case 'star':
				return self::star( $w, $h, max( 3, (int) ( $layer['sides'] ?? 5 ) ), (float) ( $layer['innerRadius'] ?? 0.5 ) );
			case 'line':
				return sprintf( 'M0 %s L%s %s', self::n( $h / 2 ), self::n( $w ), self::n( $h / 2 ) );
			case 'arrow':
				return self::arrow( $w, $h );
			case 'heart':
				return self::heart( $w, $h );
			default:
				return self::rect( $w, $h, (float) ( $layer['cornerRadius'] ?? 0 ) );
		}
	}

	public static function rect( float $w, float $h, float $r ): string {
		$r = min( $r, $w / 2, $h / 2 );
		if ( $r <= 0 ) {
			return sprintf( 'M0 0 L%s 0 L%s %s L0 %s Z', self::n( $w ), self::n( $w ), self::n( $h ), self::n( $h ) );
		}
		$k = 0.552284749831 * $r;
		return implode(
			' ',
			array(
				sprintf( 'M%s 0', self::n( $r ) ),
				sprintf( 'L%s 0', self::n( $w - $r ) ),
				sprintf( 'C%s 0 %s %s %s %s', self::n( $w - $r + $k ), self::n( $w ), self::n( $r - $k ), self::n( $w ), self::n( $r ) ),
				sprintf( 'L%s %s', self::n( $w ), self::n( $h - $r ) ),
				sprintf( 'C%s %s %s %s %s %s', self::n( $w ), self::n( $h - $r + $k ), self::n( $w - $r + $k ), self::n( $h ), self::n( $w - $r ), self::n( $h ) ),
				sprintf( 'L%s %s', self::n( $r ), self::n( $h ) ),
				sprintf( 'C%s %s 0 %s 0 %s', self::n( $r - $k ), self::n( $h ), self::n( $h - $r + $k ), self::n( $h - $r ) ),
				sprintf( 'L0 %s', self::n( $r ) ),
				sprintf( 'C0 %s %s 0 %s 0 Z', self::n( $r - $k ), self::n( $r - $k ), self::n( $r ) ),
			)
		);
	}

	public static function ellipse( float $w, float $h ): string {
		$rx = $w / 2;
		$ry = $h / 2;
		$kx = 0.552284749831 * $rx;
		$ky = 0.552284749831 * $ry;
		$cx = $rx;
		$cy = $ry;
		return implode(
			' ',
			array(
				sprintf( 'M%s %s', self::n( $cx ), self::n( 0 ) ),
				sprintf( 'C%s 0 %s %s %s %s', self::n( $cx + $kx ), self::n( $w ), self::n( $cy - $ky ), self::n( $w ), self::n( $cy ) ),
				sprintf( 'C%s %s %s %s %s %s', self::n( $w ), self::n( $cy + $ky ), self::n( $cx + $kx ), self::n( $h ), self::n( $cx ), self::n( $h ) ),
				sprintf( 'C%s %s 0 %s 0 %s', self::n( $cx - $kx ), self::n( $h ), self::n( $cy + $ky ), self::n( $cy ) ),
				sprintf( 'C0 %s %s 0 %s 0 Z', self::n( $cy - $ky ), self::n( $cx - $kx ), self::n( $cx ) ),
			)
		);
	}

	public static function polygon( float $w, float $h, int $sides ): string {
		$points = array();
		for ( $i = 0; $i < $sides; $i++ ) {
			$angle    = -M_PI / 2 + $i * 2 * M_PI / $sides;
			$points[] = self::n( $w / 2 + $w / 2 * cos( $angle ) ) . ' ' . self::n( $h / 2 + $h / 2 * sin( $angle ) );
		}
		return 'M' . implode( ' L', $points ) . ' Z';
	}

	public static function star( float $w, float $h, int $points_count, float $inner ): string {
		$inner  = max( 0.05, min( 0.95, $inner ) );
		$points = array();
		for ( $i = 0; $i < $points_count * 2; $i++ ) {
			$angle    = -M_PI / 2 + $i * M_PI / $points_count;
			$scale    = 0 === $i % 2 ? 1.0 : $inner;
			$points[] = self::n( $w / 2 + $w / 2 * $scale * cos( $angle ) ) . ' ' . self::n( $h / 2 + $h / 2 * $scale * sin( $angle ) );
		}
		return 'M' . implode( ' L', $points ) . ' Z';
	}

	public static function arrow( float $w, float $h ): string {
		$shaft = $h * 0.3;
		$head  = min( $w * 0.4, $h );
		return sprintf(
			'M0 %s L%s %s L%s 0 L%s %s L%s %s L%s %s L0 %s Z',
			self::n( $h / 2 - $shaft / 2 ),
			self::n( $w - $head ),
			self::n( $h / 2 - $shaft / 2 ),
			self::n( $w - $head ),
			self::n( $w ),
			self::n( $h / 2 ),
			self::n( $w - $head ),
			self::n( $h ),
			self::n( $w - $head ),
			self::n( $h / 2 + $shaft / 2 ),
			self::n( $h / 2 + $shaft / 2 )
		);
	}

	public static function heart( float $w, float $h ): string {
		$sx = $w / 100;
		$sy = $h / 100;
		$p  = static fn( float $x, float $y ): string => self::n( $x * $sx ) . ' ' . self::n( $y * $sy );
		return sprintf(
			'M%s C%s %s %s C%s %s %s C%s %s %s C%s %s %s C%s %s %s C%s %s %s Z',
			$p( 50, 92 ),
			$p( 20, 70 ),
			$p( 0, 52 ),
			$p( 0, 30 ),
			$p( 0, 12 ),
			$p( 12, 0 ),
			$p( 27, 0 ),
			$p( 38, 0 ),
			$p( 47, 7 ),
			$p( 50, 16 ),
			$p( 53, 7 ),
			$p( 62, 0 ),
			$p( 73, 0 ),
			$p( 88, 0 ),
			$p( 100, 12 ),
			$p( 100, 30 ),
			$p( 100, 52 ),
			$p( 80, 70 ),
			$p( 50, 92 )
		);
	}

	private static function n( float $v ): string {
		return rtrim( rtrim( number_format( $v, 3, '.', '' ), '0' ), '.' ) ?: '0';
	}
}
