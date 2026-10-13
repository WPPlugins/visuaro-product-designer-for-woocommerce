<?php
/**
 * Converts simple SVG assets into PDF path operators.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Pdf;

use Visuaro\ProductDesigner\Domain\PrintArea\AreaShape;
use Visuaro\ProductDesigner\Domain\Transform\PathData;

use Visuaro\ProductDesigner\Infrastructure\Render\SvgShapes;

defined( 'ABSPATH' ) || exit;

/**
 * Vector SVG assets (path, rect, circle, ellipse, polygon, polyline) stay
 * vectors in the PDF. Fill and stroke colour operators come from the writer
 * so CMYK transforms apply to clipart too.
 */
final class SvgToPdfPaths {

	/**
	 * @var callable(string):string
	 */
	private $fill_color;
	/**
	 * @var callable(string):string
	 */
	private $stroke_color;
	/**
	 * @param callable(string): string $fill_color   Returns fill colour operators for a hex.
	 * @param callable(string): string $stroke_color Returns stroke colour operators for a hex.
	 */
	public function __construct( $fill_color, $stroke_color ) {
		$this->fill_color   = $fill_color;
		$this->stroke_color = $stroke_color;
	}

	public function convert( string $path, float $w, float $h, int $vw, int $vh ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$svg = SvgShapes::parse( (string) file_get_contents( $path ), $vw, $vh );
		if ( null === $svg ) {
			return '';
		}
		$box = $svg['view_box'];
		$out = sprintf( "%s 0 0 %s %s %s cm\n", PdfObjectWriter::number( $w / $box[2] ), PdfObjectWriter::number( $h / $box[3] ), PdfObjectWriter::number( -$box[0] * $w / $box[2] ), PdfObjectWriter::number( -$box[1] * $h / $box[3] ) );
		foreach ( $svg['shapes'] as $shape ) {
			$out .= $this->emit( PathData::parse( $shape['d'] ), $shape['fill'], $shape['stroke'], $shape['stroke_width'], $shape['evenodd'] );
		}
		return $out;
	}

	private function emit( PathData $path, string $fill, string $stroke, float $sw, bool $evenodd ): string {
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
		if ( '' === $ops ) {
			return '';
		}
		$has_fill   = 'none' !== $fill;
		$has_stroke = 'none' !== $stroke && $sw > 0;
		$star       = $evenodd ? '*' : '';
		return ( $has_fill ? ( $this->fill_color )( $fill ) : '' ) . ( $has_stroke ? ( $this->stroke_color )( $stroke ) . PdfObjectWriter::number( $sw ) . " w 1 j 1 J\n" : '' ) . $ops
			. ( $has_fill && $has_stroke ? 'B' . $star : ( $has_fill ? 'f' . $star : ( $has_stroke ? 'S' : 'n' ) ) ) . "\n";
	}
}
