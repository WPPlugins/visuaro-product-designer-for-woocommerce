<?php
/**
 * Vector PDF print file writer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Pdf;

use Visuaro\ProductDesigner\Support\Gd;
use Visuaro\ProductDesigner\Domain\Design\BlendMode;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\Generator\Code128Encoder;
use Visuaro\ProductDesigner\Domain\Generator\QrCodeEncoder;
use Visuaro\ProductDesigner\Domain\PrintArea\AreaShape;
use Visuaro\ProductDesigner\Infrastructure\Render\Effects\GdEffects;
use Visuaro\ProductDesigner\Infrastructure\Render\Effects\PdfEffects;
use Visuaro\ProductDesigner\Infrastructure\Render\Effects\SvgEffects;
use Visuaro\ProductDesigner\Support\TempFile;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\Transform\PathData;
use Visuaro\ProductDesigner\Domain\Transform\ShapeFactory;
use Visuaro\ProductDesigner\Infrastructure\Render\AssetResolver;
use Visuaro\ProductDesigner\Infrastructure\Render\CurvedText;
use Visuaro\ProductDesigner\Infrastructure\Render\FontMetrics;
use Visuaro\ProductDesigner\Infrastructure\Render\LayerTree;
use Visuaro\ProductDesigner\Infrastructure\Render\TextLayout;
use Visuaro\ProductDesigner\Infrastructure\Font\TtfParser;
use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * Writes a single page PDF whose MediaBox is the print area plus bleed, with
 * TrimBox and BleedBox set, live vector paths, live text with embedded
 * TrueType fonts and pass-through JPEG data, in RGB.
 *
 * Extensions can adjust the output through $hooks:
 *  - color:   callable( string $hex, bool $stroke ): ?string, a complete PDF
 *             color operator (for example "0 0.5 1 0 k") or null for RGB;
 *  - overlay: callable( float $width, float $height, float $bleed, float $slug ): string,
 *             page content drawn above the artwork, with the origin at the
 *             bleed box corner (PDF y up);
 *  - slug:    callable(): float, extra page margin outside the bleed box for
 *             marks and labels (MediaBox grows, BleedBox and TrimBox stay);
 *  - finish:  callable( PdfObjectWriter $pdf, array $catalog, array $info ): array,
 *             returns the catalog and info dictionaries (for example to add an
 *             output intent);
 *  - resources: callable( PdfObjectWriter $pdf ): array<string, array<string, string>>,
 *             extra page resources by kind (for example a spot colour under
 *             ColorSpace) for the overlay to use;
 *  - halftone: callable(): ?array{frequency: float, angle: float, spot?: string},
 *             a type 1 halftone screen set for the whole page through the
 *             graphics state (screen print film positives).
 */
final class PdfWriter {

	private AssetResolver $assets;
	private $font_resolver;
	private bool $mirror = false;
	private $rasterizer  = null;

	/** @var array<string, callable> */
	private array $hooks = array();
	private PdfObjectWriter $pdf;

	private FontEmbedder $fonts;

	private ImageEmbedder $images;

	/** @var array<string, int> */
	private array $gstates = array();

	private string $content = '';

	private PdfEffects $effects;

	/**
	 * @param callable                $font_resolver Family, weight, style to TTF path.
	 * @param callable|null           $rasterizer    Renders a layer for shadows.
	 * @param array<string, callable> $hooks         See the class description.
	 */
	public function __construct( AssetResolver $assets, $font_resolver, bool $mirror = false, $rasterizer = null, array $hooks = array() ) {
		$this->assets        = $assets;
		$this->font_resolver = $font_resolver;
		$this->mirror        = $mirror;
		$this->rasterizer    = $rasterizer;
		$this->hooks         = array_filter( $hooks, 'is_callable' );
		$this->pdf           = new PdfObjectWriter();
		$this->effects       = new PdfEffects( $this->pdf, fn( string $hex ): string => $this->rgbComponents( $hex ) );
		$this->fonts         = new FontEmbedder( $this->pdf );
		$this->images        = new ImageEmbedder( $this->pdf );
	}

	public function write( DesignDocument $document, string $view_id, PrintArea $area, string $title = 'Design' ): string {
		$view   = $document->view( $view_id ) ?? array( 'layers' => array() );
		$bleed  = $area->bleedPt();
		$width  = $area->widthPt() + 2 * $bleed;
		$height = $area->heightPt() + 2 * $bleed;
		$slug   = isset( $this->hooks['slug'] ) ? max( 0.0, (float) ( $this->hooks['slug'] )() ) : 0.0;

		$this->content = sprintf( "q\n1 0 0 -1 %s %s cm\n", PdfObjectWriter::number( $slug ), PdfObjectWriter::number( $height + $slug ) );
		if ( $slug > 0 ) {
			// Artwork stays inside the bleed box; the slug only carries marks.
			$this->content .= sprintf( "0 0 %s %s re W n\n", PdfObjectWriter::number( $width ), PdfObjectWriter::number( $height ) );
		}
		if ( $this->mirror ) {
			$this->content .= sprintf( "-1 0 0 1 %s 0 cm\n", PdfObjectWriter::number( $width ) );
		}
		$this->content .= $this->halftone();
		$this->content .= sprintf( "1 0 0 1 %s %s cm\n", PdfObjectWriter::number( $bleed ), PdfObjectWriter::number( $bleed ) );
		$outline        = AreaShape::pathPt( $area, $bleed );
		if ( null !== $outline ) {
			$this->content .= $this->pathOps( PathData::parse( $outline ) ) . "W n\n";
		}
		if ( ! empty( $view['background'] ) && 'transparent' !== $view['background'] ) {
			$this->content .= $this->fillColor( (string) $view['background'] ) . sprintf( "%s %s %s %s re f\n", PdfObjectWriter::number( -$bleed ), PdfObjectWriter::number( -$bleed ), PdfObjectWriter::number( $width ), PdfObjectWriter::number( $height ) );
		}
		foreach ( $view['layers'] ?? array() as $layer ) {
			$this->layer( $layer );
		}
		$this->content .= "Q\n";
		if ( isset( $this->hooks['overlay'] ) ) {
			$overlay        = (string) ( $this->hooks['overlay'] )( $width, $height, $bleed, $slug );
			$this->content .= $slug > 0 && '' !== $overlay ? sprintf( "q\n1 0 0 1 %s %s cm\n%sQ\n", PdfObjectWriter::number( $slug ), PdfObjectWriter::number( $slug ), $overlay ) : $overlay;
		}

		$content_id = $this->pdf->addStream( $this->content );
		$font_res   = $this->fonts->finalise();
		$image_res  = $this->images->resources();
		$gs_res     = array();
		foreach ( $this->gstates as $key => $id ) {
			$gs_res[ $key ] = $id . ' 0 R';
		}
		$entries = array(
			'Font'      => $font_res,
			'XObject'   => $image_res,
			'ExtGState' => $this->pdf->dict( $gs_res ),
			'Shading'   => $this->effects->resources(),
			'ProcSet'   => '[/PDF /Text /ImageC]',
		);
		foreach ( isset( $this->hooks['resources'] ) ? (array) ( $this->hooks['resources'] )( $this->pdf ) : array() as $kind => $named ) {
			if ( ! isset( $entries[ $kind ] ) && is_array( $named ) ) {
				$entries[ $kind ] = $this->pdf->dict( $named );
			}
		}
		$resources = $this->pdf->dict( $entries );
		$pages_id  = $this->pdf->reserve();
		$media     = sprintf( '[0 0 %s %s]', PdfObjectWriter::number( $width + 2 * $slug ), PdfObjectWriter::number( $height + 2 * $slug ) );
		$box       = sprintf( '[%s %s %s %s]', PdfObjectWriter::number( $slug ), PdfObjectWriter::number( $slug ), PdfObjectWriter::number( $width + $slug ), PdfObjectWriter::number( $height + $slug ) );
		$trim      = sprintf( '[%s %s %s %s]', PdfObjectWriter::number( $bleed + $slug ), PdfObjectWriter::number( $bleed + $slug ), PdfObjectWriter::number( $width - $bleed + $slug ), PdfObjectWriter::number( $height - $bleed + $slug ) );
		$page_id   = $this->pdf->add(
			$this->pdf->dict(
				array(
					'Type'      => '/Page',
					'Parent'    => $pages_id . ' 0 R',
					'MediaBox'  => $media,
					'BleedBox'  => $box,
					'TrimBox'   => $trim,
					'Resources' => $resources,
					'Contents'  => $content_id . ' 0 R',
				)
			)
		);
		$this->pdf->set(
			$pages_id,
			$this->pdf->dict(
				array(
					'Type'  => '/Pages',
					'Kids'  => '[' . $page_id . ' 0 R]',
					'Count' => '1',
				)
			)
		);

		$catalog = array(
			'Type'  => '/Catalog',
			'Pages' => $pages_id . ' 0 R',
		);
		$info    = array(
			'Producer'     => PdfObjectWriter::string( 'Visuaro Product Designer ' . VISUARO_VERSION ),
			'Title'        => PdfObjectWriter::string( $title ),
			'CreationDate' => PdfObjectWriter::string( 'D:' . gmdate( 'YmdHis' ) . 'Z' ),
			'Trapped'      => '/False',
		);
		if ( isset( $this->hooks['finish'] ) ) {
			list( $catalog, $info ) = ( $this->hooks['finish'] )( $this->pdf, $catalog, $info );
		}
		return $this->pdf->render( $this->pdf->add( $this->pdf->dict( $catalog ) ), $this->pdf->add( $this->pdf->dict( $info ) ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function layer( array $layer ): void {
		if ( false === ( $layer['visible'] ?? true ) ) {
			return;
		}
		$type = (string) ( $layer['type'] ?? '' );
		if ( 'group' === $type ) {
			// Like the editor: a group only passes its opacity and blend mode on to its children.
			foreach ( LayerTree::children( $layer ) as $child ) {
				$this->layer( $child );
			}
			return;
		}
		$this->content .= "q\n" . $this->transform( $layer ) . $this->graphicsState( $layer );
		if ( is_array( $layer['shadow'] ?? null ) && null !== $this->rasterizer && 'group' !== $type ) {
			$this->shadow( $layer );
		}
		switch ( (string) $type ) {
			case 'shape':
				$this->path( PathData::parse( ShapeFactory::pathFor( $layer ) ), $layer, 'nonzero' );
				break;
			case 'path':
				$vb             = $layer['viewBox'] ?? array( 0, 0, $layer['width'], $layer['height'] );
				$this->content .= sprintf( "%s 0 0 %s %s %s cm\n", PdfObjectWriter::number( (float) $layer['width'] / max( 0.0001, (float) $vb[2] ) ), PdfObjectWriter::number( (float) $layer['height'] / max( 0.0001, (float) $vb[3] ) ), PdfObjectWriter::number( - (float) $vb[0] ), PdfObjectWriter::number( - (float) $vb[1] ) );
				$this->path( PathData::parse( (string) ( $layer['d'] ?? '' ) ), $layer, (string) ( $layer['fillRule'] ?? 'nonzero' ) );
				break;
			case 'text':
				$this->text( $layer );
				break;
			case 'field':
				$this->text( TextLayout::fieldAsText( $layer ) );
				break;
			case 'image':
			case 'placeholder':
				$this->image( $layer );
				break;
			case 'qrcode':
				$this->content .= PdfCodes::qr( $layer, fn( string $hex ): string => $this->fillColor( $hex ) );
				break;
			case 'barcode':
				$this->content .= PdfCodes::barcode( $layer, fn( string $hex ): string => $this->fillColor( $hex ) );
				if ( ! empty( $layer['showText'] ) ) {
					$this->barcodeText( $layer );
				}
				break;
		}
		$this->content .= "Q\n";
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function transform( array $layer ): string {
		$x     = (float) ( $layer['x'] ?? 0 );
		$y     = (float) ( $layer['y'] ?? 0 );
		$w     = (float) ( $layer['width'] ?? 0 );
		$h     = (float) ( $layer['height'] ?? 0 );
		$sx    = (float) ( $layer['scaleX'] ?? 1 );
		$sy    = (float) ( $layer['scaleY'] ?? 1 );
		$fx    = ! empty( $layer['flipX'] ) ? -1 : 1;
		$fy    = ! empty( $layer['flipY'] ) ? -1 : 1;
		$angle = deg2rad( (float) ( $layer['rotation'] ?? 0 ) );
		$cx    = $w * abs( $sx ) / 2;
		$cy    = $h * abs( $sy ) / 2;
		$cos   = cos( $angle );
		$sin   = sin( $angle );
		$n     = array( PdfObjectWriter::class, 'number' );
		return sprintf(
			"1 0 0 1 %s %s cm\n%s %s %s %s %s %s cm\n%s 0 0 %s %s %s cm\n",
			$n( $x + $cx ),
			$n( $y + $cy ),
			$n( $cos ),
			$n( $sin ),
			$n( -$sin ),
			$n( $cos ),
			'0',
			'0',
			$n( $sx * $fx ),
			$n( $sy * $fy ),
			$n( -$w / 2 * $fx ),
			$n( -$h / 2 * $fy )
		);
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function graphicsState( array $layer ): string {
		$opacity = (float) ( $layer['opacity'] ?? 1 );
		$blend   = BlendMode::tryFrom( (string) ( $layer['blendMode'] ?? 'normal' ) ) ?? BlendMode::Normal();
		if ( $opacity >= 1 && BlendMode::Normal() === $blend ) {
			return '';
		}
		$key = 'GS' . str_replace( '.', '', PdfObjectWriter::number( $opacity ) ) . $blend->pdfName();
		if ( ! isset( $this->gstates[ $key ] ) ) {
			$this->gstates[ $key ] = $this->pdf->add(
				$this->pdf->dict(
					array(
						'Type' => '/ExtGState',
						'CA'   => PdfObjectWriter::number( $opacity ),
						'ca'   => PdfObjectWriter::number( $opacity ),
						'BM'   => '/' . $blend->pdfName(),
					)
				)
			);
		}
		return '/' . $key . " gs\n";
	}

	private function fillColor( string $hex ): string {
		$custom = isset( $this->hooks['color'] ) ? ( $this->hooks['color'] )( $hex, false ) : null;
		if ( is_string( $custom ) && '' !== $custom ) {
			return $custom . "\n";
		}
		$rgb = \Visuaro\ProductDesigner\Domain\Color\Rgb::fromHex( $hex );
		if ( null === $rgb ) {
			return '';
		}
		return sprintf( "%s %s %s rg\n", PdfObjectWriter::number( $rgb->r / 255 ), PdfObjectWriter::number( $rgb->g / 255 ), PdfObjectWriter::number( $rgb->b / 255 ) );
	}

	private function strokeColor( string $hex ): string {
		$custom = isset( $this->hooks['color'] ) ? ( $this->hooks['color'] )( $hex, true ) : null;
		if ( is_string( $custom ) && '' !== $custom ) {
			return $custom . "\n";
		}
		$rgb = \Visuaro\ProductDesigner\Domain\Color\Rgb::fromHex( $hex );
		if ( null === $rgb ) {
			return '';
		}
		return sprintf( "%s %s %s RG\n", PdfObjectWriter::number( $rgb->r / 255 ), PdfObjectWriter::number( $rgb->g / 255 ), PdfObjectWriter::number( $rgb->b / 255 ) );
	}


	private function pathOps( PathData $path ): string {
		$ops = '';
		foreach ( $path->segments() as list( $cmd, $v ) ) {
			$nums = implode( ' ', array_map( array( PdfObjectWriter::class, 'number' ), $v ) );
			switch ( (string) $cmd ) {
				case 'M':
					$ops .= $nums . " m
";
					break;
				case 'L':
					$ops .= $nums . " l
";
					break;
				case 'C':
					$ops .= $nums . " c
";
					break;
				case 'Z':
					$ops .= "h
";
					break;
			}
		}
		return $ops;
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function path( PathData $path, array $layer, string $rule ): void {
		$ops = $this->pathOps( $path );
		if ( '' === $ops ) {
			return;
		}
		$fill   = (string) ( $layer['fill'] ?? 'transparent' );
		$stroke = (string) ( $layer['stroke'] ?? '' );
		$sw     = (float) ( $layer['strokeWidth'] ?? 0 );
		if ( is_array( $layer['gradient'] ?? null ) ) {
			$this->content .= $this->effects->gradientFill( $ops, $layer['gradient'], (float) ( $layer['width'] ?? 0 ), (float) ( $layer['height'] ?? 0 ), 'evenodd' === $rule );
			$fill           = 'transparent';
		}
		$has_fill       = 'transparent' !== $fill && '' !== $fill;
		$has_stroke     = '' !== $stroke && 'transparent' !== $stroke && $sw > 0;
		$this->content .= ( $has_fill ? $this->fillColor( $fill ) : '' ) . ( $has_stroke ? $this->strokeColor( $stroke ) . PdfObjectWriter::number( $sw ) . ' w 1 j ' . ( 'path' === ( $layer['type'] ?? '' ) ? '1' : '0' ) . " J\n" : '' ) . $ops;
		$star           = 'evenodd' === $rule ? '*' : '';
		$this->content .= ( $has_fill && $has_stroke ? 'B' . $star : ( $has_fill ? 'f' . $star : ( $has_stroke ? 'S' : 'n' ) ) ) . "\n";
	}

	/**
	 * Live text painted the way the canvas does it: the stroke first, centred on
	 * the glyph outline with round joins, then the fill (solid or gradient) on
	 * top, then the underline in the fill paint. Nothing is painted for a
	 * transparent fill, so "outline only" text never falls back to black.
	 *
	 * @param array<string, mixed> $layer Layer.
	 */
	private function text( array $layer ): void {
		$family = (string) ( $layer['fontFamily'] ?? 'sans-serif' );
		$weight = (int) ( $layer['fontWeight'] ?? 400 );
		$style  = (string) ( $layer['fontStyle'] ?? 'normal' );
		$path   = ( $this->font_resolver )( $family, $weight, $style );
		$key    = $this->fonts->register( $family, $path );
		$parser = $this->fonts->parser( $key );
		$synth  = FontMetrics::synthesis( $parser, $weight, $style );
		if ( CurvedText::applies( $layer ) ) {
			$this->curvedText( $layer, $key, $parser, $synth );
			return;
		}
		$size     = (float) ( $layer['fontSize'] ?? 24 );
		$spacing  = (float) ( $layer['letterSpacing'] ?? 0 );
		$layout   = TextLayout::layout( $layer, fn( string $s ): float => $this->fonts->encode( $key, $s )['width'] / 1000 * $size + max( 0, mb_strlen( $s ) - 1 ) * $spacing );
		$size     = $layout['fontSize'];
		$lh       = $layout['lineHeight'];
		$skew     = $synth['italic'] ? FontMetrics::OBLIQUE_SKEW : 0.0;
		$bold     = $synth['bold'] ? FontMetrics::boldStroke( $size ) : 0.0;
		$gradient = is_array( $layer['gradient'] ?? null ) ? $layer['gradient'] : null;
		$fill     = (string) ( $layer['fill'] ?? '#000000' );
		$fill_op  = null === $gradient && self::paints( $fill ) ? $this->fillColor( $fill ) : '';
		$stroke   = (string) ( $layer['stroke'] ?? '' );
		$sw       = (float) ( $layer['strokeWidth'] ?? 0 );
		$runs     = '';
		$rules    = '';
		$baseline = $size * FontMetrics::ASCENT + ( $lh - $size ) / 2;
		$n        = array( PdfObjectWriter::class, 'number' );
		foreach ( $layout['lines'] as $line ) {
			$encoded = $this->fonts->encode( $key, $line );
			$width   = $encoded['width'] / 1000 * $size + max( 0, mb_strlen( $line ) - 1 ) * $spacing;
			$x       = TextLayout::alignOffset( (string) ( $layer['align'] ?? 'left' ), $width, (float) ( $layer['width'] ?? 0 ) );
			$runs   .= sprintf( "1 0 %s -1 %s %s Tm\n%s Tj\n", $n( $skew ), $n( $x ), $n( $baseline ), $encoded['text'] );
			if ( ! empty( $layer['underline'] ) ) {
				$rules .= sprintf( "%s %s %s %s re\n", $n( $x ), $n( $baseline + $size * 0.08 ), $n( $width ), $n( max( 1.0, $size / 14 ) ) );
			}
			$baseline += $lh;
		}
		if ( '' === $runs ) {
			return;
		}
		$font = sprintf( "/%s %s Tf\n%s Tc\n", $key, $n( $size ), $n( $spacing ) );
		if ( self::paints( $stroke ) && $sw > 0 ) {
			$stroke_op = $this->strokeColor( $stroke );
			if ( '' !== $stroke_op ) {
				$this->content .= "q\n" . $stroke_op . $n( $sw + $bold ) . " w 1 j 0 J\nBT\n1 Tr\n" . $font . $runs . "ET\nQ\n";
			}
		}
		if ( null !== $gradient ) {
			// All lines go into one clip (each BT/ET would intersect the clip with the previous line).
			$shading        = $this->effects->shading( $gradient, (float) ( $layer['width'] ?? 0 ), (float) ( $layer['height'] ?? 0 ) );
			$this->content .= "q\nBT\n7 Tr\n" . $font . $runs . "ET\n/" . $shading . " sh\nQ\n";
			if ( '' !== $rules ) {
				$this->content .= "q\n" . $rules . "W n\n/" . $shading . " sh\nQ\n";
			}
			return;
		}
		if ( '' === $fill_op ) {
			return;
		}
		$emboldened     = $bold > 0 ? $this->strokeColor( $fill ) . $n( $bold ) . " w 1 j 0 J\n" : '';
		$this->content .= "q\n" . $fill_op . $emboldened . "BT\n" . ( $bold > 0 ? '2' : '0' ) . " Tr\n" . $font . $runs . "ET\n" . ( '' !== $rules ? $rules . "f\n" : '' ) . "Q\n";
	}

	/**
	 * Curved text, one glyph at a time along the arc. Like the editor this uses
	 * the solid fill only (no stroke, gradient or underline on an arc).
	 *
	 * @param array<string, mixed>              $layer Layer.
	 * @param array{bold: bool, italic: bool} $synth Synthetic styling.
	 */
	private function curvedText( array $layer, string $key, ?TtfParser $parser, array $synth ): void {
		$fill = (string) ( $layer['fill'] ?? '#000000' );
		$op   = self::paints( $fill ) ? $this->fillColor( $fill ) : '';
		if ( '' === $op ) {
			return;
		}
		$size   = (float) ( $layer['fontSize'] ?? 24 );
		$skew   = $synth['italic'] ? FontMetrics::OBLIQUE_SKEW : 0.0;
		$bold   = $synth['bold'] ? FontMetrics::boldStroke( $size ) : 0.0;
		$glyphs = CurvedText::glyphs( $layer, fn( string $ch ): float => $this->fonts->encode( $key, $ch )['width'] / 1000 * $size, FontMetrics::middle( $parser ) );
		if ( array() === $glyphs ) {
			return;
		}
		$n   = array( PdfObjectWriter::class, 'number' );
		$out = "q\n" . $op . ( $bold > 0 ? $this->strokeColor( $fill ) . $n( $bold ) . " w 1 j 0 J\n" : '' ) . "BT\n" . ( $bold > 0 ? '2' : '0' ) . " Tr\n" . sprintf( "/%s %s Tf\n0 Tc\n", $key, $n( $size ) );
		foreach ( $glyphs as $glyph ) {
			list( $a, $b, $c, $d, $e, $f ) = $glyph['matrix'];
			// Glyph space is y up: flip it, then slant it for a synthetic oblique.
			$out .= sprintf( "%s %s %s %s %s %s Tm\n%s Tj\n", $n( $a ), $n( $b ), $n( $skew * $a - $c ), $n( $skew * $b - $d ), $n( $e ), $n( $f ), $this->fonts->encode( $key, $glyph['char'] )['text'] );
		}
		$this->content .= $out . "ET\nQ\n";
	}

	/** Human readable line under a barcode, where the editor puts it (centred, baseline at 97% of the height). */
	private function barcodeText( array $layer ): void {
		$fill = (string) ( $layer['color'] ?? '#000000' );
		$op   = $this->fillColor( $fill );
		if ( '' === $op ) {
			return;
		}
		$size           = (float) ( $layer['height'] ?? 0 ) * 0.15;
		$key            = $this->fonts->register( 'monospace', ( $this->font_resolver )( 'monospace', 400, 'normal' ) );
		$encoded        = $this->fonts->encode( $key, (string) ( $layer['data'] ?? '' ) );
		$x              = ( (float) ( $layer['width'] ?? 0 ) - $encoded['width'] / 1000 * $size ) / 2;
		$n              = array( PdfObjectWriter::class, 'number' );
		$this->content .= sprintf( "q\n%sBT\n/%s %s Tf\n1 0 0 -1 %s %s Tm\n%s Tj\nET\nQ\n", $op, $key, $n( $size ), $n( $x ), $n( (float) ( $layer['height'] ?? 0 ) * 0.97 ), $encoded['text'] );
	}

	/** True when a colour value paints something (not empty, none or transparent). */
	private static function paints( string $color ): bool {
		return '' !== $color && 'transparent' !== $color && 'none' !== $color;
	}

	/** Graphics state with the halftone screen from the halftone hook, or ''. */
	private function halftone(): string {
		$screen = isset( $this->hooks['halftone'] ) ? ( $this->hooks['halftone'] )() : null;
		if ( ! is_array( $screen ) || (float) ( $screen['frequency'] ?? 0 ) <= 0 ) {
			return '';
		}
		$spot = preg_replace( '/[^A-Za-z]/', '', (string) ( $screen['spot'] ?? 'Round' ) );
		$id   = $this->pdf->add(
			$this->pdf->dict(
				array(
					'Type' => '/ExtGState',
					'HT'   => $this->pdf->dict(
						array(
							'Type'            => '/Halftone',
							'HalftoneType'    => '1',
							'Frequency'       => PdfObjectWriter::number( (float) $screen['frequency'] ),
							'Angle'           => PdfObjectWriter::number( (float) ( $screen['angle'] ?? 45 ) ),
							'SpotFunction'    => '/' . ( '' !== $spot ? $spot : 'Round' ),
							'AccurateScreens' => 'true',
						)
					),
				)
			)
		);
		$this->gstates['GSHT'] = $id;
		return "/GSHT gs\n";
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function image( array $layer ): void {
		$asset = $this->assets->resolve( (string) ( $layer['assetId'] ?? '' ) );
		if ( null === $asset ) {
			return;
		}
		$w = (float) ( $layer['width'] ?? 0 );
		$h = (float) ( $layer['height'] ?? 0 );
		if ( 'image/svg+xml' === $asset['mime'] ) {
			$this->svgImage( $layer, $asset, $w, $h );
			return;
		}
		$path = $asset['path'];
		$mime = $asset['mime'];
		if ( is_array( $layer['filters'] ?? null ) && array() !== $layer['filters'] ) {
			$filtered = $this->filteredCopy( $path, $layer['filters'] );
			if ( null !== $filtered ) {
				$path = $filtered;
				$mime = 'image/png';
			}
		}
		$key = $this->images->register( $path, $mime );
		if ( null === $key ) {
			return;
		}
		$crop           = is_array( $layer['crop'] ?? null ) ? $layer['crop'] : array(
			'x' => 0,
			'y' => 0,
			'w' => 1,
			'h' => 1,
		);
		$cw             = max( 0.001, (float) $crop['w'] );
		$ch             = max( 0.001, (float) $crop['h'] );
		$this->content .= 'q' . "\n" . PdfEffects::imageClip( $layer, $w, $h ) . sprintf( "%s %s %s %s re W n\n", '0', '0', PdfObjectWriter::number( $w ), PdfObjectWriter::number( $h ) );
		$this->content .= sprintf( "%s 0 0 %s %s %s cm /%s Do Q\n", PdfObjectWriter::number( $w / $cw ), PdfObjectWriter::number( -$h / $ch ), PdfObjectWriter::number( - (float) $crop['x'] * $w / $cw ), PdfObjectWriter::number( $h / $ch - (float) $crop['y'] * $h / $ch ), $key );
		$stroke         = (string) ( $layer['stroke'] ?? '' );
		$sw             = (float) ( $layer['strokeWidth'] ?? 0 );
		if ( '' !== $stroke && 'transparent' !== $stroke && $sw > 0 ) {
			$this->path(
				PathData::parse( SvgEffects::imageOutline( $layer, $w, $h ) ),
				array(
					'fill'        => 'transparent',
					'stroke'      => $stroke,
					'strokeWidth' => $sw,
				),
				'nonzero'
			);
		}
	}

	/**
	 * Vector clipart and stickers with the same crop, mask, tint and colour
	 * adjustments the editor applies (blur has no vector form and is skipped).
	 *
	 * @param array<string, mixed>                                   $layer Layer.
	 * @param array{path: string, mime: string, width: int, height: int} $asset Asset.
	 */
	private function svgImage( array $layer, array $asset, float $w, float $h ): void {
		$tint    = (string) ( $layer['tint'] ?? '' );
		$filters = is_array( $layer['filters'] ?? null ) ? $layer['filters'] : array();
		$map     = static function ( string $hex ) use ( $tint, $filters ): string {
			if ( '' !== $tint && 'transparent' !== $tint ) {
				return $tint;
			}
			return array() !== $filters ? GdEffects::filterHex( $filters, $hex ) : $hex;
		};
		$paths = ( new SvgToPdfPaths( fn( string $hex ): string => $this->fillColor( $map( $hex ) ), fn( string $hex ): string => $this->strokeColor( $map( $hex ) ) ) )->convert( $asset['path'], $w, $h, $asset['width'], $asset['height'] );
		if ( '' === $paths ) {
			return;
		}
		$crop           = is_array( $layer['crop'] ?? null ) ? $layer['crop'] : array(
			'x' => 0,
			'y' => 0,
			'w' => 1,
			'h' => 1,
		);
		$cw             = max( 0.001, (float) ( $crop['w'] ?? 1 ) );
		$ch             = max( 0.001, (float) ( $crop['h'] ?? 1 ) );
		$n              = array( PdfObjectWriter::class, 'number' );
		$this->content .= "q\n" . PdfEffects::imageClip( $layer, $w, $h ) . sprintf( "0 0 %s %s re W n\n", $n( $w ), $n( $h ) );
		$this->content .= sprintf( "%s 0 0 %s %s %s cm\n", $n( 1 / $cw ), $n( 1 / $ch ), $n( - (float) ( $crop['x'] ?? 0 ) * $w / $cw ), $n( - (float) ( $crop['y'] ?? 0 ) * $h / $ch ) ) . $paths . "Q\n";
		$stroke = (string) ( $layer['stroke'] ?? '' );
		$sw     = (float) ( $layer['strokeWidth'] ?? 0 );
		if ( self::paints( $stroke ) && $sw > 0 ) {
			$this->path(
				PathData::parse( SvgEffects::imageOutline( $layer, $w, $h ) ),
				array(
					'fill'        => 'transparent',
					'stroke'      => $stroke,
					'strokeWidth' => $sw,
				),
				'nonzero'
			);
		}
	}

	/** Applies the layer's colour adjustments with GD and returns a temp PNG path. */
	private function filteredCopy( string $path, array $filters ): ?string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$image = @imagecreatefromstring( (string) file_get_contents( $path ) );
		if ( ! Gd::isImage( $image ) ) {
			return null;
		}
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		GdEffects::applyFilters( $image, $filters );
		$file = TempFile::create( 'visuaro-filtered' );
		imagepng( $image, $file );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $image );
		return $file;
	}

	/** Rasterised drop shadow placed behind the layer. */
	private function shadow( array $layer ): void {
		$dpi   = 150.0;
		$image = ( $this->rasterizer )( $layer, $dpi );
		if ( ! Gd::isImage( $image ) ) {
			return;
		}
		// The rasteriser pads text that overflows its box evenly on each side.
		$inset_x              = max( 0.0, ( imagesx( $image ) - ceil( (float) ( $layer['width'] ?? 0 ) * $dpi / 72 ) ) / 2 );
		$inset_y              = max( 0.0, ( imagesy( $image ) - ceil( (float) ( $layer['height'] ?? 0 ) * $dpi / 72 ) ) / 2 );
		list( $padded, $pad ) = GdEffects::withShadow( $image, (array) $layer['shadow'], $dpi / 72 );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $image );
		$pw   = imagesx( $padded );
		$ph   = imagesy( $padded );
		$file = TempFile::create( 'visuaro-shadow' );
		imagesavealpha( $padded, true );
		imagepng( $padded, $file );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $padded );
		$key = $this->images->register( $file, 'image/png' );
		if ( null === $key ) {
			return;
		}
		$scale          = 72 / $dpi;
		$this->content .= sprintf( "q %s 0 0 %s %s %s cm /%s Do Q\n", PdfObjectWriter::number( $pw * $scale ), PdfObjectWriter::number( -$ph * $scale ), PdfObjectWriter::number( ( -$pad - $inset_x ) * $scale ), PdfObjectWriter::number( ( $ph - $pad - $inset_y ) * $scale ), $key );
	}

	private function rgbComponents( string $hex ): string {
		$rgb = \Visuaro\ProductDesigner\Domain\Color\Rgb::fromHex( substr( $hex, 0, 7 ) ) ?? \Visuaro\ProductDesigner\Domain\Color\Rgb::fromHex( '#000000' );
		return sprintf( '%s %s %s', PdfObjectWriter::number( $rgb->r / 255 ), PdfObjectWriter::number( $rgb->g / 255 ), PdfObjectWriter::number( $rgb->b / 255 ) );
	}
}
