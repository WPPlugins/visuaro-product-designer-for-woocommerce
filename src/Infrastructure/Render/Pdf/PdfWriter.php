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
use Visuaro\ProductDesigner\Infrastructure\Render\TextLayout;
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
 *  - overlay: callable( float $width, float $height, float $bleed ): string,
 *             page content drawn above the artwork;
 *  - finish:  callable( PdfObjectWriter $pdf, array $catalog, array $info ): array,
 *             returns the catalog and info dictionaries (for example to add an
 *             output intent).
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

		$this->content = sprintf( "q\n1 0 0 -1 0 %s cm\n", PdfObjectWriter::number( $height ) );
		if ( $this->mirror ) {
			$this->content .= sprintf( "-1 0 0 1 %s 0 cm\n", PdfObjectWriter::number( $width ) );
		}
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
			$this->content .= (string) ( $this->hooks['overlay'] )( $width, $height, $bleed );
		}

		$content_id = $this->pdf->addStream( $this->content );
		$font_res   = $this->fonts->finalise();
		$image_res  = $this->images->resources();
		$gs_res     = array();
		foreach ( $this->gstates as $key => $id ) {
			$gs_res[ $key ] = $id . ' 0 R';
		}
		$resources = $this->pdf->dict(
			array(
				'Font'      => $font_res,
				'XObject'   => $image_res,
				'ExtGState' => $this->pdf->dict( $gs_res ),
				'Shading'   => $this->effects->resources(),
				'ProcSet'   => '[/PDF /Text /ImageC]',
			)
		);
		$pages_id  = $this->pdf->reserve();
		$box       = sprintf( '[0 0 %s %s]', PdfObjectWriter::number( $width ), PdfObjectWriter::number( $height ) );
		$trim      = sprintf( '[%s %s %s %s]', PdfObjectWriter::number( $bleed ), PdfObjectWriter::number( $bleed ), PdfObjectWriter::number( $width - $bleed ), PdfObjectWriter::number( $height - $bleed ) );
		$page_id   = $this->pdf->add(
			$this->pdf->dict(
				array(
					'Type'      => '/Page',
					'Parent'    => $pages_id . ' 0 R',
					'MediaBox'  => $box,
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
		$type           = (string) ( $layer['type'] ?? '' );
		$this->content .= "q\n" . $this->transform( $layer ) . $this->graphicsState( $layer );
		if ( is_array( $layer['shadow'] ?? null ) && null !== $this->rasterizer && 'group' !== $type ) {
			$this->shadow( $layer );
		}
		switch ( (string) $type ) {
			case 'group':
				foreach ( $layer['children'] ?? array() as $child ) {
					$this->layer( $child );
				}
				break;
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
				$this->text( array_merge( $layer, array( 'text' => (string) ( $layer['value'] ?? '' ) ) ) );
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
					$this->text(
						array(
							'text'       => (string) $layer['data'],
							'fontFamily' => 'monospace',
							'fontSize'   => (float) $layer['height'] * 0.15,
							'width'      => (float) $layer['width'],
							'height'     => (float) $layer['height'] * 0.2,
							'align'      => 'center',
							'fill'       => (string) ( $layer['color'] ?? '#000000' ),
							'y'          => (float) $layer['height'] * 0.8,
							'lineHeight' => 1.0,
						)
					);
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
	 * @param array<string, mixed> $layer Layer.
	 */
	private function text( array $layer ): void {
		$family         = (string) ( $layer['fontFamily'] ?? 'sans-serif' );
		$path           = ( $this->font_resolver )( $family, (int) ( $layer['fontWeight'] ?? 400 ), (string) ( $layer['fontStyle'] ?? 'normal' ) );
		$key            = $this->fonts->register( $family, $path );
		$size           = (float) ( $layer['fontSize'] ?? 24 );
		$layout         = TextLayout::layout( $layer, fn( string $s ): float => $this->fonts->encode( $key, $s )['width'] / 1000 * $size + max( 0, mb_strlen( $s ) - 1 ) * (float) ( $layer['letterSpacing'] ?? 0 ) );
		$size           = $layout['fontSize'];
		$lh             = $layout['lineHeight'];
		$spacing        = (float) ( $layer['letterSpacing'] ?? 0 );
		$gradient       = is_array( $layer['gradient'] ?? null ) ? $layer['gradient'] : null;
		$this->content .= null === $gradient ? $this->fillColor( (string) ( $layer['fill'] ?? '#000000' ) ) : "q\n";
		$baseline       = $size * 0.8 + ( $lh - $size ) / 2;
		foreach ( $layout['lines'] as $line ) {
			$encoded        = $this->fonts->encode( $key, $line );
			$width          = $encoded['width'] / 1000 * $size + max( 0, mb_strlen( $line ) - 1 ) * $spacing;
			$x              = TextLayout::alignOffset( (string) ( $layer['align'] ?? 'left' ), $width, (float) ( $layer['width'] ?? 0 ) );
			$this->content .= sprintf( "BT\n" . ( null !== $gradient ? "7 Tr\n" : '' ) . "/%s %s Tf\n%s Tc\n1 0 0 -1 %s %s Tm\n%s Tj\nET\n", $key, PdfObjectWriter::number( $size ), PdfObjectWriter::number( $spacing ), PdfObjectWriter::number( $x ), PdfObjectWriter::number( $baseline ), $encoded['text'] );
			if ( ! empty( $layer['underline'] ) ) {
				$this->content .= sprintf( "%s w %s %s m %s %s l S\n", PdfObjectWriter::number( max( 0.5, $size / 14 ) ), PdfObjectWriter::number( $x ), PdfObjectWriter::number( $baseline + $size * 0.12 ), PdfObjectWriter::number( $x + $width ), PdfObjectWriter::number( $baseline + $size * 0.12 ) );
			}
			$baseline += $lh;
		}
		if ( null !== $gradient ) {
			$this->content .= '/' . $this->effects->shading( $gradient, (float) ( $layer['width'] ?? 0 ), (float) ( $layer['height'] ?? 0 ) ) . " sh\nQ\n";
		}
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
			$this->content .= ( new SvgToPdfPaths( fn( string $hex ): string => $this->fillColor( $hex ), fn( string $hex ): string => $this->strokeColor( $hex ) ) )->convert( $asset['path'], $w, $h, $asset['width'], $asset['height'] );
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
		imagedestroy( $image );
		return $file;
	}

	/** Rasterised drop shadow placed behind the layer. */
	private function shadow( array $layer ): void {
		$dpi   = 150.0;
		$image = ( $this->rasterizer )( $layer, $dpi );
		if ( ! Gd::isImage( $image ) ) {
			return;
		}
		list( $padded, $pad ) = GdEffects::withShadow( $image, (array) $layer['shadow'], $dpi / 72 );
		imagedestroy( $image );
		$pw   = imagesx( $padded );
		$ph   = imagesy( $padded );
		$file = TempFile::create( 'visuaro-shadow' );
		imagesavealpha( $padded, true );
		imagepng( $padded, $file );
		imagedestroy( $padded );
		$key = $this->images->register( $file, 'image/png' );
		if ( null === $key ) {
			return;
		}
		$scale          = 72 / $dpi;
		$this->content .= sprintf( "q %s 0 0 %s %s %s cm /%s Do Q\n", PdfObjectWriter::number( $pw * $scale ), PdfObjectWriter::number( -$ph * $scale ), PdfObjectWriter::number( -$pad * $scale ), PdfObjectWriter::number( ( $ph - $pad ) * $scale ), $key );
	}

	private function rgbComponents( string $hex ): string {
		$rgb = \Visuaro\ProductDesigner\Domain\Color\Rgb::fromHex( substr( $hex, 0, 7 ) ) ?? \Visuaro\ProductDesigner\Domain\Color\Rgb::fromHex( '#000000' );
		return sprintf( '%s %s %s', PdfObjectWriter::number( $rgb->r / 255 ), PdfObjectWriter::number( $rgb->g / 255 ), PdfObjectWriter::number( $rgb->b / 255 ) );
	}
}
