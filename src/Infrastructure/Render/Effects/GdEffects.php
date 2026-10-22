<?php
/**
 * Raster effects shared by the GD renderer and the PDF shadow rasteriser.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Effects;

use Visuaro\ProductDesigner\Support\Gd;
use Visuaro\ProductDesigner\Domain\Color\Rgb;
use Visuaro\ProductDesigner\Domain\Transform\PathData;
use Visuaro\ProductDesigner\Domain\Transform\ShapeFactory;

defined( 'ABSPATH' ) || exit;

/**
 * Gradients, shadows, masks, borders and colour adjustments implemented on
 * plain GD so print output matches what the canvas shows.
 */
final class GdEffects {

	/**
	 * Paint a gradient through the alpha of $shape (white where paint goes) onto $target.
	 *
	 * @param array{type: string, angle: float|int, stops: list<array{offset: float|int, color: string}>} $gradient Gradient.
	 * @param array{0: int, 1: int, 2: int, 3: int}|null                                                 $box      Layer box (x, y, w, h) the gradient spans when the image is padded, or null for the whole image.
	 */
	public static function gradientThrough( $target, $shape, array $gradient, ?array $box = null ): void {
		$w     = imagesx( $target );
		$h     = imagesy( $target );
		$bx    = null !== $box ? (float) $box[0] : 0.0;
		$by    = null !== $box ? (float) $box[1] : 0.0;
		$bw    = null !== $box ? max( 1.0, (float) $box[2] ) : (float) $w;
		$bh    = null !== $box ? max( 1.0, (float) $box[3] ) : (float) $h;
		$stops = array();
		foreach ( $gradient['stops'] as $stop ) {
			$stops[] = array( max( 0.0, min( 1.0, (float) $stop['offset'] ) ), self::rgba( (string) $stop['color'] ) );
		}
		usort( $stops, static fn( array $a, array $b ): int => $a[0] <=> $b[0] );
		if ( array() === $stops ) {
			return;
		}
		$radial = 'radial' === ( $gradient['type'] ?? 'linear' );
		$angle  = deg2rad( (float) ( $gradient['angle'] ?? 90 ) );
		$len    = abs( cos( $angle ) ) * $bw + abs( sin( $angle ) ) * $bh;
		$cx     = $bx + $bw / 2;
		$cy     = $by + $bh / 2;
		imagealphablending( $target, false );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$a = 127 - ( ( imagecolorat( $shape, $x, $y ) >> 24 ) & 0x7F );
				if ( $a <= 0 ) {
					continue;
				}
				$t                      = $radial ? hypot( $x - $cx, $y - $cy ) / max( 1.0, max( $bw, $bh ) / 2 ) : ( ( ( $x - $cx ) * cos( $angle ) + ( $y - $cy ) * sin( $angle ) ) / max( 1.0, $len ) ) + 0.5;
				list( $r, $g, $b, $sa ) = self::sample( $stops, max( 0.0, min( 1.0, $t ) ) );
				$existing               = imagecolorat( $target, $x, $y );
				$ea                     = 127 - ( ( $existing >> 24 ) & 0x7F );
				$na                     = (int) round( $a * $sa / 127 );
				$out                    = $na >= $ea ? ( ( 127 - $na ) << 24 ) | ( $r << 16 ) | ( $g << 8 ) | $b : $existing;
				imagesetpixel( $target, $x, $y, $out );
			}
		}
		imagealphablending( $target, true );
	}

	/**
	 * @param list<array{0: float, 1: array{0: int, 1: int, 2: int, 3: int}}> $stops Sorted stops.
	 * @return array{0: int, 1: int, 2: int, 3: int}
	 */
	private static function sample( array $stops, float $t ): array {
		$prev = $stops[0];
		foreach ( $stops as $stop ) {
			if ( $t <= $stop[0] ) {
				$span = $stop[0] - $prev[0];
				$k    = $span <= 0 ? 1.0 : ( $t - $prev[0] ) / $span;
				return array( (int) round( $prev[1][0] + ( $stop[1][0] - $prev[1][0] ) * $k ), (int) round( $prev[1][1] + ( $stop[1][1] - $prev[1][1] ) * $k ), (int) round( $prev[1][2] + ( $stop[1][2] - $prev[1][2] ) * $k ), (int) round( $prev[1][3] + ( $stop[1][3] - $prev[1][3] ) * $k ) );
			}
			$prev = $stop;
		}
		return $prev[1];
	}

	/** @return array{0: int, 1: int, 2: int, 3: int} r, g, b, alpha 0..127 (127 opaque). */
	public static function rgba( string $color ): array {
		$hex   = ltrim( $color, '#' );
		$alpha = 127;
		if ( 8 === strlen( $hex ) ) {
			$alpha = (int) round( hexdec( (string) substr( $hex, 6, 2 ) ) * 127 / 255 );
			$hex   = substr( $hex, 0, 6 );
		}
		$rgb = Rgb::fromHex( '#' . ( 6 === strlen( $hex ) ? $hex : '000000' ) );
		return array( $rgb->r, $rgb->g, $rgb->b, $alpha );
	}

	/**
	 * Drop shadow: the layer's alpha silhouette, coloured, blurred and offset, drawn
	 * on a padded canvas with the original composited on top. Returns the padded
	 * image and the padding used so callers can keep the layer centred.
	 *
	 * @param array{color: string, blur: float|int, x: float|int, y: float|int} $shadow Shadow.
	 * @return array{0: mixed, 1: int} GD image (resource on PHP 7, GdImage on PHP 8) and padding.
	 */
	public static function withShadow( $local, array $shadow, float $scale ): array {
		$blur = (int) round( (float) $shadow['blur'] * $scale );
		$ox   = (int) round( (float) $shadow['x'] * $scale );
		$oy   = (int) round( (float) $shadow['y'] * $scale );
		$pad  = $blur * 2 + max( abs( $ox ), abs( $oy ) ) + 2;
		$w    = imagesx( $local ) + 2 * $pad;
		$h    = imagesy( $local ) + 2 * $pad;
		$out  = imagecreatetruecolor( $w, $h );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		imagefill( $out, 0, 0, imagecolorallocatealpha( $out, 0, 0, 0, 127 ) );
		list( $r, $g, $b, $a ) = self::rgba( (string) $shadow['color'] );
		$sil                   = imagecreatetruecolor( $w, $h );
		imagealphablending( $sil, false );
		imagesavealpha( $sil, true );
		imagefill( $sil, 0, 0, imagecolorallocatealpha( $sil, 0, 0, 0, 127 ) );
		for ( $y = 0; $y < imagesy( $local ); $y++ ) {
			for ( $x = 0; $x < imagesx( $local ); $x++ ) {
				$la = 127 - ( ( imagecolorat( $local, $x, $y ) >> 24 ) & 0x7F );
				if ( $la > 0 ) {
					imagesetpixel( $sil, $x + $pad + $ox, $y + $pad + $oy, ( ( 127 - (int) round( $la * $a / 127 ) ) << 24 ) | ( $r << 16 ) | ( $g << 8 ) | $b );
				}
			}
		}
		self::boxBlur( $sil, $blur );
		imagealphablending( $out, true );
		imagecopy( $out, $sil, 0, 0, 0, 0, $w, $h );
		imagecopy( $out, $local, $pad, $pad, 0, 0, imagesx( $local ), imagesy( $local ) );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $sil );
		return array( $out, $pad );
	}

	/** Three pass box blur on the alpha channel, close to a Gaussian of the same radius. */
	public static function boxBlur( $image, int $radius ): void {
		if ( $radius < 1 ) {
			return;
		}
		$w  = imagesx( $image );
		$h  = imagesy( $image );
		$px = array();
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$px[ $y * $w + $x ] = imagecolorat( $image, $x, $y );
			}
		}
		$box = max( 1, (int) round( $radius / 1.7 ) );
		for ( $pass = 0; $pass < 3; $pass++ ) {
			$px = self::blurAxis( $px, $w, $h, $box, true );
			$px = self::blurAxis( $px, $w, $h, $box, false );
		}
		imagealphablending( $image, false );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				imagesetpixel( $image, $x, $y, $px[ $y * $w + $x ] );
			}
		}
	}

	/**
	 * @param array<int, int> $px Packed pixels.
	 * @return array<int, int>
	 */
	private static function blurAxis( array $px, int $w, int $h, int $r, bool $horizontal ): array {
		$out   = $px;
		$outer = $horizontal ? $h : $w;
		$inner = $horizontal ? $w : $h;
		for ( $o = 0; $o < $outer; $o++ ) {
			$sum   = 0;
			$count = 0;
			$rgb   = 0;
			for ( $i = -$r; $i < $inner + $r; $i++ ) {
				$add = $i + $r;
				if ( $add < $inner ) {
					$c    = $px[ $horizontal ? $o * $w + $add : $add * $w + $o ];
					$sum += 127 - ( ( $c >> 24 ) & 0x7F );
					++$count;
					if ( 0 === $rgb && ( 127 - ( ( $c >> 24 ) & 0x7F ) ) > 0 ) {
						$rgb = $c & 0xFFFFFF;
					}
				}
				$sub = $i - $r - 1;
				if ( $sub >= 0 ) {
					$c    = $px[ $horizontal ? $o * $w + $sub : $sub * $w + $o ];
					$sum -= 127 - ( ( $c >> 24 ) & 0x7F );
					--$count;
				}
				if ( $i >= 0 && $i < $inner ) {
					$alpha = $count > 0 ? (int) round( $sum / ( 2 * $r + 1 ) ) : 0;
					$out[ $horizontal ? $o * $w + $i : $i * $w + $o ] = ( ( 127 - min( 127, $alpha ) ) << 24 ) | $rgb;
				}
			}
		}
		return $out;
	}

	/**
	 * Strokes an open polyline with round joins and caps (pen and brush strokes).
	 *
	 * @param list<float> $points Flat x, y list in pixels.
	 */
	public static function strokeOpen( $image, array $points, int $color, float $width ): void {
		$w = max( 1, (int) round( $width ) );
		// GD ignores the line thickness while antialiasing is on, which leaves only the joint dots.
		imageantialias( $image, false );
		imagesetthickness( $image, $w );
		$count = count( $points );
		for ( $i = 0; $i + 3 < $count; $i += 2 ) {
			imageline( $image, (int) round( $points[ $i ] ), (int) round( $points[ $i + 1 ] ), (int) round( $points[ $i + 2 ] ), (int) round( $points[ $i + 3 ] ), $color );
		}
		imagesetthickness( $image, 1 );
		if ( $w >= 3 ) {
			for ( $i = 0; $i + 1 < $count; $i += 2 ) {
				imagefilledellipse( $image, (int) round( $points[ $i ] ), (int) round( $points[ $i + 1 ] ), $w, $w, $color );
			}
		}
		imageantialias( $image, true );
	}

	/** Clear pixels outside a shape path (mask, rounded corners) given in the image's pixel space. */
	public static function clipToPath( $image, string $d ): void {
		$w    = imagesx( $image );
		$h    = imagesy( $image );
		$mask = imagecreatetruecolor( $w, $h );
		imagefill( $mask, 0, 0, imagecolorallocate( $mask, 0, 0, 0 ) );
		$white = imagecolorallocate( $mask, 255, 255, 255 );
		foreach ( PathData::parse( $d )->flatten( 16 ) as $poly ) {
			$pts = array();
			foreach ( $poly as list( $x, $y ) ) {
				$pts[] = $x;
				$pts[] = $y;
			}
			if ( count( $pts ) >= 6 ) {
				Gd::filledPolygon( $mask, $pts, $white );
			}
		}
		imagealphablending( $image, false );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				if ( 0 === ( imagecolorat( $mask, $x, $y ) & 0xFF ) ) {
					imagesetpixel( $image, $x, $y, 0x7F000000 );
				}
			}
		}
		imagealphablending( $image, true );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $mask );
	}

	/** Path for an image layer's mask or rounded corners in pixel space, or null for a plain rectangle. */
	public static function imageClipPath( array $layer, int $pw, int $ph ): ?string {
		$mask   = (string) ( $layer['mask'] ?? 'none' );
		$radius = (float) ( $layer['cornerRadius'] ?? 0 );
		if ( 'none' === $mask && $radius <= 0 ) {
			return null;
		}
		$kx = $pw / max( 0.0001, (float) $layer['width'] );
		return ShapeFactory::pathFor(
			array(
				'shape'        => 'none' === $mask ? 'rect' : $mask,
				'width'        => $pw,
				'height'       => $ph,
				'cornerRadius' => $radius * $kx,
				'sides'        => 6,
				'innerRadius'  => 0.5,
			)
		);
	}

	/**
	 * Colour adjustments matching the CSS filter functions used by the canvas.
	 *
	 * @param array<string, float|int> $filters Filters.
	 */
	public static function applyFilters( $image, array $filters ): void {
		if ( ! empty( $filters['brightness'] ) ) {
			imagefilter( $image, IMG_FILTER_BRIGHTNESS, (int) round( (float) $filters['brightness'] * 2.55 ) );
		}
		if ( ! empty( $filters['contrast'] ) ) {
			imagefilter( $image, IMG_FILTER_CONTRAST, (int) round( - (float) $filters['contrast'] ) );
		}
		$sat    = (float) ( $filters['saturation'] ?? 0 );
		$gray   = (float) ( $filters['grayscale'] ?? 0 );
		$sepia  = (float) ( $filters['sepia'] ?? 0 );
		$hue    = (float) ( $filters['hue'] ?? 0 );
		$invert = (float) ( $filters['invert'] ?? 0 );
		if ( 0.0 !== $sat || $gray > 0 || $sepia > 0 || 0.0 !== $hue || $invert > 0 ) {
			self::perPixel( $image, $sat, $gray, $sepia, $hue, $invert );
		}
		if ( ! empty( $filters['blur'] ) ) {
			for ( $i = 0; $i < (int) min( 20, (float) $filters['blur'] ); $i++ ) {
				imagefilter( $image, IMG_FILTER_GAUSSIAN_BLUR );
			}
		}
	}

	/**
	 * One colour through the CSS filter chain the canvas applies (brightness,
	 * contrast, saturate, hue-rotate, grayscale, sepia, invert), for vector
	 * artwork whose colours can be adjusted exactly. Blur has no vector form.
	 *
	 * @param array<string, float|int> $filters Filters.
	 */
	public static function filterHex( array $filters, string $hex ): string {
		$rgb = Rgb::fromHex( substr( $hex, 0, 7 ) );
		if ( null === $rgb ) {
			return $hex;
		}
		$c = array( $rgb->r / 255, $rgb->g / 255, $rgb->b / 255 );
		if ( isset( $filters['brightness'] ) ) {
			$k = max( 0.0, 1 + (float) $filters['brightness'] / 100 );
			$c = array_map( static fn( float $v ): float => $v * $k, $c );
		}
		if ( isset( $filters['contrast'] ) ) {
			$k = max( 0.0, 1 + (float) $filters['contrast'] / 100 );
			$c = array_map( static fn( float $v ): float => ( $v - 0.5 ) * $k + 0.5, $c );
		}
		$c = array_map( static fn( float $v ): float => max( 0.0, min( 1.0, $v ) ), $c );
		if ( isset( $filters['saturation'] ) ) {
			$s = max( 0.0, 1 + (float) $filters['saturation'] / 100 );
			$c = self::matrix( $c, array( 0.213 + 0.787 * $s, 0.715 - 0.715 * $s, 0.072 - 0.072 * $s, 0.213 - 0.213 * $s, 0.715 + 0.285 * $s, 0.072 - 0.072 * $s, 0.213 - 0.213 * $s, 0.715 - 0.715 * $s, 0.072 + 0.928 * $s ) );
		}
		if ( ! empty( $filters['grayscale'] ) ) {
			$g = 1 - min( 1.0, (float) $filters['grayscale'] / 100 );
			$c = self::matrix( $c, array( 0.2126 + 0.7874 * $g, 0.7152 - 0.7152 * $g, 0.0722 - 0.0722 * $g, 0.2126 - 0.2126 * $g, 0.7152 + 0.2848 * $g, 0.0722 - 0.0722 * $g, 0.2126 - 0.2126 * $g, 0.7152 - 0.7152 * $g, 0.0722 + 0.9278 * $g ) );
		}
		if ( ! empty( $filters['sepia'] ) ) {
			$s = 1 - min( 1.0, (float) $filters['sepia'] / 100 );
			$c = self::matrix( $c, array( 0.393 + 0.607 * $s, 0.769 - 0.769 * $s, 0.189 - 0.189 * $s, 0.349 - 0.349 * $s, 0.686 + 0.314 * $s, 0.168 - 0.168 * $s, 0.272 - 0.272 * $s, 0.534 - 0.534 * $s, 0.131 + 0.869 * $s ) );
		}
		if ( ! empty( $filters['hue'] ) ) {
			$a = deg2rad( (float) $filters['hue'] );
			$k = cos( $a );
			$n = sin( $a );
			$c = self::matrix( $c, array( 0.213 + $k * 0.787 - $n * 0.213, 0.715 - $k * 0.715 - $n * 0.715, 0.072 - $k * 0.072 + $n * 0.928, 0.213 - $k * 0.213 + $n * 0.143, 0.715 + $k * 0.285 + $n * 0.140, 0.072 - $k * 0.072 - $n * 0.283, 0.213 - $k * 0.213 - $n * 0.787, 0.715 - $k * 0.715 + $n * 0.715, 0.072 + $k * 0.928 + $n * 0.072 ) );
		}
		if ( ! empty( $filters['invert'] ) ) {
			$i = min( 1.0, (float) $filters['invert'] / 100 );
			$c = array_map( static fn( float $v ): float => $v + ( 1 - 2 * $v ) * $i, $c );
		}
		return sprintf( '#%02x%02x%02x', (int) round( max( 0.0, min( 1.0, $c[0] ) ) * 255 ), (int) round( max( 0.0, min( 1.0, $c[1] ) ) * 255 ), (int) round( max( 0.0, min( 1.0, $c[2] ) ) * 255 ) );
	}

	/**
	 * @param array{0: float, 1: float, 2: float} $c Colour 0..1.
	 * @param list<float>                         $m Row major 3x3 matrix.
	 * @return array{0: float, 1: float, 2: float}
	 */
	private static function matrix( array $c, array $m ): array {
		return array(
			max( 0.0, min( 1.0, $m[0] * $c[0] + $m[1] * $c[1] + $m[2] * $c[2] ) ),
			max( 0.0, min( 1.0, $m[3] * $c[0] + $m[4] * $c[1] + $m[5] * $c[2] ) ),
			max( 0.0, min( 1.0, $m[6] * $c[0] + $m[7] * $c[1] + $m[8] * $c[2] ) ),
		);
	}

	private static function perPixel( $image, float $sat, float $gray, float $sepia, float $hue, float $invert ): void {
		$w    = imagesx( $image );
		$h    = imagesy( $image );
		$s    = 1 + $sat / 100;
		$g    = min( 1.0, $gray / 100 );
		$sp   = min( 1.0, $sepia / 100 );
		$iv   = min( 1.0, $invert / 100 );
		$rad  = deg2rad( $hue );
		$cosr = cos( $rad );
		$sinr = sin( $rad );
		imagealphablending( $image, false );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$c  = imagecolorat( $image, $x, $y );
				$r  = ( $c >> 16 ) & 0xFF;
				$gg = ( $c >> 8 ) & 0xFF;
				$b  = $c & 0xFF;
				$l  = 0.2126 * $r + 0.7152 * $gg + 0.0722 * $b;
				$r  = $l + ( $r - $l ) * $s;
				$gg = $l + ( $gg - $l ) * $s;
				$b  = $l + ( $b - $l ) * $s;
				if ( 0.0 !== $hue ) {
					$nr = $r * ( 0.213 + $cosr * 0.787 - $sinr * 0.213 ) + $gg * ( 0.715 - $cosr * 0.715 - $sinr * 0.715 ) + $b * ( 0.072 - $cosr * 0.072 + $sinr * 0.928 );
					$ng = $r * ( 0.213 - $cosr * 0.213 + $sinr * 0.143 ) + $gg * ( 0.715 + $cosr * 0.285 + $sinr * 0.140 ) + $b * ( 0.072 - $cosr * 0.072 - $sinr * 0.283 );
					$nb = $r * ( 0.213 - $cosr * 0.213 - $sinr * 0.787 ) + $gg * ( 0.715 - $cosr * 0.715 + $sinr * 0.715 ) + $b * ( 0.072 + $cosr * 0.928 + $sinr * 0.072 );
					$r  = $nr;
					$gg = $ng;
					$b  = $nb;
				}
				if ( $g > 0 ) {
					$l  = 0.2126 * $r + 0.7152 * $gg + 0.0722 * $b;
					$r  = $r + ( $l - $r ) * $g;
					$gg = $gg + ( $l - $gg ) * $g;
					$b  = $b + ( $l - $b ) * $g;
				}
				if ( $sp > 0 ) {
					$sr = 0.393 * $r + 0.769 * $gg + 0.189 * $b;
					$sg = 0.349 * $r + 0.686 * $gg + 0.168 * $b;
					$sb = 0.272 * $r + 0.534 * $gg + 0.131 * $b;
					$r  = $r + ( $sr - $r ) * $sp;
					$gg = $gg + ( $sg - $gg ) * $sp;
					$b  = $b + ( $sb - $b ) * $sp;
				}
				if ( $iv > 0 ) {
					$r  = $r + ( 255 - 2 * $r ) * $iv;
					$gg = $gg + ( 255 - 2 * $gg ) * $iv;
					$b  = $b + ( 255 - 2 * $b ) * $iv;
				}
				imagesetpixel( $image, $x, $y, ( $c & 0x7F000000 ) | ( max( 0, min( 255, (int) round( $r ) ) ) << 16 ) | ( max( 0, min( 255, (int) round( $gg ) ) ) << 8 ) | max( 0, min( 255, (int) round( $b ) ) ) );
			}
		}
		imagealphablending( $image, true );
	}
}
