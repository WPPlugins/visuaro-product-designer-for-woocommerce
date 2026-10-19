<?php
/**
 * Font metrics shared by the print writers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

use Visuaro\ProductDesigner\Infrastructure\Font\TtfParser;

defined( 'ABSPATH' ) || exit;

/**
 * Parses each server font once per request and measures text with the font's
 * own advance widths, so PDF, PNG, SVG and the outliner wrap, align and space
 * text identically. Also decides when a face has to be synthesised (bold or
 * slanted), the way browsers do when a family has no matching face.
 */
final class FontMetrics {

	/** Horizontal skew browsers use for a synthetic oblique (tan of about 14 degrees). */
	public const OBLIQUE_SKEW = 0.25;

	/** Em fraction from the alphabetic baseline to the em box top used for straight text. */
	public const ASCENT = 0.8;

	/** @var array<string, TtfParser|null> */
	private static array $cache = array();

	/** Parsed font for a path, cached; null when the file is missing or not a TrueType/OpenType font. */
	public static function parser( ?string $path ): ?TtfParser {
		if ( null === $path || '' === $path ) {
			return null;
		}
		if ( array_key_exists( $path, self::$cache ) ) {
			return self::$cache[ $path ];
		}
		if ( count( self::$cache ) > 24 ) {
			self::$cache = array();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data                 = is_readable( $path ) ? (string) file_get_contents( $path ) : '';
		self::$cache[ $path ] = '' !== $data ? TtfParser::parse( $data ) : null;
		return self::$cache[ $path ];
	}

	/** Advance of one character in 1/1000 em (556, the Helvetica average, when there is no font). */
	public static function advance( ?TtfParser $parser, string $char ): float {
		if ( null === $parser ) {
			return 556.0;
		}
		$gid = $parser->glyphId( (int) mb_ord( $char, 'UTF-8' ) );
		if ( 0 === $gid && ' ' !== $char ) {
			$gid = $parser->glyphId( 0x3F );
		}
		return (float) $parser->width( $gid );
	}

	/**
	 * Width of a string in points at $size, letter spacing between characters,
	 * the same measure the editor uses for wrapping.
	 */
	public static function width( ?TtfParser $parser, string $text, float $size, float $spacing = 0.0 ): float {
		$chars = self::chars( $text );
		$sum   = 0.0;
		foreach ( $chars as $char ) {
			$sum += self::advance( $parser, $char );
		}
		return $sum / 1000 * $size + max( 0, count( $chars ) - 1 ) * $spacing;
	}

	/**
	 * Measure callback for TextLayout::layout().
	 *
	 * @param array<string, mixed> $layer Text layer.
	 * @return callable(string): float
	 */
	public static function measurer( ?TtfParser $parser, array $layer ): callable {
		$size    = (float) ( $layer['fontSize'] ?? 24 );
		$spacing = (float) ( $layer['letterSpacing'] ?? 0 );
		return static fn( string $s ): float => self::width( $parser, $s, $size, $spacing );
	}

	/**
	 * Distance in em from the alphabetic baseline up to the middle of the em box,
	 * which is where the canvas "middle" baseline used by curved text sits.
	 */
	public static function middle( ?TtfParser $parser ): float {
		if ( null === $parser || $parser->unitsPerEm <= 0 ) {
			return 0.3;
		}
		return ( $parser->ascent + $parser->descent ) / 2 / $parser->unitsPerEm;
	}

	/**
	 * Synthetic styling needed because the resolved face is lighter or upright.
	 *
	 * @return array{bold: bool, italic: bool}
	 */
	public static function synthesis( ?TtfParser $parser, int $weight, string $style ): array {
		if ( null === $parser ) {
			return array(
				'bold'   => false,
				'italic' => false,
			);
		}
		return array(
			'bold'   => $weight >= 600 && $parser->weightClass < 600,
			'italic' => 'normal' !== $style && '' !== $style && ! $parser->italic,
		);
	}

	/** Extra outline width used for synthetic bold (Skia's fake bold: 1/24 em at 9 pt down to 1/32 em from 36 pt). */
	public static function boldStroke( float $size ): float {
		$t = max( 0.0, min( 1.0, ( $size - 9 ) / 27 ) );
		return $size * ( 1 / 24 + ( 1 / 32 - 1 / 24 ) * $t );
	}

	/**
	 * Characters of a string (code points).
	 *
	 * @return list<string>
	 */
	public static function chars( string $text ): array {
		return preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
	}
}
