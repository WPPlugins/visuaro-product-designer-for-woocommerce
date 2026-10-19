<?php
/**
 * SVG defs for gradients, shadows, masks and colour adjustments.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Effects;

use Visuaro\ProductDesigner\Domain\Transform\ShapeFactory;

defined( 'ABSPATH' ) || exit;

/**
 * Collects <defs> while layers are written and returns paint, filter and
 * clip attributes that reference them. Matches the canvas: gradients are
 * built in layer space, shadows use feDropShadow, adjustments use the same
 * matrices as CSS filter functions.
 */
final class SvgEffects {

	private string $defs = '';
	private int $counter = 0;

	public function defs(): string {
		return '' === $this->defs ? '' : '<defs>' . $this->defs . '</defs>' . "\n";
	}

	private function n( float $v ): string {
		return rtrim( rtrim( number_format( $v, 3, '.', '' ), '0' ), '.' ) ?: '0';
	}

	/** Fill attribute value for a layer: url(#id) for gradients, the hex otherwise. */
	public function fill( array $layer ): string {
		if ( ! is_array( $layer['gradient'] ?? null ) ) {
			$fill = (string) ( $layer['fill'] ?? 'none' );
			return 'transparent' === $fill || '' === $fill ? 'none' : $fill;
		}
		$g     = $layer['gradient'];
		$id    = 'g' . ( ++$this->counter );
		$w     = (float) ( $layer['width'] ?? 0 );
		$h     = (float) ( $layer['height'] ?? 0 );
		$stops = '';
		foreach ( (array) $g['stops'] as $stop ) {
			$color  = (string) $stop['color'];
			$alpha  = 8 === strlen( ltrim( $color, '#' ) ) ? hexdec( (string) substr( ltrim( $color, '#' ), 6, 2 ) ) / 255 : 1;
			$stops .= sprintf( '<stop offset="%s" stop-color="%s" stop-opacity="%s"/>', $this->n( max( 0.0, min( 1.0, (float) $stop['offset'] ) ) ), esc_attr( substr( $color, 0, 7 ) ), $this->n( $alpha ) );
		}
		if ( 'radial' === ( $g['type'] ?? 'linear' ) ) {
			$this->defs .= sprintf( '<radialGradient id="%s" gradientUnits="userSpaceOnUse" cx="%s" cy="%s" r="%s">%s</radialGradient>', $id, $this->n( $w / 2 ), $this->n( $h / 2 ), $this->n( max( $w, $h ) / 2 ), $stops );
		} else {
			$a           = deg2rad( (float) ( $g['angle'] ?? 90 ) );
			$len         = abs( cos( $a ) ) * $w + abs( sin( $a ) ) * $h;
			$cx          = $w / 2;
			$cy          = $h / 2;
			$this->defs .= sprintf( '<linearGradient id="%s" gradientUnits="userSpaceOnUse" x1="%s" y1="%s" x2="%s" y2="%s">%s</linearGradient>', $id, $this->n( $cx - cos( $a ) * $len / 2 ), $this->n( $cy - sin( $a ) * $len / 2 ), $this->n( $cx + cos( $a ) * $len / 2 ), $this->n( $cy + sin( $a ) * $len / 2 ), $stops );
		}
		return 'url(#' . $id . ')';
	}

	/** filter="url(#id)" attribute for shadows and image adjustments, or ''. */
	public function filter( array $layer ): string {
		$parts = '';
		if ( is_array( $layer['filters'] ?? null ) ) {
			$f = $layer['filters'];
			if ( ! empty( $f['brightness'] ) ) {
				$k      = 1 + (float) $f['brightness'] / 100;
				$parts .= sprintf( '<feComponentTransfer><feFuncR type="linear" slope="%1$s"/><feFuncG type="linear" slope="%1$s"/><feFuncB type="linear" slope="%1$s"/></feComponentTransfer>', $this->n( $k ) );
			}
			if ( ! empty( $f['contrast'] ) ) {
				$k      = 1 + (float) $f['contrast'] / 100;
				$parts .= sprintf( '<feComponentTransfer><feFuncR type="linear" slope="%1$s" intercept="%2$s"/><feFuncG type="linear" slope="%1$s" intercept="%2$s"/><feFuncB type="linear" slope="%1$s" intercept="%2$s"/></feComponentTransfer>', $this->n( $k ), $this->n( ( 1 - $k ) / 2 ) );
			}
			if ( ! empty( $f['saturation'] ) ) {
				$parts .= sprintf( '<feColorMatrix type="saturate" values="%s"/>', $this->n( max( 0.0, 1 + (float) $f['saturation'] / 100 ) ) );
			}
			if ( ! empty( $f['hue'] ) ) {
				$parts .= sprintf( '<feColorMatrix type="hueRotate" values="%s"/>', $this->n( (float) $f['hue'] ) );
			}
			if ( ! empty( $f['grayscale'] ) ) {
				$parts .= sprintf( '<feColorMatrix type="saturate" values="%s"/>', $this->n( 1 - min( 1.0, (float) $f['grayscale'] / 100 ) ) );
			}
			if ( ! empty( $f['sepia'] ) ) {
				$s      = min( 1.0, (float) $f['sepia'] / 100 );
				$parts .= sprintf( '<feColorMatrix type="matrix" values="%s 0 0 0 0  %s 0 0 0 0  %s 0 0 0 0  0 0 0 1 0"/>', $this->n( 1 - 0.607 * $s ) . ' ' . $this->n( 0.769 * $s ) . ' ' . $this->n( 0.189 * $s ), $this->n( 0.349 * $s ) . ' ' . $this->n( 1 - 0.314 * $s ) . ' ' . $this->n( 0.168 * $s ), $this->n( 0.272 * $s ) . ' ' . $this->n( 0.534 * $s ) . ' ' . $this->n( 1 - 0.869 * $s ) );
			}
			if ( ! empty( $f['invert'] ) ) {
				$i      = min( 1.0, (float) $f['invert'] / 100 );
				$parts .= sprintf( '<feComponentTransfer><feFuncR type="table" tableValues="%1$s %2$s"/><feFuncG type="table" tableValues="%1$s %2$s"/><feFuncB type="table" tableValues="%1$s %2$s"/></feComponentTransfer>', $this->n( $i ), $this->n( 1 - $i ) );
			}
			if ( ! empty( $f['blur'] ) ) {
				$parts .= sprintf( '<feGaussianBlur stdDeviation="%s"/>', $this->n( (float) $f['blur'] / 2 ) );
			}
		}
		if ( is_array( $layer['shadow'] ?? null ) ) {
			$sh     = $layer['shadow'];
			$color  = (string) $sh['color'];
			$alpha  = 8 === strlen( ltrim( $color, '#' ) ) ? hexdec( (string) substr( ltrim( $color, '#' ), 6, 2 ) ) / 255 : 1;
			$parts .= sprintf( '<feDropShadow dx="%s" dy="%s" stdDeviation="%s" flood-color="%s" flood-opacity="%s"/>', $this->n( (float) $sh['x'] ), $this->n( (float) $sh['y'] ), $this->n( (float) $sh['blur'] / 2 ), esc_attr( substr( $color, 0, 7 ) ), $this->n( $alpha ) );
		}
		if ( '' === $parts ) {
			return '';
		}
		$id          = 'f' . ( ++$this->counter );
		$this->defs .= sprintf( '<filter id="%s" x="-30%%" y="-30%%" width="160%%" height="160%%" color-interpolation-filters="sRGB">%s</filter>', $id, $parts );
		return ' filter="url(#' . $id . ')"';
	}

	/** filter attribute that paints everything the element draws in one colour, keeping its alpha. */
	public function tint( string $color ): string {
		$id          = 't' . ( ++$this->counter );
		$alpha       = 8 === strlen( ltrim( $color, '#' ) ) ? hexdec( (string) substr( ltrim( $color, '#' ), 6, 2 ) ) / 255 : 1;
		$this->defs .= sprintf( '<filter id="%s" color-interpolation-filters="sRGB"><feFlood flood-color="%s" flood-opacity="%s"/><feComposite in2="SourceGraphic" operator="in"/></filter>', $id, esc_attr( substr( $color, 0, 7 ) ), $this->n( $alpha ) );
		return ' filter="url(#' . $id . ')"';
	}

	/** clip-path attribute for image masks and rounded corners, or ''. */
	public function imageClip( array $layer, float $w, float $h ): string {
		$mask   = (string) ( $layer['mask'] ?? 'none' );
		$radius = (float) ( $layer['cornerRadius'] ?? 0 );
		if ( 'none' === $mask && $radius <= 0 ) {
			return '';
		}
		$id          = 'c' . ( ++$this->counter );
		$d           = ShapeFactory::pathFor(
			array(
				'shape'        => 'none' === $mask ? 'rect' : $mask,
				'width'        => $w,
				'height'       => $h,
				'cornerRadius' => $radius,
				'sides'        => 6,
				'innerRadius'  => 0.5,
			)
		);
		$this->defs .= sprintf( '<clipPath id="%s"><path d="%s"/></clipPath>', $id, esc_attr( $d ) );
		return ' clip-path="url(#' . $id . ')"';
	}

	/** Outline path for an image border (mask shape, rounded rect or plain rect). */
	public static function imageOutline( array $layer, float $w, float $h ): string {
		$mask   = (string) ( $layer['mask'] ?? 'none' );
		$radius = (float) ( $layer['cornerRadius'] ?? 0 );
		return ShapeFactory::pathFor(
			array(
				'shape'        => 'none' === $mask ? 'rect' : $mask,
				'width'        => $w,
				'height'       => $h,
				'cornerRadius' => $radius,
				'sides'        => 6,
				'innerRadius'  => 0.5,
			)
		);
	}
}
