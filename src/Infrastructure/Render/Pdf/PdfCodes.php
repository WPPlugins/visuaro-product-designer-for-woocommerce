<?php
/**
 * QR and barcode content streams for the PDF writer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Pdf;

use Visuaro\ProductDesigner\Domain\Generator\Code128Encoder;
use Visuaro\ProductDesigner\Domain\Generator\QrCodeEncoder;

defined( 'ABSPATH' ) || exit;

/** Human readable barcode text is drawn by the writer's text() path; these emit the modules only. */
final class PdfCodes {

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	/** @param callable(string): string $fill Fill colour operators for a hex. */
	public static function qr( array $layer, callable $fill ): string {
		$out    = '';
		$matrix = QrCodeEncoder::encode( (string) ( $layer['data'] ?? '' ), (string) ( $layer['ecLevel'] ?? 'M' ) );
		if ( null === $matrix ) {
			return '';
		}
		$cell = min( (float) $layer['width'], (float) $layer['height'] ) / count( $matrix );
		$bg   = (string) ( $layer['background'] ?? 'transparent' );
		if ( 'transparent' !== $bg ) {
			$out .= $fill( $bg ) . sprintf( "0 0 %s %s re f\n", PdfObjectWriter::number( (float) $layer['width'] ), PdfObjectWriter::number( (float) $layer['height'] ) );
		}
		$out .= $fill( (string) ( $layer['color'] ?? '#000000' ) );
		foreach ( $matrix as $r => $row ) {
			foreach ( $row as $c => $on ) {
				if ( $on ) {
					$out .= sprintf( "%s %s %s %s re\n", PdfObjectWriter::number( $c * $cell ), PdfObjectWriter::number( $r * $cell ), PdfObjectWriter::number( $cell ), PdfObjectWriter::number( $cell ) );
				}
			}
		}
		$out .= "f\n";
		return $out;
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	/** @param callable(string): string $fill Fill colour operators for a hex. */
	public static function barcode( array $layer, callable $fill ): string {
		$out  = '';
		$bars = Code128Encoder::encode( (string) ( $layer['data'] ?? '' ) );
		if ( null === $bars ) {
			return '';
		}
		$modules = array_sum( array_map( static fn( array $b ): int => $b[0] + $b[1], $bars ) );
		$w       = (float) $layer['width'];
		$h       = (float) $layer['height'];
		$unit    = $w / max( 1, $modules + 20 );
		$x       = 10 * $unit;
		$bar_h   = ! empty( $layer['showText'] ) ? $h * 0.8 : $h;
		$out    .= $fill( (string) ( $layer['color'] ?? '#000000' ) );
		foreach ( $bars as list( $b, $s ) ) {
			$out .= sprintf( "%s 0 %s %s re\n", PdfObjectWriter::number( $x ), PdfObjectWriter::number( $b * $unit ), PdfObjectWriter::number( $bar_h ) );
			$x   += ( $b + $s ) * $unit;
		}
		$out .= "f\n";
		return $out;
	}
}
