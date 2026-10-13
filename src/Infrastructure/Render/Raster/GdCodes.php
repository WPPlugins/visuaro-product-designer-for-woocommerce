<?php
/**
 * QR and barcode rasterisation for the GD renderer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Raster;

use Visuaro\ProductDesigner\Domain\Generator\QrCodeEncoder;
use Visuaro\ProductDesigner\Domain\Generator\Code128Encoder;
use Visuaro\ProductDesigner\Domain\Color\Rgb;

defined( 'ABSPATH' ) || exit;

final class GdCodes {

	private static function color( $image, string $hex ): int {
		$rgb = Rgb::fromHex( $hex ) ?? Rgb::fromHex( '#000000' );
		return imagecolorallocate( $image, $rgb->r, $rgb->g, $rgb->b );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	public static function qr( $local, array $layer, int $pw, int $ph ): void {
		$matrix = QrCodeEncoder::encode( (string) ( $layer['data'] ?? '' ), (string) ( $layer['ecLevel'] ?? 'M' ) );
		if ( null === $matrix ) {
			return;
		}
		$bg = (string) ( $layer['background'] ?? 'transparent' );
		if ( 'transparent' !== $bg ) {
			imagefilledrectangle( $local, 0, 0, $pw, $ph, self::color( $local, $bg ) );
		}
		$cell  = min( $pw, $ph ) / count( $matrix );
		$color = self::color( $local, (string) ( $layer['color'] ?? '#000000' ) );
		foreach ( $matrix as $r => $row ) {
			foreach ( $row as $c => $on ) {
				if ( $on ) {
					imagefilledrectangle( $local, (int) floor( $c * $cell ), (int) floor( $r * $cell ), (int) ceil( ( $c + 1 ) * $cell ) - 1, (int) ceil( ( $r + 1 ) * $cell ) - 1, $color );
				}
			}
		}
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	public static function barcode( $local, array $layer, int $pw, int $ph ): void {
		$bars = Code128Encoder::encode( (string) ( $layer['data'] ?? '' ) );
		if ( null === $bars ) {
			return;
		}
		$modules = array_sum( array_map( static fn( array $b ): int => $b[0] + $b[1], $bars ) );
		$unit    = $pw / max( 1, $modules + 20 );
		$x       = 10 * $unit;
		$bar_h   = ! empty( $layer['showText'] ) ? $ph * 0.8 : $ph;
		$color   = self::color( $local, (string) ( $layer['color'] ?? '#000000' ) );
		foreach ( $bars as list( $b, $s ) ) {
			imagefilledrectangle( $local, (int) round( $x ), 0, (int) round( $x + $b * $unit ) - 1, (int) $bar_h, $color );
			$x += ( $b + $s ) * $unit;
		}
	}
}
