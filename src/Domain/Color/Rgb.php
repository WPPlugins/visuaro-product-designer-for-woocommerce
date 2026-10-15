<?php
/**
 * sRGB color value object.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Color;

defined( 'ABSPATH' ) || exit;

final class Rgb {

	/**
	 * @readonly
	 */
	public int $r;
	/**
	 * @readonly
	 */
	public int $g;
	/**
	 * @readonly
	 */
	public int $b;
	public float $alpha = 1.0;
	public function __construct( int $r, int $g, int $b, float $alpha = 1.0 ) {
		$this->r     = $r;
		$this->g     = $g;
		$this->b     = $b;
		$this->alpha = $alpha;
	}

	public static function fromHex( string $hex ): ?self {
		$hex = ltrim( trim( $hex ), '#' );
		if ( 3 === strlen( $hex ) || 4 === strlen( $hex ) ) {
			$hex = preg_replace( '/(.)/', '$1$1', $hex ) ?? $hex;
		}
		if ( ! preg_match( '/^[0-9a-fA-F]{6}([0-9a-fA-F]{2})?$/', $hex ) ) {
			return null;
		}
		$alpha = 8 === strlen( $hex ) ? hexdec( (string) substr( $hex, 6, 2 ) ) / 255 : 1.0;
		return new self( (int) hexdec( substr( $hex, 0, 2 ) ), (int) hexdec( (string) substr( $hex, 2, 2 ) ), (int) hexdec( (string) substr( $hex, 4, 2 ) ), $alpha );
	}

	public function toHex(): string {
		return sprintf( '#%02x%02x%02x', $this->r, $this->g, $this->b );
	}

	/**
	 * Naive device CMYK (no ICC). Used for coverage estimates and PDF fills when
	 * no profile is configured; a real ICC transform replaces this via the color manager.
	 */
	public function toCmyk(): Cmyk {
		$r = $this->r / 255;
		$g = $this->g / 255;
		$b = $this->b / 255;
		$k = 1 - max( $r, $g, $b );
		if ( $k >= 1.0 ) {
			return new Cmyk( 0.0, 0.0, 0.0, 1.0 );
		}
		return new Cmyk( ( 1 - $r - $k ) / ( 1 - $k ), ( 1 - $g - $k ) / ( 1 - $k ), ( 1 - $b - $k ) / ( 1 - $k ), $k );
	}

	public function toLab(): Lab {
		$lin = static function ( int $c ): float {
			$v = $c / 255;
			return $v <= 0.04045 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
		};
		$r   = $lin( $this->r );
		$g   = $lin( $this->g );
		$b   = $lin( $this->b );
		$x   = ( $r * 0.4124564 + $g * 0.3575761 + $b * 0.1804375 ) / 0.95047;
		$y   = ( $r * 0.2126729 + $g * 0.7151522 + $b * 0.0721750 ) / 1.0;
		$z   = ( $r * 0.0193339 + $g * 0.1191920 + $b * 0.9503041 ) / 1.08883;
		$f   = static fn( float $t ): float => $t > 0.008856 ? $t ** ( 1 / 3 ) : ( 7.787 * $t ) + ( 16 / 116 );
		return new Lab( 116 * $f( $y ) - 16, 500 * ( $f( $x ) - $f( $y ) ), 200 * ( $f( $y ) - $f( $z ) ) );
	}

	/** Relative luminance per WCAG. */
	public function luminance(): float {
		$lin = static function ( int $c ): float {
			$v = $c / 255;
			return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
		};
		return 0.2126 * $lin( $this->r ) + 0.7152 * $lin( $this->g ) + 0.0722 * $lin( $this->b );
	}

	public function contrastRatio( Rgb $other ): float {
		$a = $this->luminance() + 0.05;
		$b = $other->luminance() + 0.05;
		return $a > $b ? $a / $b : $b / $a;
	}
}
