<?php
/**
 * Rule based pricing engine.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Pure evaluation: rules in, breakdown out. The WooCommerce layer supplies the
 * base price and quantity and applies the result to the cart item.
 */
final class PricingEngine {

	/**
	 * @param array<string, float> $defaults Built in surcharges keyed by metric ("per_print_area", "per_text", "per_image", "per_upload", "base").
	 */
	public function quote( DesignMetrics $metrics, PricingContext $context, array $defaults = array() ): PriceBreakdown {
		$breakdown = new PriceBreakdown( $context->basePrice, $context->quantity );

		if ( ( $defaults['base'] ?? 0 ) > 0 ) {
			$breakdown->addLine( 'Customization', (float) $defaults['base'] );
		}
		$built_in = array(
			'per_print_area' => array( 'print_areas_used', 'Print areas' ),
			'per_text'       => array( 'text_count', 'Text' ),
			'per_image'      => array( 'image_count', 'Images' ),
			'per_upload'     => array( 'upload_count', 'Uploaded files' ),
			'per_cm2'        => array( 'area_cm2', 'Print area used' ),
		);
		foreach ( $built_in as $key => list( $metric, $label ) ) {
			$rate = (float) ( $defaults[ $key ] ?? 0 );
			$free = (float) ( $defaults[ $key . '_free' ] ?? 0 );
			if ( $rate > 0 ) {
				$units = max( 0.0, (float) ( $metrics->get( $metric ) ?? 0 ) - $free );
				$breakdown->addLine( $label, $units * $rate );
			}
		}

		return $breakdown;
	}
}
