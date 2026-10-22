<?php
/**
 * PDF gradient shadings, drop shadows and image clipping.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Effects;

use Visuaro\ProductDesigner\Support\Gd;
use Visuaro\ProductDesigner\Domain\Transform\PathData;
use Visuaro\ProductDesigner\Domain\Transform\ShapeFactory;
use Visuaro\ProductDesigner\Infrastructure\Render\Pdf\PdfObjectWriter;
use Visuaro\ProductDesigner\Support\TempFile;

defined( 'ABSPATH' ) || exit;

/**
 * Gradients become axial or radial shadings (live vectors, stitched functions
 * for multi stop gradients). Shadows are rasterised silhouettes embedded as
 * images behind the layer. Masks and rounded corners are clip paths.
 */
final class PdfEffects {

	private PdfObjectWriter $pdf;
	/**
	 * @var callable(string):string
	 */
	private $rgb;
	/** @var array<string, int> Shading name => object id. */
	private array $shadings = array();

	/** @param callable(string): string $rgb Returns "r g b" components for a hex colour (0..1). */
	public function __construct( PdfObjectWriter $pdf, $rgb ) {
		$this->pdf = $pdf;
		$this->rgb = $rgb;
	}

	/** Resource dictionary body for the page's Shading entry. */
	public function resources(): string {
		$out = array();
		foreach ( $this->shadings as $name => $id ) {
			$out[ $name ] = $id . ' 0 R';
		}
		return $this->pdf->dict( $out );
	}

	/**
	 * Content that paints a gradient inside a clip path (path operators already in layer space).
	 *
	 * @param array{type: string, angle: float|int, stops: list<array{offset: float|int, color: string}>} $gradient Gradient.
	 */
	public function gradientFill( string $path_ops, array $gradient, float $w, float $h, bool $evenodd = false ): string {
		$name = $this->shading( $gradient, $w, $h );
		return "q\n" . $path_ops . ( $evenodd ? "W* n\n" : "W n\n" ) . '/' . $name . " sh\nQ\n";
	}

	/** Registers a shading object and returns its resource name. */
	public function shading( array $gradient, float $w, float $h ): string {
		$stops = array_values( $gradient['stops'] );
		usort( $stops, static fn( array $a, array $b ): int => (float) $a['offset'] <=> (float) $b['offset'] );
		$function = $this->stitched( $stops );
		if ( 'radial' === ( $gradient['type'] ?? 'linear' ) ) {
			$r      = max( $w, $h ) / 2;
			$coords = sprintf( '[%s %s 0 %s %s %s]', PdfObjectWriter::number( $w / 2 ), PdfObjectWriter::number( $h / 2 ), PdfObjectWriter::number( $w / 2 ), PdfObjectWriter::number( $h / 2 ), PdfObjectWriter::number( $r ) );
			$type   = 3;
		} else {
			$a      = deg2rad( (float) ( $gradient['angle'] ?? 90 ) );
			$len    = abs( cos( $a ) ) * $w + abs( sin( $a ) ) * $h;
			$cx     = $w / 2;
			$cy     = $h / 2;
			$coords = sprintf( '[%s %s %s %s]', PdfObjectWriter::number( $cx - cos( $a ) * $len / 2 ), PdfObjectWriter::number( $cy - sin( $a ) * $len / 2 ), PdfObjectWriter::number( $cx + cos( $a ) * $len / 2 ), PdfObjectWriter::number( $cy + sin( $a ) * $len / 2 ) );
			$type   = 2;
		}
		$id                      = $this->pdf->add(
			$this->pdf->dict(
				array(
					'ShadingType' => (string) $type,
					'ColorSpace'  => '/DeviceRGB',
					'Coords'      => $coords,
					'Function'    => $function . ' 0 R',
					'Extend'      => '[true true]',
				)
			)
		);
		$name                    = 'Sh' . ( count( $this->shadings ) + 1 );
		$this->shadings[ $name ] = $id;
		return $name;
	}

	/**
	 * @param list<array{offset: float|int, color: string}> $stops Sorted stops.
	 */
	private function stitched( array $stops ): int {
		if ( count( $stops ) < 2 ) {
			$stops = array(
				$stops[0] ?? array(
					'offset' => 0,
					'color'  => '#000000',
				),
				$stops[0] ?? array(
					'offset' => 1,
					'color'  => '#000000',
				),
			);
		}
		$funcs  = array();
		$bounds = array();
		$count  = count( $stops );
		for ( $i = 0; $i < $count - 1; $i++ ) {
			$funcs[] = $this->pdf->add(
				$this->pdf->dict(
					array(
						'FunctionType' => '2',
						'Domain'       => '[0 1]',
						'C0'           => '[' . ( $this->rgb )( (string) $stops[ $i ]['color'] ) . ']',
						'C1'           => '[' . ( $this->rgb )( (string) $stops[ $i + 1 ]['color'] ) . ']',
						'N'            => '1',
					)
				)
			) . ' 0 R';
			if ( $i > 0 ) {
				$bounds[] = PdfObjectWriter::number( max( 0.0, min( 1.0, (float) $stops[ $i ]['offset'] ) ) );
			}
		}
		if ( 1 === count( $funcs ) ) {
			return (int) $funcs[0];
		}
		$encode = trim( str_repeat( '0 1 ', count( $funcs ) ) );
		return $this->pdf->add(
			$this->pdf->dict(
				array(
					'FunctionType' => '3',
					'Domain'       => '[0 1]',
					'Functions'    => '[' . implode( ' ', $funcs ) . ']',
					'Bounds'       => '[' . implode( ' ', $bounds ) . ']',
					'Encode'       => '[' . $encode . ']',
				)
			)
		);
	}

	/**
	 * Rasterises a shadow for a layer from its alpha silhouette and returns a temp PNG path
	 * plus the placement (in layer units) of the padded image.
	 *
	 * @param callable $silhouette Renders the layer at $dpi into a GD image.
	 * @return array{path: string, x: float, y: float, w: float, h: float}|null
	 */
	public function shadowImage( array $layer, callable $silhouette, float $dpi ): ?array {
		$local = $silhouette();
		if ( ! Gd::isImage( $local ) ) {
			return null;
		}
		$scale = $dpi / 72;
		// Keep only the shadow: blank the original before compositing.
		list( $padded, $pad ) = GdEffects::withShadow( $local, (array) $layer['shadow'], $scale );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $local );
		$path = TempFile::create( 'visuaro-shadow' ) . '.png';
		imagesavealpha( $padded, true );
		imagepng( $padded, $path );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $padded );
		return array(
			'path' => $path,
			'x'    => -$pad / $scale,
			'y'    => -$pad / $scale,
			'w'    => ( imagesx( $padded ?? imagecreatetruecolor( 1, 1 ) ) ) / $scale,
			'h'    => 0.0,
		);
	}

	/** Clip operators for an image layer's mask or rounded corners, or '' for a plain rectangle. */
	public static function imageClip( array $layer, float $w, float $h ): string {
		$mask   = (string) ( $layer['mask'] ?? 'none' );
		$radius = (float) ( $layer['cornerRadius'] ?? 0 );
		if ( 'none' === $mask && $radius <= 0 ) {
			return '';
		}
		$d = ShapeFactory::pathFor(
			array(
				'shape'        => 'none' === $mask ? 'rect' : $mask,
				'width'        => $w,
				'height'       => $h,
				'cornerRadius' => $radius,
				'sides'        => 6,
				'innerRadius'  => 0.5,
			)
		);
		return self::ops( PathData::parse( $d ) ) . "W n\n";
	}

	public static function ops( PathData $path ): string {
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
}
