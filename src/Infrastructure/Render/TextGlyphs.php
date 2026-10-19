<?php
/**
 * Glyph placement for text layers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

use Visuaro\ProductDesigner\Infrastructure\Font\TtfParser;

defined( 'ABSPATH' ) || exit;

/**
 * Places every character of a text layer in the layer's local space with the
 * editor's rules (TextEngine.ts): wrapped and auto fitted lines on the
 * alphabetic baseline at 0.8 em plus half the extra line height, letter
 * spacing after each character, underline bars at 0.08 em below the baseline,
 * or the arc layout for curved text. Rasterisers, SVG and the outliner draw
 * from this list so they all agree with the PDF.
 */
final class TextGlyphs {

	/**
	 * @param array<string, mixed> $layer Text layer (fields go through TextLayout::fieldAsText first).
	 * @return array{glyphs: list<array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}}>, rules: list<array{0: float, 1: float, 2: float, 3: float}>, fontSize: float, curved: bool}
	 */
	public static function place( array $layer, ?TtfParser $parser ): array {
		if ( CurvedText::applies( $layer ) ) {
			$size = (float) ( $layer['fontSize'] ?? 24 );
			return array(
				'glyphs'   => CurvedText::glyphs( $layer, static fn( string $ch ): float => FontMetrics::advance( $parser, $ch ) / 1000 * $size, FontMetrics::middle( $parser ) ),
				'rules'    => array(),
				'fontSize' => $size,
				'curved'   => true,
			);
		}
		$layout  = TextLayout::layout( $layer, FontMetrics::measurer( $parser, $layer ) );
		$size    = $layout['fontSize'];
		$lh      = $layout['lineHeight'];
		$spacing = (float) ( $layer['letterSpacing'] ?? 0 );
		$y       = $size * FontMetrics::ASCENT + ( $lh - $size ) / 2;
		$glyphs  = array();
		$rules   = array();
		foreach ( $layout['lines'] as $line ) {
			$width = FontMetrics::width( $parser, $line, $size, $spacing );
			$x     = TextLayout::alignOffset( (string) ( $layer['align'] ?? 'left' ), $width, (float) ( $layer['width'] ?? 0 ) );
			$pen   = $x;
			foreach ( FontMetrics::chars( $line ) as $char ) {
				$advance  = FontMetrics::advance( $parser, $char ) / 1000 * $size;
				$glyphs[] = array(
					'char'    => $char,
					'advance' => $advance,
					'angle'   => 0.0,
					'matrix'  => array( 1.0, 0.0, 0.0, 1.0, $pen, $y ),
				);
				$pen     += $advance + $spacing;
			}
			if ( ! empty( $layer['underline'] ) && '' !== $line ) {
				$rules[] = array( $x, $y + $size * 0.08, $width, max( 1.0, $size / 14 ) );
			}
			$y += $lh;
		}
		return array(
			'glyphs'   => $glyphs,
			'rules'    => $rules,
			'fontSize' => $size,
			'curved'   => false,
		);
	}

	/**
	 * How far the placed text reaches past the layer box on each axis, in
	 * points (the larger side), so rasterisers can pad evenly and keep the
	 * layer centre. Canvas text is never clipped to its box.
	 *
	 * @param array{glyphs: list<array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}}>, rules: list<array{0: float, 1: float, 2: float, 3: float}>, fontSize: float, curved: bool} $placed Placement.
	 * @return array{0: float, 1: float}
	 */
	public static function overflow( array $placed, float $width, float $height, float $outline = 0.0 ): array {
		$bounds = CurvedText::bounds( $placed['glyphs'], $placed['fontSize'] );
		if ( null === $bounds ) {
			return array( 0.0, 0.0 );
		}
		foreach ( $placed['rules'] as list( $x, $y, $w, $h ) ) {
			$bounds = array( min( $bounds[0], $x ), min( $bounds[1], $y ), max( $bounds[2], $x + $w ), max( $bounds[3], $y + $h ) );
		}
		$pad_x = max( 0.0, -$bounds[0] + $outline, $bounds[2] + $outline - $width );
		$pad_y = max( 0.0, -$bounds[1] + $outline, $bounds[3] + $outline - $height );
		return array( $pad_x, $pad_y );
	}
}
