<?php
/**
 * Pricing service.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\Pricing\DesignMetrics;
use Visuaro\ProductDesigner\Domain\Pricing\PriceBreakdown;
use Visuaro\ProductDesigner\Domain\Pricing\PricingContext;
use Visuaro\ProductDesigner\Domain\Pricing\PricingEngine;

defined( 'ABSPATH' ) || exit;

/**
 * Bridges WooCommerce products and the pure pricing engine. The base price
 * always comes from the product, never from the request.
 */
final class PricingService {

	private Settings $settings;
	private ProductConfigService $configs;
	public function __construct( Settings $settings, ProductConfigService $configs ) {
		$this->settings = $settings;
		$this->configs  = $configs;
	}

	public function quote( DesignDocument $document, int $product_id, int $variation_id, int $quantity ): PriceBreakdown {
		$product          = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
		$base             = $product ? (float) wc_get_price_excluding_tax( $product ) : 0.0;
		$config           = $this->configs->resolve( $product_id, $variation_id );
		$product_settings = is_array( $config['settings'] ?? null ) ? $config['settings'] : array();
		$categories       = array_map( 'intval', (array) wc_get_product_term_ids( $product_id, 'product_cat' ) );

		$context  = new PricingContext( $base, max( 1, $quantity ), $product_id, $variation_id, (string) ( $config['print_method'] ?? '' ), $categories, get_woocommerce_currency() );
		$metrics  = DesignMetrics::fromDocument( $document, $quantity );
		$defaults = array();
		foreach ( array( 'base', 'per_print_area', 'per_print_area_free', 'per_text', 'per_text_free', 'per_image', 'per_image_free', 'per_upload', 'per_upload_free', 'per_cm2' ) as $key ) {
			$defaults[ $key ] = array_key_exists( 'pricing_' . $key, $product_settings ) && '' !== $product_settings[ 'pricing_' . $key ] ? (float) $product_settings[ 'pricing_' . $key ] : $this->settings->float( 'pricing_' . $key );
		}
		$breakdown = ( new PricingEngine() )->quote( $metrics, $context, $defaults );

		/**
		 * Filter the final price breakdown.
		 *
		 * @since 1.0.0
		 * @param PriceBreakdown $breakdown Breakdown.
		 * @param DesignMetrics  $metrics   Metrics.
		 * @param PricingContext $context   Context.
		 */
		$filtered = apply_filters( 'visuaro/pricing/breakdown', $breakdown, $metrics, $context );
		return $filtered instanceof PriceBreakdown ? $filtered : $breakdown;
	}
}
