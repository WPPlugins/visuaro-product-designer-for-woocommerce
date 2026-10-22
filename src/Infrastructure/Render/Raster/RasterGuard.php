<?php
/**
 * Memory guards for raster rendering.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Raster;

use Visuaro\ProductDesigner\Support\Gd;
use Visuaro\ProductDesigner\Domain\PrintArea\AreaShape;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps print rendering inside the PHP memory limit. GD needs about four
 * bytes per pixel, so a photo scaled far past the print area, or a large
 * sheet at 300 DPI, can need hundreds of megabytes. Layers are trimmed to
 * the part inside the area, oversized work renders at a lower resolution
 * instead of crashing, and callers can ask how much memory is left.
 */
final class RasterGuard {

	private const RESERVE = 48 * 1024 * 1024;

	public static function availableBytes(): int {
		$limit = self::toBytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			return 2 * 1024 * 1024 * 1024;
		}
		return max( 0, $limit - memory_get_usage( true ) - self::RESERVE );
	}

	public static function toBytes( string $value ): int {
		$value = trim( $value );
		if ( '' === $value || '-1' === $value ) {
			return -1;
		}
		$number = (int) $value;
		switch ( strtolower( substr( $value, -1 ) ) ) {
			case 'g':
				return $number * 1073741824;
			case 'm':
				return $number * 1048576;
			case 'k':
				return $number * 1024;
			default:
				return $number;
		}
	}

	/** Largest page canvas that still leaves room for a same size layer and PNG encoding. */
	public static function canvasPixelCap(): int {
		return max( 1_000_000, intdiv( self::availableBytes(), 12 ) );
	}

	/** Resolution factor for one layer (1.0 is full resolution) so its working images fit in memory. */
	public static function factor( int $pixels, int $canvas_pixels, bool $shadow ): float {
		$cap = min( max( 4_000_000, $canvas_pixels ), intdiv( self::availableBytes(), $shadow ? 16 : 8 ) );
		$cap = max( 250_000, $cap );
		return $pixels <= $cap ? 1.0 : sqrt( $cap / $pixels );
	}

	/**
	 * Drops layers that sit completely outside the canvas and trims unrotated
	 * images to their visible part by narrowing the crop, which keeps full
	 * resolution while skipping pixels that would be clipped anyway.
	 *
	 * @param array<string, mixed> $layer Layer.
	 * @return array<string, mixed>|null Layer to draw, or null when nothing is visible.
	 */
	public static function trim( array $layer, float $ox, float $oy, float $canvas_w, float $canvas_h ): ?array {
		$type   = (string) ( $layer['type'] ?? '' );
		$rotate = fmod( (float) ( $layer['rotation'] ?? 0 ), 360.0 );
		$w      = (float) ( $layer['width'] ?? 0 ) * abs( (float) ( $layer['scaleX'] ?? 1 ) );
		$h      = (float) ( $layer['height'] ?? 0 ) * abs( (float) ( $layer['scaleY'] ?? 1 ) );
		$x0     = (float) ( $layer['x'] ?? 0 ) + $ox;
		$y0     = (float) ( $layer['y'] ?? 0 ) + $oy;
		$shadow = is_array( $layer['shadow'] ?? null );
		if ( 0.0 !== $rotate || $shadow || $w <= 0 || $h <= 0 ) {
			return $layer;
		}
		$outside = $x0 >= $canvas_w || $y0 >= $canvas_h || $x0 + $w <= 0 || $y0 + $h <= 0;
		if ( $outside && ! in_array( $type, array( 'text', 'field' ), true ) ) {
			return null;
		}
		$plain = 'none' === (string) ( $layer['mask'] ?? 'none' ) && (float) ( $layer['cornerRadius'] ?? 0 ) <= 0 && ( (float) ( $layer['strokeWidth'] ?? 0 ) <= 0 || '' === (string) ( $layer['stroke'] ?? '' ) );
		if ( ! in_array( $type, array( 'image', 'placeholder' ), true ) || ! $plain ) {
			return $layer;
		}
		$fx0 = max( 0.0, -$x0 / $w );
		$fx1 = min( 1.0, ( $canvas_w - $x0 ) / $w );
		$fy0 = max( 0.0, -$y0 / $h );
		$fy1 = min( 1.0, ( $canvas_h - $y0 ) / $h );
		if ( $fx0 <= 0.0 && $fx1 >= 1.0 && $fy0 <= 0.0 && $fy1 >= 1.0 ) {
			return $layer;
		}
		$flip_x          = ! empty( $layer['flipX'] ) xor (float) ( $layer['scaleX'] ?? 1 ) < 0;
		$flip_y          = ! empty( $layer['flipY'] ) xor (float) ( $layer['scaleY'] ?? 1 ) < 0;
		$crop            = is_array( $layer['crop'] ?? null ) ? $layer['crop'] : array(
			'x' => 0,
			'y' => 0,
			'w' => 1,
			'h' => 1,
		);
		$cw              = (float) ( $crop['w'] ?? 1 );
		$ch              = (float) ( $crop['h'] ?? 1 );
		$layer['crop']   = array(
			'x' => (float) ( $crop['x'] ?? 0 ) + $cw * ( $flip_x ? 1 - $fx1 : $fx0 ),
			'y' => (float) ( $crop['y'] ?? 0 ) + $ch * ( $flip_y ? 1 - $fy1 : $fy0 ),
			'w' => $cw * ( $fx1 - $fx0 ),
			'h' => $ch * ( $fy1 - $fy0 ),
		);
		$layer['x']      = (float) ( $layer['x'] ?? 0 ) + $fx0 * $w;
		$layer['y']      = (float) ( $layer['y'] ?? 0 ) + $fy0 * $h;
		$layer['width']  = (float) $layer['width'] * ( $fx1 - $fx0 );
		$layer['height'] = (float) $layer['height'] * ( $fy1 - $fy0 );
		return $layer;
	}

	/** Clears every pixel outside the area outline (ellipse or custom path), keeping anti aliased edges. */
	public static function maskToArea( $canvas, PrintArea $area, float $bleed, int $pw, int $ph, float $scale ): void {
		$mask = imagecreatetruecolor( $pw, $ph );
		imagefill( $mask, 0, 0, imagecolorallocate( $mask, 0, 0, 0 ) );
		imageantialias( $mask, true );
		$white = imagecolorallocate( $mask, 255, 255, 255 );
		foreach ( AreaShape::polygonsPt( $area, $bleed ) as $poly ) {
			$points = array();
			foreach ( $poly as list( $x, $y ) ) {
				$points[] = ( $x + $bleed ) * $scale;
				$points[] = ( $y + $bleed ) * $scale;
			}
			if ( count( $points ) >= 6 ) {
				Gd::filledPolygon( $mask, $points, $white );
			}
		}
		imagealphablending( $canvas, false );
		for ( $y = 0; $y < $ph; $y++ ) {
			for ( $x = 0; $x < $pw; $x++ ) {
				$m = imagecolorat( $mask, $x, $y ) & 0xFF;
				if ( 255 === $m ) {
					continue;
				}
				$c  = imagecolorat( $canvas, $x, $y );
				$a  = ( $c >> 24 ) & 0x7F;
				$na = 127 - (int) round( ( 127 - $a ) * $m / 255 );
				imagesetpixel( $canvas, $x, $y, ( $c & 0xFFFFFF ) | ( $na << 24 ) );
			}
		}
		imagealphablending( $canvas, true );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $mask );
	}

	/**
	 * Writes the pHYs chunk (pixels per metre) so print software reads the
	 * intended DPI. An existing pHYs chunk, such as the whole number one GD
	 * writes, is replaced with the exact value.
	 */
	public static function withPhys( string $png, float $dpi ): string {
		if ( $dpi <= 0 || "\x89PNG" !== substr( $png, 0, 4 ) ) {
			return $png;
		}
		$dpm   = (int) round( $dpi / 0.0254 );
		$chunk = 'pHYs' . pack( 'NNC', $dpm, $dpm, 1 );
		$chunk = pack( 'N', 9 ) . $chunk . pack( 'N', crc32( $chunk ) );
		$at    = self::chunkOffset( $png, 'pHYs' );
		if ( null !== $at ) {
			return substr( $png, 0, $at ) . $chunk . substr( $png, $at + 21 );
		}
		return substr( $png, 0, 33 ) . $chunk . substr( $png, 33 );
	}

	/** DPI from a PNG's pHYs chunk, or null when it has none (or no metric unit). */
	public static function physDpi( string $png ): ?float {
		$at = self::chunkOffset( $png, 'pHYs' );
		if ( null === $at ) {
			return null;
		}
		$data = unpack( 'Nx/Ny/Cunit', substr( $png, $at + 8, 9 ) );
		if ( false === $data || 1 !== (int) $data['unit'] || (int) $data['x'] <= 0 ) {
			return null;
		}
		return (int) $data['x'] * 0.0254;
	}

	/** Byte offset of a chunk (at its length field) before the image data, or null. */
	private static function chunkOffset( string $png, string $type ): ?int {
		$pos = 8;
		$len = strlen( $png );
		while ( $pos + 12 <= $len ) {
			$size = unpack( 'N', substr( $png, $pos, 4 ) )[1];
			$name = substr( $png, $pos + 4, 4 );
			if ( $name === $type ) {
				return $pos;
			}
			if ( 'IDAT' === $name || 'IEND' === $name ) {
				return null;
			}
			$pos += 12 + (int) $size;
		}
		return null;
	}
}
