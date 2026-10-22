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
use Visuaro\ProductDesigner\Infrastructure\Font\GlyphOutlines;
use Visuaro\ProductDesigner\Infrastructure\Font\TtfParser;
use Visuaro\ProductDesigner\Infrastructure\Render\AssetResolver;
use Visuaro\ProductDesigner\Infrastructure\Render\FontMetrics;
use Visuaro\ProductDesigner\Infrastructure\Render\LayerTree;
use Visuaro\ProductDesigner\Infrastructure\Render\SvgShapes;
use Visuaro\ProductDesigner\Infrastructure\Render\TextGlyphs;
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

	/** @var array<string, GlyphOutlines|null> Glyph outlines by font path, for text strokes. */
	private array $outlines = array();

	/** Resolution the last render() really used (lower than requested when a huge canvas was scaled down). */
	private float $effective_dpi = 0.0;

	/**
	 * GD's FreeType text functions take the size in points at 96 DPI, so a
	 * size in pixels has to be scaled by 72 / 96 to get glyphs that many
	 * pixels per em.
	 */
	public const GD_POINTS_PER_PIXEL = 0.75;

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
		// A canvas scaled down to fit in memory is tagged with the resolution it really has,
		// so the file still prints at the physical size of the print area.
		$this->effective_dpi = $this->scale * Units::PT_PER_INCH;
		imageresolution( $canvas, (int) round( $this->effective_dpi ), (int) round( $this->effective_dpi ) );
		ob_start();
		imagepng( $canvas, null, 6 );
		$png = (string) ob_get_clean();
		\Visuaro\ProductDesigner\Support\Gd::destroy( $canvas );
		return '' === $png ? null : RasterGuard::withPhys( $png, $this->effective_dpi );
	}

	/** DPI written into the last PNG (equals the requested DPI unless the canvas had to be scaled down). */
	public function effectiveDpi(): float {
		return $this->effective_dpi;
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
			foreach ( LayerTree::children( $layer ) as $child ) {
				$this->layer( $canvas, $child, $ox, $oy );
			}
			return;
		}
		if ( 'field' === ( $layer['type'] ?? '' ) ) {
			$layer = TextLayout::fieldAsText( $layer );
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
		$local = $built[0];
		$dw    = (int) round( imagesx( $local ) / $k );
		$dh    = (int) round( imagesy( $local ) / $k );
		$cx    = ( (float) ( $layer['x'] ?? 0 ) + $w * abs( $sx ) / 2 + $ox ) * $full;
		$cy    = ( (float) ( $layer['y'] ?? 0 ) + $h * abs( $sy ) / 2 + $oy ) * $full;
		if ( 1.0 === $k ) {
			imagecopy( $canvas, $local, (int) round( $cx - $dw / 2 ), (int) round( $cy - $dh / 2 ), 0, 0, $dw, $dh );
		} else {
			imagecopyresampled( $canvas, $local, (int) round( $cx - $dw / 2 ), (int) round( $cy - $dh / 2 ), 0, 0, $dw, $dh, imagesx( $local ), imagesy( $local ) );
		}
		\Visuaro\ProductDesigner\Support\Gd::destroy( $local );
	}

	/**
	 * Paints and transforms one layer on its own transparent image at the current scale.
	 *
	 * @param array<string, mixed> $layer Layer.
	 * @return array{0: mixed, 1: int}|null GD image (resource on PHP 7, GdImage on PHP 8), centred on the layer box, and 0.
	 */
	private function local( array $layer, float $w, float $h, float $sx, float $sy ): ?array {
		$pw = (int) ceil( $w * abs( $sx ) * $this->scale );
		$ph = (int) ceil( $h * abs( $sy ) * $this->scale );
		if ( $pw < 1 || $ph < 1 ) {
			return null;
		}
		list( $pad_x, $pad_y ) = $this->textPadding( $layer, $pw, $ph );
		$local                 = $this->blank( $pw + 2 * $pad_x, $ph + 2 * $pad_y );
		$this->paintLocal( $local, $layer, $pw, $ph, $pad_x, $pad_y );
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
				\Visuaro\ProductDesigner\Support\Gd::destroy( $local );
				$local = $rotated;
				imagesavealpha( $local, true );
			}
		}
		if ( is_array( $layer['shadow'] ?? null ) ) {
			$local = GdEffects::withShadow( $local, $layer['shadow'], $this->scale )[0];
		}
		$opacity = (float) ( $layer['opacity'] ?? 1 );
		if ( $opacity < 1 ) {
			// With blending on, GD composites the filtered pixel over itself and the alpha change is lost.
			imagealphablending( $local, false );
			imagefilter( $local, IMG_FILTER_COLORIZE, 0, 0, 0, (int) round( 127 * ( 1 - max( 0.0, $opacity ) ) ) );
			imagealphablending( $local, true );
		}
		return array( $local, 0 );
	}

	/**
	 * Even padding in pixels around a text layer's box for text that runs past
	 * it (long words, extra lines, arcs, strokes), so nothing the canvas shows
	 * is clipped and the layer centre stays the rotation centre.
	 *
	 * @param array<string, mixed> $layer Layer.
	 * @return array{0: int, 1: int}
	 */
	private function textPadding( array $layer, int $pw, int $ph ): array {
		if ( in_array( $layer['type'] ?? '', array( 'shape', 'path' ), true ) ) {
			// Strokes are centred on the outline, so half of an edge stroke lies outside the box.
			$stroke = (string) ( $layer['stroke'] ?? '' );
			$sw     = (float) ( $layer['strokeWidth'] ?? 0 );
			$line   = 'line' === ( $layer['shape'] ?? '' ) ? (float) ( $layer['height'] ?? 0 ) : 0.0;
			if ( ( ! self::paints( $stroke ) || $sw <= 0 ) && $line <= 0 ) {
				return array( 0, 0 );
			}
			$pad = (int) ceil( max( $sw, $line ) / 2 * $pw / max( 0.0001, (float) ( $layer['width'] ?? 0 ) ) ) + 1;
			return array( $pad, $pad );
		}
		if ( 'text' !== ( $layer['type'] ?? '' ) ) {
			return array( 0, 0 );
		}
		$w      = max( 0.0001, (float) ( $layer['width'] ?? 0 ) );
		$h      = max( 0.0001, (float) ( $layer['height'] ?? 0 ) );
		$parser = FontMetrics::parser( $this->fontPath( $layer ) );
		$placed = TextGlyphs::place( $layer, $parser );
		$extra  = (float) ( $layer['strokeWidth'] ?? 0 ) / 2 + FontMetrics::boldStroke( $placed['fontSize'] ) + 1;
		list( $over_x, $over_y ) = TextGlyphs::overflow( $placed, $w, $h, $extra );
		$kx     = $pw / $w;
		$ky     = $ph / $h;
		return array( (int) ceil( min( $over_x, 3 * $w ) * $kx ), (int) ceil( min( $over_y, 3 * $h ) * $ky ) );
	}

	/** @param array<string, mixed> $layer Layer. */
	private function fontPath( array $layer ): ?string {
		return ( $this->font_resolver )( (string) ( $layer['fontFamily'] ?? '' ), (int) ( $layer['fontWeight'] ?? 400 ), (string) ( $layer['fontStyle'] ?? 'normal' ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function paintLocal( $local, array $layer, int $pw, int $ph, int $pad_x = 0, int $pad_y = 0 ): void {
		if ( 'field' === ( $layer['type'] ?? '' ) ) {
			$layer = TextLayout::fieldAsText( $layer );
		}
		$type = (string) ( $layer['type'] ?? '' );
		$kx   = $pw / max( 0.0001, (float) $layer['width'] );
		$ky   = $ph / max( 0.0001, (float) $layer['height'] );
		switch ( (string) $type ) {
			case 'shape':
				$this->fillPath( $local, PathData::parse( ShapeFactory::pathFor( $layer ) ), $layer, $kx, $ky, 0.0, 0.0, $pad_x, $pad_y );
				break;
			case 'path':
				$vb = $layer['viewBox'] ?? array( 0, 0, $layer['width'], $layer['height'] );
				$this->fillPath( $local, PathData::parse( (string) ( $layer['d'] ?? '' ) ), $layer, $pw / max( 0.0001, (float) $vb[2] ), $ph / max( 0.0001, (float) $vb[3] ), - (float) $vb[0], - (float) $vb[1], $pad_x, $pad_y );
				break;
			case 'text':
				$this->text( $local, $layer, $kx, $ky, $pad_x, $pad_y );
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
				if ( ! empty( $layer['showText'] ) ) {
					$this->barcodeText( $local, $layer, $kx, $ky );
				}
				break;
		}
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function fillPath( $local, PathData $path, array $layer, float $kx, float $ky, float $tx = 0.0, float $ty = 0.0, int $ox = 0, int $oy = 0 ): void {
		$fill   = (string) ( $layer['fill'] ?? 'transparent' );
		$stroke = (string) ( $layer['stroke'] ?? '' );
		$sw     = (float) ( $layer['strokeWidth'] ?? 0 ) * $kx;
		foreach ( $path->subpaths( 16 ) as $sub ) {
			$points = array();
			foreach ( $sub['points'] as list( $x, $y ) ) {
				$points[] = ( $x + $tx ) * $kx + $ox;
				$points[] = ( $y + $ty ) * $ky + $oy;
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
				\Visuaro\ProductDesigner\Support\Gd::destroy( $shape );
			} elseif ( 'transparent' !== $fill && '' !== $fill ) {
				Gd::filledPolygon( $local, $points, $this->color( $local, $fill ) );
			}
			if ( $sub['closed'] && '' !== $stroke && 'transparent' !== $stroke && $sw > 0 ) {
				GdEffects::strokeOpen( $local, array_merge( $points, array( $points[0], $points[1] ) ), $this->color( $local, $stroke ), $sw );
			}
		}
	}

	/**
	 * Text painted like the canvas: stroke first (centred on the outline), then
	 * the fill or gradient, then the underline in the fill paint. Glyphs are
	 * placed one by one from the font's advances so letter spacing, alignment
	 * and wrapping match the PDF; curved text is placed along its arc.
	 *
	 * @param array<string, mixed> $layer Layer.
	 */
	private function text( $local, array $layer, float $kx, float $ky, int $ox = 0, int $oy = 0 ): void {
		$font = $this->fontPath( $layer );
		if ( null === $font || ! function_exists( 'imagettftext' ) ) {
			return;
		}
		$parser   = FontMetrics::parser( $font );
		$placed   = TextGlyphs::place( $layer, $parser );
		$synth    = FontMetrics::synthesis( $parser, (int) ( $layer['fontWeight'] ?? 400 ), (string) ( $layer['fontStyle'] ?? 'normal' ) );
		$size     = $placed['fontSize'];
		$bold     = $synth['bold'] ? FontMetrics::boldStroke( $size ) : 0.0;
		$gradient = ! $placed['curved'] && is_array( $layer['gradient'] ?? null ) ? $layer['gradient'] : null;
		$fill     = (string) ( $layer['fill'] ?? '#000000' );
		$stroke   = (string) ( $layer['stroke'] ?? '' );
		$sw       = (float) ( $layer['strokeWidth'] ?? 0 );
		$paints   = null !== $gradient || self::paints( $fill );
		$pen      = array( $kx, $ky, $ox, $oy, $size );
		if ( ! $placed['curved'] && self::paints( $stroke ) && $sw > 0 ) {
			$color = $this->color( $local, $stroke );
			foreach ( $placed['glyphs'] as $glyph ) {
				$this->strokeGlyph( $local, $font, $parser, $glyph, $pen, $color, ( $sw + $bold ) * $kx );
			}
			if ( ! $paints && null === $this->glyphOutlines( $font, $parser ) ) {
				$this->punchGlyphs( $local, $font, $placed['glyphs'], $pen );
			}
		}
		if ( ! $paints ) {
			return;
		}
		$target = null !== $gradient ? $this->blank( imagesx( $local ), imagesy( $local ) ) : $local;
		$color  = null !== $gradient ? imagecolorallocate( $target, 255, 255, 255 ) : $this->color( $local, $fill );
		foreach ( $placed['glyphs'] as $glyph ) {
			$this->fillGlyph( $target, $font, $glyph, $pen, $color );
			if ( $bold > 0 ) {
				$this->strokeGlyph( $target, $font, $parser, $glyph, $pen, $color, $bold * $kx );
			}
		}
		foreach ( $placed['rules'] as list( $x, $y, $w, $h ) ) {
			imagefilledrectangle( $target, (int) round( $ox + $x * $kx ), (int) round( $oy + $y * $ky ), max( (int) round( $ox + $x * $kx ), (int) round( $ox + ( $x + $w ) * $kx ) - 1 ), max( (int) round( $oy + $y * $ky ), (int) round( $oy + ( $y + $h ) * $ky ) - 1 ), $color );
		}
		if ( null !== $gradient ) {
			GdEffects::gradientThrough( $local, $target, $gradient, array( $ox, $oy, imagesx( $local ) - 2 * $ox, imagesy( $local ) - 2 * $oy ) );
			\Visuaro\ProductDesigner\Support\Gd::destroy( $target );
		}
	}

	/** True when a colour value paints something. */
	private static function paints( string $color ): bool {
		return '' !== $color && 'transparent' !== $color && 'none' !== $color;
	}

	/**
	 * Pixel position of a glyph origin.
	 *
	 * @param array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}} $glyph Glyph.
	 * @param array{0: float, 1: float, 2: int, 3: int, 4: float}                                                                     $pen   kx, ky, ox, oy, font size.
	 * @return array{0: float, 1: float}
	 */
	private static function origin( array $glyph, array $pen ): array {
		return array( $pen[2] + $glyph['matrix'][4] * $pen[0], $pen[3] + $glyph['matrix'][5] * $pen[1] );
	}

	/**
	 * @param array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}} $glyph Glyph.
	 * @param array{0: float, 1: float, 2: int, 3: int, 4: float}                                                                     $pen   kx, ky, ox, oy, font size.
	 */
	private function fillGlyph( $image, string $font, array $glyph, array $pen, int $color, float $dx = 0.0, float $dy = 0.0 ): void {
		if ( '' === trim( $glyph['char'] ) ) {
			return;
		}
		list( $x, $y ) = self::origin( $glyph, $pen );
		imagettftext( $image, $pen[4] * $pen[0] * self::GD_POINTS_PER_PIXEL, -rad2deg( $glyph['angle'] ), (int) round( $x + $dx ), (int) round( $y + $dy ), $color, $font, $glyph['char'] );
	}

	/**
	 * Strokes a glyph outline centred on its edge. Uses the TrueType outlines;
	 * for fonts without them (CFF) the glyph is drawn around a circle instead,
	 * which gives the outer half of the stroke.
	 *
	 * @param array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}} $glyph Glyph.
	 * @param array{0: float, 1: float, 2: int, 3: int, 4: float}                                                                     $pen   kx, ky, ox, oy, font size.
	 */
	private function strokeGlyph( $image, string $font, ?TtfParser $parser, array $glyph, array $pen, int $color, float $width ): void {
		if ( '' === trim( $glyph['char'] ) || $width <= 0 ) {
			return;
		}
		$outlines = $this->glyphOutlines( $font, $parser );
		if ( null === $outlines || null === $parser ) {
			$r = $width / 2;
			for ( $i = 0; $i < 16; $i++ ) {
				$this->fillGlyph( $image, $font, $glyph, $pen, $color, $r * cos( M_PI * $i / 8 ), $r * sin( M_PI * $i / 8 ) );
			}
			return;
		}
		$d = $outlines->path( $parser->glyphId( (int) mb_ord( $glyph['char'], 'UTF-8' ) ) );
		if ( '' === $d ) {
			return;
		}
		$s = $pen[4] / $parser->unitsPerEm;
		$m = $glyph['matrix'];
		foreach ( PathData::parse( $d )->flatten( 6 ) as $poly ) {
			$points = array();
			foreach ( $poly as list( $gx, $gy ) ) {
				$lx       = $m[0] * $gx * $s - $m[2] * $gy * $s + $m[4];
				$ly       = $m[1] * $gx * $s - $m[3] * $gy * $s + $m[5];
				$points[] = $pen[2] + $lx * $pen[0];
				$points[] = $pen[3] + $ly * $pen[1];
			}
			if ( count( $points ) >= 4 ) {
				$points[] = $points[0];
				$points[] = $points[1];
				GdEffects::strokeOpen( $image, $points, $color, $width );
			}
		}
	}

	/**
	 * Clears the glyph interiors again (outline only text drawn with the circle fallback).
	 *
	 * @param list<array{char: string, advance: float, angle: float, matrix: array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}}> $glyphs Glyphs.
	 * @param array{0: float, 1: float, 2: int, 3: int, 4: float}                                                                                $pen    kx, ky, ox, oy, font size.
	 */
	private function punchGlyphs( $image, string $font, array $glyphs, array $pen ): void {
		$w    = imagesx( $image );
		$h    = imagesy( $image );
		$mask = $this->blank( $w, $h );
		$ink  = imagecolorallocate( $mask, 255, 255, 255 );
		foreach ( $glyphs as $glyph ) {
			$this->fillGlyph( $mask, $font, $glyph, $pen, $ink );
		}
		imagealphablending( $image, false );
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$m = 127 - ( ( imagecolorat( $mask, $x, $y ) >> 24 ) & 0x7F );
				if ( $m <= 0 ) {
					continue;
				}
				$c = imagecolorat( $image, $x, $y );
				$a = ( $c >> 24 ) & 0x7F;
				imagesetpixel( $image, $x, $y, ( $c & 0xFFFFFF ) | ( min( 127, $a + $m ) << 24 ) );
			}
		}
		imagealphablending( $image, true );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $mask );
	}

	/** TrueType outlines for a font, or null for CFF fonts and unreadable files. */
	private function glyphOutlines( string $font, ?TtfParser $parser ): ?GlyphOutlines {
		if ( ! array_key_exists( $font, $this->outlines ) ) {
			$outlines                = null !== $parser ? new GlyphOutlines( $parser ) : null;
			$this->outlines[ $font ] = null !== $outlines && $outlines->available() ? $outlines : null;
		}
		return $this->outlines[ $font ];
	}

	/** Human readable line under a barcode, centred with its baseline at 97% of the height like the editor. */
	private function barcodeText( $local, array $layer, float $kx, float $ky ): void {
		$font = ( $this->font_resolver )( 'monospace', 400, 'normal' );
		if ( null === $font || ! function_exists( 'imagettftext' ) ) {
			return;
		}
		$size  = (float) ( $layer['height'] ?? 0 ) * 0.15;
		$data  = (string) ( $layer['data'] ?? '' );
		$width = FontMetrics::width( FontMetrics::parser( $font ), $data, $size );
		$glyph = array(
			'char'    => $data,
			'advance' => $width,
			'angle'   => 0.0,
			'matrix'  => array( 1.0, 0.0, 0.0, 1.0, ( (float) ( $layer['width'] ?? 0 ) - $width ) / 2, (float) ( $layer['height'] ?? 0 ) * 0.97 ),
		);
		$this->fillGlyph( $local, $font, $glyph, array( $kx, $ky, 0, 0, $size ), $this->color( $local, (string) ( $layer['color'] ?? '#000000' ) ) );
	}

	/** Rasterise one layer on its own (used for PDF shadows). */
	public function rasterizeLayer( array $layer, float $dpi ) {
		if ( 'field' === ( $layer['type'] ?? '' ) ) {
			$layer = TextLayout::fieldAsText( $layer );
		}
		$this->scale = $dpi / Units::PT_PER_INCH;
		$pw          = (int) ceil( (float) ( $layer['width'] ?? 0 ) * $this->scale );
		$ph          = (int) ceil( (float) ( $layer['height'] ?? 0 ) * $this->scale );
		if ( $pw < 1 || $ph < 1 ) {
			return null;
		}
		list( $pad_x, $pad_y ) = $this->textPadding( $layer, $pw, $ph );
		$local                 = $this->blank( $pw + 2 * $pad_x, $ph + 2 * $pad_y );
		$this->paintLocal( $local, array_diff_key( $layer, array( 'shadow' => 1 ) ), $pw, $ph, $pad_x, $pad_y );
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
		$crop   = is_array( $layer['crop'] ?? null ) ? $layer['crop'] : array(
			'x' => 0,
			'y' => 0,
			'w' => 1,
			'h' => 1,
		);
		if ( null !== $svg && ( $svg['simple'] || ! $this->images->hasImagick() ) ) {
			// Plain vector artwork (stickers, simple clipart) is drawn as paths: sharp at print size, no Imagick needed.
			$vb = $svg['view_box'];
			$cw = max( 0.001, (float) ( $crop['w'] ?? 1 ) );
			$ch = max( 0.001, (float) ( $crop['h'] ?? 1 ) );
			foreach ( $svg['shapes'] as $shape ) {
				$this->fillPath(
					$local,
					PathData::parse( $shape['d'] ),
					array(
						'fill'        => 'none' === $shape['fill'] ? 'transparent' : $shape['fill'],
						'stroke'      => 'none' === $shape['stroke'] ? '' : $shape['stroke'],
						'strokeWidth' => $shape['stroke_width'],
					),
					$pw / ( $vb[2] * $cw ),
					$ph / ( $vb[3] * $ch ),
					-$vb[0] - (float) ( $crop['x'] ?? 0 ) * $vb[2],
					-$vb[1] - (float) ( $crop['y'] ?? 0 ) * $vb[3]
				);
			}
		} else {
			$bytes  = 'image/svg+xml' === $asset['mime'] ? $this->images->thumbnail( $asset['path'], max( $pw, $ph ), 'image/svg+xml' ) : null;
			$source = 'image/svg+xml' === $asset['mime'] ? ( null !== $bytes ? @imagecreatefromstring( $bytes ) : false ) : $this->images->gdLoad( $asset['path'], $asset['mime'] );
			if ( ! Gd::isImage( $source ) ) {
				return;
			}
			$sw   = imagesx( $source );
			$sh   = imagesy( $source );
			imagealphablending( $local, false );
			imagecopyresampled( $local, $source, 0, 0, (int) round( $sw * (float) $crop['x'] ), (int) round( $sh * (float) $crop['y'] ), $pw, $ph, max( 1, (int) round( $sw * (float) $crop['w'] ) ), max( 1, (int) round( $sh * (float) $crop['h'] ) ) );
			imagealphablending( $local, true );
			\Visuaro\ProductDesigner\Support\Gd::destroy( $source );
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
