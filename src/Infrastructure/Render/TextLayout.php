<?php
/**
 * Server side text layout.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Breaks a text layer into lines with the same rules as the editor: explicit
 * newlines, then greedy word wrap on the layer width. Width measurement is
 * injected so PDF (font metrics) and GD (imagettfbbox) share the algorithm.
 */
final class TextLayout {

	/**
	 * @param array<string, mixed>   $layer   Text layer.
	 * @param callable(string):float $measure Returns the advance of a string in points at the layer's font size.
	 * @return array{lines: list<string>, lineHeight: float, fontSize: float, totalHeight: float}
	 */
	public static function layout( array $layer, callable $measure ): array {
		$text = (string) ( $layer['text'] ?? '' );
		if ( ! empty( $layer['uppercase'] ) ) {
			$text = mb_strtoupper( $text );
		}
		$font_size   = max( 1.0, (float) ( $layer['fontSize'] ?? 24 ) );
		$line_height = $font_size * (float) ( $layer['lineHeight'] ?? 1.2 );
		$max_width   = max( 1.0, (float) ( $layer['width'] ?? 0 ) );
		$lines       = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $paragraph ) {
			$words   = preg_split( '/(\s+)/u', $paragraph, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY ) ?: array();
			$current = '';
			foreach ( $words as $word ) {
				$candidate = $current . $word;
				if ( '' !== $current && $measure( rtrim( $candidate ) ) > $max_width && '' !== trim( $word ) ) {
					$lines[] = rtrim( $current );
					$current = ltrim( $word );
				} else {
					$current = $candidate;
				}
			}
			$lines[] = rtrim( $current );
		}
		if ( ! empty( $layer['autoFit'] ) ) {
			$widest = 0.0;
			foreach ( $lines as $line ) {
				$widest = max( $widest, $measure( $line ) );
			}
			$height = count( $lines ) * $line_height;
			$scale  = min( 1.0, $max_width / max( 1.0, $widest ), max( 1.0, (float) ( $layer['height'] ?? 0 ) ) / max( 1.0, $height ) );
			if ( $scale < 1.0 ) {
				$font_size   *= $scale;
				$line_height *= $scale;
			}
		}
		return array(
			'lines'       => $lines,
			'lineHeight'  => $line_height,
			'fontSize'    => $font_size,
			'totalHeight' => count( $lines ) * $line_height,
		);
	}

	/**
	 * Horizontal offset of a line inside the layer box for its alignment.
	 */
	public static function alignOffset( string $align, float $line_width, float $box_width ): float {
		switch ( (string) $align ) {
			case 'center':
				return ( $box_width - $line_width ) / 2;
			case 'right':
				return $box_width - $line_width;
			default:
				return 0.0;
		}
	}
}
