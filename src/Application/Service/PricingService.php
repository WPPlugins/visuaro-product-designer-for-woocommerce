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
 * always comes from the product, never from the request. Prices stay in the
 * store's own tax basis (as entered, including or excluding tax), because
 * WooCommerce expects set_price() in that basis and adds or removes the tax
 * itself.
 */
final class PricingService {

	private Settings $settings;
	private ProductConfigService $configs;
	public function __construct( Settings $settings, ProductConfigService $configs ) {
		$this->settings = $settings;
		$this->configs  = $configs;
	}

	/**
	 * @param float|null $base Base unit price in the store's tax basis. Null uses the product's active price (sale price included).
	 */
	public function quote( DesignDocument $document, int $product_id, int $variation_id, int $quantity, ?float $base = null ): PriceBreakdown {
		$product          = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
		if ( null === $base ) {
			$base = $product ? (float) $product->get_price() : 0.0;
			if ( $product ) {
				/**
				 * Filter the product price a design is priced from outside the
				 * cart, for example in the designer.
				 *
				 * @since 1.6.1
				 * @param float       $base     Unit price without the design.
				 * @param \WC_Product $product  Product or variation.
				 * @param int         $quantity Quantity.
				 */
				$base = (float) apply_filters( 'visuaro/pricing/base_price', $base, $product, max( 1, $quantity ) );
			}
		}
		$base             = max( 0.0, $base );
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
		 * @param DesignDocument $document  Design (since 1.7.0).
		 */
		$filtered = apply_filters( 'visuaro/pricing/breakdown', $breakdown, $metrics, $context, $document );
		return $filtered instanceof PriceBreakdown ? $filtered : $breakdown;
	}

	/** An amount as plain text for the designer, with its currency. */
	public function format( float $amount ): string {
		/**
		 * Filter an amount shown in the designer, for example to show it in
		 * the currency the shopper chose.
		 *
		 * @since 1.6.1
		 * @param string $text   Formatted amount.
		 * @param float  $amount Amount in the store currency.
		 */
		$text = apply_filters( 'visuaro/pricing/formatted', wc_price( $amount ), $amount );
		return html_entity_decode( wp_strip_all_tags( is_string( $text ) ? $text : wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * An amount in the store's tax basis as the shop displays it (including or
	 * excluding tax, per the "Display prices in the shop" setting).
	 */
	public function display( float $amount, int $product_id, int $variation_id ): float {
		$product = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );
		if ( ! $product || abs( $amount ) < 0.00001 ) {
			return $amount;
		}
		$sign = $amount < 0 ? -1.0 : 1.0;
		return $sign * (float) wc_get_price_to_display(
			$product,
			array(
				'price' => abs( $amount ),
				'qty'   => 1,
			)
		);
	}
}
