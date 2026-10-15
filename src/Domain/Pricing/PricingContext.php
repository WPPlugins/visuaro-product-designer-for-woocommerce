<?php
/**
 * Facts about the purchase that are not part of the design document.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Pricing;

defined( 'ABSPATH' ) || exit;

final class PricingContext {

	/**
	 * @readonly
	 */
	public float $basePrice;
	/**
	 * @readonly
	 */
	public int $quantity;
	/**
	 * @readonly
	 */
	public int $productId;
	public int $variationId = 0;
	public string $printMethod = '';
	/**
	 * @var list<int>
	 */
	public array $category_ids = array();
	public string $currency = '';
	/**
	 * @param list<int> $category_ids Product category ids.
	 */
	public function __construct( float $basePrice, int $quantity, int $productId, int $variationId = 0, string $printMethod = '', array $category_ids = array(), string $currency = '' ) {
		$this->basePrice    = $basePrice;
		$this->quantity     = $quantity;
		$this->productId    = $productId;
		$this->variationId  = $variationId;
		$this->printMethod  = $printMethod;
		$this->category_ids = $category_ids;
		$this->currency     = $currency;
	}

	/**
	 * @return int|float|string|null
	 */
	public function metric( string $key ) {
		switch ( (string) $key ) {
			case 'base_price':
				return $this->basePrice;
			case 'quantity':
				return $this->quantity;
			case 'product_id':
				return $this->productId;
			case 'variation_id':
				return $this->variationId;
			case 'print_method':
				return $this->printMethod;
			default:
				return null;
		}
	}
}
