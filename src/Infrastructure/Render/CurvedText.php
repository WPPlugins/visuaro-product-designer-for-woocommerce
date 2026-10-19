<?php
/**
 * Text along an arc, laid out like the editor.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Same geometry as drawCurvedText() in the editor (engine/text/TextEngine.ts):
 * curve is the total sweep in degrees, positive bends downward (an arch with
 * the circle centre below the text), negative bends upward. The radius is the
 * run length (each character's advance plus letter spacing) divided by the
 * sweep, every character is centred on its arc position and sits on the em
 * box middle, and whitespace runs collapse to one space.
 */
final class CurvedText {

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	public static function applies( array $layer ): bool {
		return 'text' === ( $layer['type'] ?? 'text' ) && abs( (float) ( $layer['curve'] ?? 0 ) ) > 0.0;
	}

	/**
	 * The string the editor draws on the arc.
	 *
	 * @param array<string, mixed> $layer Layer.
	 */
	public static function text( array $layer ): string {
		$text = (string) ( $layer['text'] ?? '' );
		if ( ! empty( $layer['uppercase'] ) ) {
			$text = mb_strtoupper( $text );
		}
		return (string) preg_replace( '/\s+/u', ' ', $text );
	}

	/**
	 * Placement of every character.
	 *
	 * Each matrix [a, b, c, d, e, f] maps glyph space (x right, y down, origin
	 * on the alphabetic baseline at the start of the glyph, in points) to the
	 * layer's local space.
	 *
	 * @param array<string, mixed>   $layer   Text layer.
	 * @param callable(string):float $advance Advance of one character in points, without letter spacing.
	 * @param float                  $middle  Em fraction from the baseline up to the em box middle.
	 * @return list<array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}}>
	 */
	public static function glyphs( array $layer, callable $advance, float $middle = 0.3 ): array {
		$size    = (float) ( $layer['fontSize'] ?? 24 );
		$spacing = (float) ( $layer['letterSpacing'] ?? 0 );
		$sweep   = deg2rad( max( -360.0, min( 360.0, (float) ( $layer['curve'] ?? 0 ) ) ) );
		$chars   = FontMetrics::chars( self::text( $layer ) );
		$widths  = array();
		$advs    = array();
		foreach ( $chars as $i => $char ) {
			$advs[ $i ]   = (float) $advance( $char );
			$widths[ $i ] = $advs[ $i ] + $spacing;
		}
		$total  = array_sum( $widths );
		$radius = abs( $sweep ) < 0.001 || $total <= 0 ? 1e9 : $total / abs( $sweep );
		$cx     = (float) ( $layer['width'] ?? 0 ) / 2;
		$cy     = $sweep > 0 ? $size / 2 + $radius : (float) ( $layer['height'] ?? 0 ) - $size / 2 - $radius;
		$angle  = -abs( $sweep ) / 2;
		$drop   = $middle * $size;
		$out    = array();
		foreach ( $chars as $i => $char ) {
			$a = $angle + $widths[ $i ] / ( 2 * $radius );
			if ( $sweep > 0 ) {
				$px  = $cx + $radius * sin( $a );
				$py  = $cy - $radius * cos( $a );
				$rot = $a;
			} else {
				$px  = $cx + $radius * sin( $a );
				$py  = $cy + $radius * cos( $a );
				$rot = -$a;
			}
			$cos   = cos( $rot );
			$sin   = sin( $rot );
			$ox    = -$advs[ $i ] / 2;
			$out[] = array(
				'char'    => $char,
				'advance' => $advs[ $i ],
				'angle'   => $rot,
				'matrix'  => array( $cos, $sin, -$sin, $cos, $px + $cos * $ox - $sin * $drop, $py + $sin * $ox + $cos * $drop ),
			);
			$angle += $widths[ $i ] / $radius;
		}
		return $out;
	}

	/**
	 * Bounds of the placed glyph cells (em box, advance wide) in layer space, so
	 * rasterisers can size their canvas for arcs that leave the layer box.
	 *
	 * @param list<array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}}> $glyphs Glyphs.
	 * @return array{0: float, 1: float, 2: float, 3: float}|null minX, minY, maxX, maxY.
	 */
	public static function bounds( array $glyphs, float $size ): ?array {
		if ( array() === $glyphs ) {
			return null;
		}
		$min_x = INF;
		$min_y = INF;
		$max_x = -INF;
		$max_y = -INF;
		foreach ( $glyphs as $glyph ) {
			$m = $glyph['matrix'];
			foreach ( array( array( 0.0, -FontMetrics::ASCENT * $size ), array( $glyph['advance'], -FontMetrics::ASCENT * $size ), array( 0.0, 0.25 * $size ), array( $glyph['advance'], 0.25 * $size ) ) as list( $x, $y ) ) {
				$px    = $m[0] * $x + $m[2] * $y + $m[4];
				$py    = $m[1] * $x + $m[3] * $y + $m[5];
				$min_x = min( $min_x, $px );
				$min_y = min( $min_y, $py );
				$max_x = max( $max_x, $px );
				$max_y = max( $max_y, $py );
			}
		}
		return array( $min_x, $min_y, $max_x, $max_y );
	}
}
