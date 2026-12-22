<?php
/**
 * Axis aligned bounds of a transformed layer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Transform;

defined( 'ABSPATH' ) || exit;

/**
 * Layers store x, y (top left), width, height, rotation (degrees, around the
 * center) and optional scaleX / scaleY. This helper returns the world space
 * bounding box used by preflight, snapping and export clipping.
 */
final class LayerBounds {

	/**
	 * @param array<string, mixed> $layer Layer.
	 * @return array{x: float, y: float, w: float, h: float, cx: float, cy: float}
	 */
	public static function of( array $layer ): array {
		$x        = (float) ( $layer['x'] ?? 0 );
		$y        = (float) ( $layer['y'] ?? 0 );
		// A negative scale mirrors the layer; its size stays positive.
		$w        = (float) ( $layer['width'] ?? 0 ) * abs( (float) ( $layer['scaleX'] ?? 1 ) );
		$h        = (float) ( $layer['height'] ?? 0 ) * abs( (float) ( $layer['scaleY'] ?? 1 ) );
		$rotation = deg2rad( (float) ( $layer['rotation'] ?? 0 ) );
		$cx       = $x + $w / 2;
		$cy       = $y + $h / 2;
		if ( 0.0 === $rotation ) {
			return array(
				'x'  => $x,
				'y'  => $y,
				'w'  => $w,
				'h'  => $h,
				'cx' => $cx,
				'cy' => $cy,
			);
		}
		$cos = abs( cos( $rotation ) );
		$sin = abs( sin( $rotation ) );
		$bw  = $w * $cos + $h * $sin;
		$bh  = $w * $sin + $h * $cos;
		return array(
			'x'  => $cx - $bw / 2,
			'y'  => $cy - $bh / 2,
			'w'  => $bw,
			'h'  => $bh,
			'cx' => $cx,
			'cy' => $cy,
		);
	}

	/**
	 * Whether bounds A are fully inside bounds B (with tolerance in points).
	 *
	 * @param array{x: float, y: float, w: float, h: float} $inner Inner.
	 * @param array{x: float, y: float, w: float, h: float} $outer Outer.
	 */
	public static function inside( array $inner, array $outer, float $tolerance = 0.01 ): bool {
		return $inner['x'] >= $outer['x'] - $tolerance
			&& $inner['y'] >= $outer['y'] - $tolerance
			&& $inner['x'] + $inner['w'] <= $outer['x'] + $outer['w'] + $tolerance
			&& $inner['y'] + $inner['h'] <= $outer['y'] + $outer['h'] + $tolerance;
	}

	/**
	 * @param array{x: float, y: float, w: float, h: float} $a A.
	 * @param array{x: float, y: float, w: float, h: float} $b B.
	 */
	public static function intersects( array $a, array $b ): bool {
		return $a['x'] < $b['x'] + $b['w'] && $a['x'] + $a['w'] > $b['x'] && $a['y'] < $b['y'] + $b['h'] && $a['y'] + $a['h'] > $b['y'];
	}
}
