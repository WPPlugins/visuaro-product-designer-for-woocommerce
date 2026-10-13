<?php
/**
 * GD raster renderer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Raster;

use Visuaro\ProductDesigner\Support\Gd;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\Generator\Code128Encoder;
use Visuaro\ProductDesigner\Domain\Generator\QrCodeEncoder;
use Visuaro\ProductDesigner\Domain\PrintArea\AreaShape;
use Visuaro\ProductDesigner\Infrastructure\Render\Effects\GdEffects;
use Visuaro\ProductDesigner\Infrastructure\Render\Raster\GdCodes;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\Transform\PathData;
use Visuaro\ProductDesigner\Domain\Transform\ShapeFactory;
use Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor;
use Visuaro\ProductDesigner\Infrastructure\Render\AssetResolver;
use Visuaro\ProductDesigner\Infrastructure\Render\SvgShapes;
use Visuaro\ProductDesigner\Infrastructure\Render\TextLayout;
use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * Pure PHP fallback that rasterises a view at the target DPI. Each layer is
 * drawn on its own transparent canvas at 2x, transformed, then composited,
 * which gives anti-aliased edges without a full compositor.
 */
final class GdRenderer {

	private AssetResolver $assets;
	private ImageProcessor $images;
	/**
	 * @var callable(string, int, string):?string
	 */
	private $font_resolver;
	private float $scale = 1.0;

	/**
	 * @param callable(string, int, string): ?string $font_resolver Family, weight, style to TTF path.
	 */
	public function __construct( AssetResolver $assets, ImageProcessor $images, $font_resolver ) {
		$this->assets        = $assets;
		$this->images        = $images;
		$this->font_resolver = $font_resolver;
	}

	/**
	 * @return string|null PNG bytes with real alpha.
	 */
	public function render( DesignDocument $document, string $view_id, PrintArea $area, int $dpi, bool $mirror = false, int $max_pixels = 40_000_000 ): ?string {
		$view        = $document->view( $view_id ) ?? array( 'layers' => array() );
		$bleed       = $area->bleedPt();
		$width       = $area->widthPt() + 2 * $bleed;
		$height      = $area->heightPt() + 2 * $bleed;
		$this->scale = $dpi / Units::PT_PER_INCH;
		$max_pixels  = min( $max_pixels, RasterGuard::canvasPixelCap() );
		$pw          = max( 1, (int) round( $width * $this->scale ) );
		$ph          = max( 1, (int) round( $height * $this->scale ) );
		if ( $pw * $ph > $max_pixels ) {
			$factor       = sqrt( $max_pixels / ( $pw * $ph ) );
			$this->scale *= $factor;
			$pw           = max( 1, (int) round( $width * $this->scale ) );
			$ph           = max( 1, (int) round( $height * $this->scale ) );
		}
		$canvas = $this->blank( $pw, $ph );
		if ( ! empty( $view['background'] ) && 'transparent' !== $view['background'] ) {
			imagefill( $canvas, 0, 0, $this->color( $canvas, (string) $view['background'] ) );
		}
		foreach ( $view['layers'] ?? array() as $layer ) {
			$this->layer( $canvas, $layer, $bleed, $bleed );
		}
		if ( ! AreaShape::isRect( $area ) ) {
			RasterGuard::maskToArea( $canvas, $area, $bleed, $pw, $ph, $this->scale );
		}
		if ( $mirror ) {
			imageflip( $canvas, IMG_FLIP_HORIZONTAL );
		}
		imageresolution( $canvas, $dpi, $dpi );
		ob_start();
		imagepng( $canvas, null, 6 );
		$png = (string) ob_get_clean();
		imagedestroy( $canvas );
		return '' === $png ? null : RasterGuard::withPhys( $png, $dpi );
	}

	private function blank( int $w, int $h ) {
		$image = imagecreatetruecolor( max( 1, $w ), max( 1, $h ) );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, imagecolorallocatealpha( $image, 0, 0, 0, 127 ) );
		imagealphablending( $image, true );
		imageantialias( $image, true );
		return $image;
	}

	private function color( $image, string $hex, float $opacity = 1.0 ): int {
		$rgb = \Visuaro\ProductDesigner\Domain\Color\Rgb::fromHex( $hex );
		if ( null === $rgb ) {
			return imagecolorallocatealpha( $image, 0, 0, 0, 127 );
		}
		return imagecolorallocatealpha( $image, $rgb->r, $rgb->g, $rgb->b, (int) round( 127 - 127 * $rgb->alpha * max( 0, min( 1, $opacity ) ) ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function layer( $canvas, array $layer, float $ox, float $oy ): void {
		if ( false === ( $layer['visible'] ?? true ) ) {
			return;
		}
		if ( 'group' === ( $layer['type'] ?? '' ) ) {
			foreach ( $layer['children'] ?? array() as $child ) {
				$this->layer( $canvas, $child, $ox, $oy );
			}
			return;
		}
		$layer = RasterGuard::trim( $layer, $ox, $oy, imagesx( $canvas ) / $this->scale, imagesy( $canvas ) / $this->scale );
		if ( null === $layer ) {
			return;
		}
		$w           = (float) ( $layer['width'] ?? 0 );
		$h           = (float) ( $layer['height'] ?? 0 );
		$sx          = (float) ( $layer['scaleX'] ?? 1 );
		$sy          = (float) ( $layer['scaleY'] ?? 1 );
		$full        = $this->scale;
		$area        = ceil( $w * abs( $sx ) * $full ) * ceil( $h * abs( $sy ) * $full );
		$this->scale = $full * RasterGuard::factor( (int) $area, imagesx( $canvas ) * imagesy( $canvas ), is_array( $layer['shadow'] ?? null ) );
		$k           = $this->scale / $full;
		try {
			$built = $this->local( $layer, $w, $h, $sx, $sy );
		} finally {
			$this->scale = $full;
		}
		if ( null === $built ) {
			return;
		}
		list( $local, $grow ) = $built;
		$dw                   = (int) round( imagesx( $local ) / $k );
		$dh                   = (int) round( imagesy( $local ) / $k );
		$cx                   = ( (float) ( $layer['x'] ?? 0 ) + $w * abs( $sx ) / 2 + $ox ) * $full;
		$cy                   = ( (float) ( $layer['y'] ?? 0 ) + $h * abs( $sy ) / 2 + $oy ) * $full + $grow / $k / 2;
		if ( 1.0 === $k ) {
			imagecopy( $canvas, $local, (int) round( $cx - $dw / 2 ), (int) round( $cy - $dh / 2 ), 0, 0, $dw, $dh );
		} else {
			imagecopyresampled( $canvas, $local, (int) round( $cx - $dw / 2 ), (int) round( $cy - $dh / 2 ), 0, 0, $dw, $dh, imagesx( $local ), imagesy( $local ) );
		}
		imagedestroy( $local );
	}

	/**
	 * Paints and transforms one layer on its own transparent image at the current scale.
	 *
	 * @param array<string, mixed> $layer Layer.
	 * @return array{0: mixed, 1: int}|null GD image (resource on PHP 7, GdImage on PHP 8) and the extra height added for overflowing text.
	 */
	private function local( array $layer, float $w, float $h, float $sx, float $sy ): ?array {
		$pw = (int) ceil( $w * abs( $sx ) * $this->scale );
		$ph = (int) ceil( $h * abs( $sy ) * $this->scale );
		if ( $pw < 1 || $ph < 1 ) {
			return null;
		}
		$grow = 0;
		if ( in_array( $layer['type'] ?? '', array( 'text', 'field' ), true ) ) {
			$needed = (int) ceil( $this->textHeight( $layer ) * abs( $sy ) * $this->scale );
			$grow   = max( 0, $needed - $ph );
		}
		$local = $this->blank( $pw, $ph + $grow );
		$this->paintLocal( $local, $layer, $pw, $ph + $grow );
		if ( ! empty( $layer['flipX'] ) xor $sx < 0 ) {
			imageflip( $local, IMG_FLIP_HORIZONTAL );
		}
		if ( ! empty( $layer['flipY'] ) xor $sy < 0 ) {
			imageflip( $local, IMG_FLIP_VERTICAL );
		}
		$rotation = (float) ( $layer['rotation'] ?? 0 );
		if ( 0.0 !== $rotation ) {
			$rotated = imagerotate( $local, -$rotation, imagecolorallocatealpha( $local, 0, 0, 0, 127 ) );
			if ( false !== $rotated ) {
				imagedestroy( $local );
				$local = $rotated;
				imagesavealpha( $local, true );
			}
		}
		if ( is_array( $layer['shadow'] ?? null ) ) {
			$local = GdEffects::withShadow( $local, $layer['shadow'], $this->scale )[0];
		}
		$opacity = (float) ( $layer['opacity'] ?? 1 );
		if ( $opacity < 1 ) {
			imagefilter( $local, IMG_FILTER_COLORIZE, 0, 0, 0, (int) round( 127 * ( 1 - $opacity ) ) );
		}
		return array( $local, $grow );
	}

	/**
	 * Height the wrapped text needs in points, so overflowing text is never clipped.
	 *
	 * @param array<string, mixed> $layer Layer.
	 */
	private function textHeight( array $layer ): float {
		if ( 'field' === ( $layer['type'] ?? '' ) ) {
			$layer['text'] = (string) ( $layer['value'] ?? '' );
		}
		$font = ( $this->font_resolver )( (string) ( $layer['fontFamily'] ?? '' ), (int) ( $layer['fontWeight'] ?? 400 ), (string) ( $layer['fontStyle'] ?? 'normal' ) );
		if ( null === $font || ! function_exists( 'imagettfbbox' ) ) {
			return (float) ( $layer['height'] ?? 0 );
		}
		$layout = TextLayout::layout(
			$layer,
			static function ( string $s ) use ( $font, $layer ): float {
				$box = imagettfbbox( (float) ( $layer['fontSize'] ?? 24 ), 0, $font, $s );
				return false === $box ? 0.0 : (float) ( $box[2] - $box[0] );
			}
		);
		return $layout['totalHeight'];
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function paintLocal( $local, array $layer, int $pw, int $ph ): void {
		$type = (string) ( $layer['type'] ?? '' );
		$kx   = $pw / max( 0.0001, (float) $layer['width'] );
		$ky   = $ph / max( 0.0001, (float) $layer['height'] );
		switch ( (string) $type ) {
			case 'shape':
				$this->fillPath( $local, PathData::parse( ShapeFactory::pathFor( $layer ) ), $layer, $kx, $ky );
				break;
			case 'path':
				$vb = $layer['viewBox'] ?? array( 0, 0, $layer['width'], $layer['height'] );
				$this->fillPath( $local, PathData::parse( (string) ( $layer['d'] ?? '' ) ), $layer, $pw / max( 0.0001, (float) $vb[2] ), $ph / max( 0.0001, (float) $vb[3] ), - (float) $vb[0], - (float) $vb[1] );
				break;
			case 'text':
				$this->text( $local, $layer, $kx, $ky );
				break;
			case 'field':
				$this->text( $local, array_merge( $layer, array( 'text' => (string) ( $layer['value'] ?? '' ) ) ), $kx, $ky );
				break;
			case 'image':
			case 'placeholder':
				$this->image( $local, $layer, $pw, $ph );
				break;
			case 'qrcode':
				GdCodes::qr( $local, $layer, $pw, $ph );
				break;
			case 'barcode':
				GdCodes::barcode( $local, $layer, $pw, $ph );
				break;
		}
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function fillPath( $local, PathData $path, array $layer, float $kx, float $ky, float $tx = 0.0, float $ty = 0.0 ): void {
		$fill   = (string) ( $layer['fill'] ?? 'transparent' );
		$stroke = (string) ( $layer['stroke'] ?? '' );
		$sw     = (float) ( $layer['strokeWidth'] ?? 0 ) * $kx;
		foreach ( $path->subpaths( 16 ) as $sub ) {
			$points = array();
			foreach ( $sub['points'] as list( $x, $y ) ) {
				$points[] = ( $x + $tx ) * $kx;
				$points[] = ( $y + $ty ) * $ky;
			}
			if ( ! $sub['closed'] && count( $points ) >= 4 && '' !== $stroke && 'transparent' !== $stroke && $sw > 0 ) {
				GdEffects::strokeOpen( $local, $points, $this->color( $local, $stroke ), $sw );
				if ( 'transparent' === $fill || '' === $fill ) {
					continue;
				}
			}
			if ( count( $points ) < 6 ) {
				continue;
			}
			if ( is_array( $layer['gradient'] ?? null ) ) {
				$shape = $this->blank( imagesx( $local ), imagesy( $local ) );
				Gd::filledPolygon( $shape, $points, imagecolorallocate( $shape, 255, 255, 255 ) );
				GdEffects::gradientThrough( $local, $shape, $layer['gradient'] );
				imagedestroy( $shape );
			} elseif ( 'transparent' !== $fill && '' !== $fill ) {
				Gd::filledPolygon( $local, $points, $this->color( $local, $fill ) );
			}
			if ( $sub['closed'] && '' !== $stroke && 'transparent' !== $stroke && $sw > 0 ) {
				GdEffects::strokeOpen( $local, array_merge( $points, array( $points[0], $points[1] ) ), $this->color( $local, $stroke ), $sw );
			}
		}
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function text( $local, array $layer, float $kx, float $ky ): void {
		$font = ( $this->font_resolver )( (string) ( $layer['fontFamily'] ?? '' ), (int) ( $layer['fontWeight'] ?? 400 ), (string) ( $layer['fontStyle'] ?? 'normal' ) );
		if ( null === $font || ! function_exists( 'imagettftext' ) ) {
			return;
		}
		$measure  = static function ( string $s ) use ( $font, $layer ): float {
			$box = imagettfbbox( (float) ( $layer['fontSize'] ?? 24 ), 0, $font, $s );
			return false === $box ? 0.0 : (float) ( $box[2] - $box[0] );
		};
		$layout   = TextLayout::layout( $layer, $measure );
		$size     = $layout['fontSize'] * $kx;
		$lh       = $layout['lineHeight'] * $ky;
		$gradient = is_array( $layer['gradient'] ?? null ) ? $layer['gradient'] : null;
		$target   = null !== $gradient ? $this->blank( imagesx( $local ), imagesy( $local ) ) : $local;
		$color    = null !== $gradient ? imagecolorallocate( $target, 255, 255, 255 ) : $this->color( $local, (string) ( $layer['fill'] ?? '#000000' ) );
		$y        = $size * 0.8 + ( $lh - $size ) / 2;
		foreach ( $layout['lines'] as $line ) {
			$box   = imagettfbbox( $size, 0, $font, $line );
			$width = false === $box ? 0.0 : (float) ( $box[2] - $box[0] );
			$x     = TextLayout::alignOffset( (string) ( $layer['align'] ?? 'left' ), $width, imagesx( $local ) );
			imagettftext( $target, $size, 0, (int) round( $x ), (int) round( $y ), $color, $font, $line );
			$y += $lh;
		}
		if ( null !== $gradient ) {
			GdEffects::gradientThrough( $local, $target, $gradient );
			imagedestroy( $target );
		}
	}

	/** Rasterise one layer on its own (used for PDF shadows). */
	public function rasterizeLayer( array $layer, float $dpi ) {
		$this->scale = $dpi / Units::PT_PER_INCH;
		$pw          = (int) ceil( (float) ( $layer['width'] ?? 0 ) * $this->scale );
		$ph          = (int) ceil( (float) ( $layer['height'] ?? 0 ) * $this->scale );
		if ( $pw < 1 || $ph < 1 ) {
			return null;
		}
		$local = $this->blank( $pw, $ph );
		$this->paintLocal( $local, array_diff_key( $layer, array( 'shadow' => 1 ) ), $pw, $ph );
		return $local;
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function image( $local, array $layer, int $pw, int $ph ): void {
		$asset = $this->assets->resolve( (string) ( $layer['assetId'] ?? '' ) );
		if ( null === $asset ) {
			return;
		}
		$source = false;
		$svg    = 'image/svg+xml' === $asset['mime'] ? SvgShapes::parse( (string) file_get_contents( $asset['path'] ), (int) $asset['width'], (int) $asset['height'] ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( null !== $svg && ( $svg['simple'] || ! $this->images->hasImagick() ) ) {
			// Plain vector artwork (stickers, simple clipart) is drawn as paths: sharp at print size, no Imagick needed.
			foreach ( $svg['shapes'] as $shape ) {
				$this->fillPath(
					$local,
					PathData::parse( $shape['d'] ),
					array(
						'fill'        => 'none' === $shape['fill'] ? 'transparent' : $shape['fill'],
						'stroke'      => 'none' === $shape['stroke'] ? '' : $shape['stroke'],
						'strokeWidth' => $shape['stroke_width'],
					),
					$pw / $svg['view_box'][2],
					$ph / $svg['view_box'][3],
					-$svg['view_box'][0],
					-$svg['view_box'][1]
				);
			}
		} else {
			$bytes  = 'image/svg+xml' === $asset['mime'] ? $this->images->thumbnail( $asset['path'], max( $pw, $ph ), 'image/svg+xml' ) : null;
			$source = 'image/svg+xml' === $asset['mime'] ? ( null !== $bytes ? @imagecreatefromstring( $bytes ) : false ) : $this->images->gdLoad( $asset['path'], $asset['mime'] );
			if ( ! Gd::isImage( $source ) ) {
				return;
			}
			$crop = is_array( $layer['crop'] ?? null ) ? $layer['crop'] : array(
				'x' => 0,
				'y' => 0,
				'w' => 1,
				'h' => 1,
			);
			$sw   = imagesx( $source );
			$sh   = imagesy( $source );
			imagealphablending( $local, false );
			imagecopyresampled( $local, $source, 0, 0, (int) round( $sw * (float) $crop['x'] ), (int) round( $sh * (float) $crop['y'] ), $pw, $ph, max( 1, (int) round( $sw * (float) $crop['w'] ) ), max( 1, (int) round( $sh * (float) $crop['h'] ) ) );
			imagealphablending( $local, true );
			imagedestroy( $source );
		}
		if ( is_array( $layer['filters'] ?? null ) && array() !== $layer['filters'] ) {
			GdEffects::applyFilters( $local, $layer['filters'] );
		}
		if ( ! empty( $layer['tint'] ) && 'image/svg+xml' === $asset['mime'] ) {
			list( $r, $g, $b ) = GdEffects::rgba( (string) $layer['tint'] );
			imagealphablending( $local, false );
			for ( $y = 0; $y < $ph; $y++ ) {
				for ( $x = 0; $x < $pw; $x++ ) {
					imagesetpixel( $local, $x, $y, ( imagecolorat( $local, $x, $y ) & 0x7F000000 ) | ( $r << 16 ) | ( $g << 8 ) | $b );
				}
			}
			imagealphablending( $local, true );
		}
		$clip = GdEffects::imageClipPath( $layer, $pw, $ph );
		if ( null !== $clip ) {
			GdEffects::clipToPath( $local, $clip );
		}
		$stroke = (string) ( $layer['stroke'] ?? '' );
		$sw_pt  = (float) ( $layer['strokeWidth'] ?? 0 );
		if ( '' !== $stroke && 'transparent' !== $stroke && $sw_pt > 0 ) {
			$kx = $pw / max( 0.0001, (float) $layer['width'] );
			$this->fillPath(
				$local,
				PathData::parse(
					$clip ?? ShapeFactory::pathFor(
						array(
							'shape'  => 'rect',
							'width'  => $pw,
							'height' => $ph,
						)
					)
				),
				array(
					'fill'        => 'transparent',
					'stroke'      => $stroke,
					'strokeWidth' => $sw_pt,
				),
				1.0,
				1.0
			);
			unset( $kx );
		}
	}
}
