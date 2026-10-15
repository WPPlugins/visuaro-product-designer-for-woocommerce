<?php
/**
 * Ink coverage estimation.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Color;

defined( 'ABSPATH' ) || exit;

/**
 * Estimates the worst case total area coverage across a set of solid fills.
 * Rasters are sampled separately by the image processor.
 */
final class InkCoverage {

	/**
	 * @param list<string> $hex_colors Fill colors.
	 * @return array{max: float, offenders: list<string>}
	 */
	public static function analyse( array $hex_colors, float $tac_limit ): array {
		$max       = 0.0;
		$offenders = array();
		foreach ( array_unique( $hex_colors ) as $hex ) {
			$rgb = Rgb::fromHex( $hex );
			if ( null === $rgb ) {
				continue;
			}
			$tac = $rgb->toCmyk()->totalInk();
			$max = max( $max, $tac );
			if ( $tac > $tac_limit ) {
				$offenders[] = $hex;
			}
		}
		return array(
			'max'       => round( $max, 1 ),
			'offenders' => $offenders,
		);
	}
}
