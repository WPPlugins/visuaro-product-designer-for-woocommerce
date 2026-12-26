<?php
/**
 * Wholesale and discount plugins next to design charges.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce\Cart;

defined( 'ABSPATH' ) || exit;

/**
 * Mercenza sets the wholesale price of a cart line after all other plugins,
 * which would drop the design and size charges. Designed lines take their
 * wholesale price first instead, and the charges are added to it. Scontero
 * can discount from the regular price, which does not know the charges
 * either, so they are added there. Anticipo works its pre-order price out
 * whenever the price is read, which would drop or discount the charges, so
 * designed lines take that price first and keep it. Divisero knows prices
 * typed in for one currency, without the charges, and leaves amounts shown
 * in the designer in the store currency; both are completed here.
 */
final class PriceBridges {

	/** Whether Visuaro is asking who else prices a line. */
	private bool $asking = false;
	private CartIntegration $cart;
	/** @var array<int, string> Currency of prices shoppers named, by cart product object. */
	private array $named = array();

	public function __construct( CartIntegration $cart ) {
		$this->cart = $cart;
	}

	public function register(): void {
		add_filter( 'mercenza_cart_item_priced_elsewhere', array( $this, 'ownLine' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'wholesalePrices' ), 15 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'preorderPrices' ), 16 );
		add_filter( 'visuaro/pricing/base_price', array( $this, 'wholesaleBase' ), 10, 3 );
		add_filter( 'scontero_line_base_price', array( $this, 'discountBase' ), 10, 2 );
		add_filter( 'divisero_product_fixed_price', array( $this, 'fixedCurrencyPrice' ), 100, 4 );
		add_action( 'inputo_nyp_price_applied', array( $this, 'namedPriceApplied' ), 20, 2 );
		add_action( 'visuaro/cart/price_restored', array( $this, 'storeCurrencyAgain' ), 10, 2 );
		add_filter( 'visuaro/cart/unit_price', array( $this, 'namedPrice' ), 10, 3 );
		add_filter( 'visuaro/pricing/formatted', array( $this, 'shopperCurrency' ), 10, 2 );
	}

	/**
	 * @param mixed $elsewhere Whether another plugin prices the line.
	 * @param mixed $item      Cart item.
	 * @return mixed
	 */
	public function ownLine( $elsewhere, $item ) {
		return $elsewhere || ( ! $this->asking && is_array( $item ) && ! empty( $item['visuaro']['design_id'] ) );
	}

	/**
	 * @param mixed $cart Cart.
	 */
	public function wholesalePrices( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || ( is_admin() && ! wp_doing_ajax() ) || null === $this->wholesale() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['visuaro']['design_id'] ) || ! ( $item['data'] ?? null ) instanceof \WC_Product || $this->pricedByOthers( $item ) ) {
				continue;
			}
			$price = $this->wholesalePrice( $item['data'], (int) $item['quantity'] );
			if ( null !== $price ) {
				$item['data']->set_price( $price );
			}
		}
	}

	/**
	 * @param mixed $cart Cart.
	 */
	public function preorderPrices( $cart ): void {
		$product_class = '\Anticipo_PO_Product';
		$pricing_class = '\Anticipo_PO_Pro_Pricing';
		if ( ! $cart instanceof \WC_Cart || ( is_admin() && ! wp_doing_ajax() ) || ! class_exists( $pricing_class, false ) ) {
			return;
		}
		foreach ( array( array( $product_class, 'get_config' ), array( $product_class, 'is_preorder' ), array( $pricing_class, 'adjust' ), array( $pricing_class, 'lock_price' ) ) as $needed ) {
			if ( ! is_callable( $needed ) ) {
				return;
			}
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( empty( $item['visuaro']['design_id'] ) || empty( $item['anticipo_po'] ) || ! ( $item['data'] ?? null ) instanceof \WC_Product ) {
				continue;
			}
			$config = $product_class::get_config( $item['data'] );
			if ( ! is_array( $config ) || empty( $config['enabled'] ) || in_array( $config['price_mode'] ?? 'none', array( '', 'none' ), true ) || ! $product_class::is_preorder( $item['data'] ) ) {
				continue;
			}
			$item['data']->set_price( $pricing_class::adjust( (float) $item['data']->get_price( 'edit' ), $config ) );
			$pricing_class::lock_price( $item['data'] );
		}
	}

	/**
	 * @param mixed $base     Unit price.
	 * @param mixed $product  Product.
	 * @param mixed $quantity Quantity.
	 * @return mixed
	 */
	public function wholesaleBase( $base, $product, $quantity ) {
		return $product instanceof \WC_Product ? ( $this->wholesalePrice( $product, (int) $quantity ) ?? $base ) : $base;
	}

	/**
	 * @param mixed $base Price a discount is taken from.
	 * @param mixed $line Discount line.
	 * @return mixed
	 */
	public function discountBase( $base, $line ) {
		$start     = is_object( $line ) ? ( $line->start_price ?? null ) : null;
		$breakdown = is_object( $line ) && is_array( $line->item ?? null ) ? ( $line->item['visuaro']['breakdown'] ?? null ) : null;
		// The current price already holds the charges.
		if ( ! is_array( $breakdown ) || ! isset( $breakdown['unit_price'], $breakdown['base_price'] ) || abs( (float) $base - (float) $start ) < 0.00001 ) {
			return $base;
		}
		return (float) $base + max( 0.0, (float) $breakdown['unit_price'] - (float) $breakdown['base_price'] );
	}

	/**
	 * @param mixed $fixed    Price typed in for the currency, or null.
	 * @param mixed $product  Product.
	 * @param mixed $kind     price, regular_price or sale_price.
	 * @param mixed $currency Currency code.
	 * @return mixed
	 */
	public function fixedCurrencyPrice( $fixed, $product, $kind, $currency ) {
		if ( ! is_numeric( $fixed ) || 'price' !== $kind || ! $product instanceof \WC_Product || ! function_exists( 'divisero_convert' ) ) {
			return $fixed;
		}
		$charge = $this->cart->chargeOf( $product );
		return abs( $charge ) < 0.00001 ? $fixed : max( 0.0, (float) $fixed + (float) divisero_convert( $charge, (string) $currency ) );
	}

	/**
	 * Scontero marks a discounted price as being in the shopper's currency.
	 * The restored price is in the store currency again.
	 *
	 * @param mixed $product Product.
	 * @param mixed $item    Cart item.
	 */
	public function storeCurrencyAgain( $product, $item ): void {
		if ( $product instanceof \WC_Product && '' === $this->namedCurrency( $item ) && function_exists( 'divisero_mark_product_converted' ) && function_exists( 'divisero_get_base_currency' ) ) {
			divisero_mark_product_converted( $product, (string) divisero_get_base_currency() );
		}
	}

	/**
	 * A price the shopper named stays in the shopper's currency, so the
	 * charges are added in that currency.
	 *
	 * @param mixed $unit   Unit price with the charges.
	 * @param mixed $charge What the design adds, in the store currency.
	 * @param mixed $item   Cart item.
	 * @return mixed
	 */
	public function namedPrice( $unit, $charge, $item ) {
		$currency = $this->namedCurrency( $item );
		if ( '' === $currency || ! is_numeric( $unit ) || ! is_numeric( $charge ) || ! function_exists( 'divisero_convert' ) ) {
			return $unit;
		}
		return (float) $unit - (float) $charge + (float) divisero_convert( (float) $charge, $currency );
	}

	/**
	 * Notes a price Inputo and Divisero keep exactly as the shopper typed it.
	 *
	 * @param mixed $product Cart item product.
	 * @param mixed $stored  Named price in the store currency.
	 */
	public function namedPriceApplied( $product, $stored ): void {
		if ( ! $product instanceof \WC_Product || ! is_numeric( $stored ) || ! function_exists( 'divisero_get_active_currency' ) ) {
			return;
		}
		// The same amount means that nothing was converted.
		$same = abs( (float) $product->get_price( 'edit' ) - (float) $stored ) < 0.00001;
		$this->named[ spl_object_id( $product ) ] = $same ? '' : (string) divisero_get_active_currency();
	}

	/** @param mixed $item Cart item. */
	private function namedCurrency( $item ): string {
		if ( ! is_array( $item ) ) {
			return '';
		}
		$currency = $item['divisero_nyp_currency'] ?? '';
		if ( ! empty( $item['inputo_nyp'] ) && ( $item['data'] ?? null ) instanceof \WC_Product ) {
			$currency = $this->named[ spl_object_id( $item['data'] ) ] ?? '';
		}
		return is_string( $currency ) ? $currency : '';
	}

	/**
	 * @param mixed $text   Formatted amount.
	 * @param mixed $amount Amount in the store currency.
	 * @return mixed
	 */
	public function shopperCurrency( $text, $amount ) {
		foreach ( array( 'divisero_get_active_currency', 'divisero_get_base_currency', 'divisero_convert', 'divisero_format_price' ) as $needed ) {
			if ( ! function_exists( $needed ) ) {
				return $text;
			}
		}
		$settings = is_callable( array( '\Divisero\Core\Plugin', 'get' ) ) ? \Divisero\Core\Plugin::get( 'settings' ) : null;
		// The store may show other currencies but charge in its own.
		if ( is_object( $settings ) && is_callable( array( $settings, 'get' ) ) && 'base' === $settings->get( 'checkout_mode', 'selected' ) ) {
			return $text;
		}
		$currency = (string) divisero_get_active_currency();
		if ( '' === $currency || $currency === (string) divisero_get_base_currency() ) {
			return $text;
		}
		return (string) divisero_format_price( (float) divisero_convert( (float) $amount, $currency ), $currency );
	}

	/** The wholesale unit price for the current buyer, or null without one. */
	private function wholesalePrice( \WC_Product $product, int $quantity ): ?string {
		$service = $this->wholesale();
		if ( null === $service ) {
			return null;
		}
		$found = $service->resolve( $product, max( 1, $quantity ) );
		if ( ! is_array( $found ) || ! is_numeric( $found['price'] ?? null ) || ! \Mercenza\Pricing\PricingHooks::is_managed( $found ) ) {
			return null;
		}
		// Divisero converts wholesale prices itself. The cart line is converted once more later, charges included.
		if ( ! empty( $found['converted'] ) && ! empty( $found['currency'] ) && function_exists( 'divisero_convert' ) && function_exists( 'divisero_get_base_currency' ) ) {
			return (string) divisero_convert( (float) $found['price'], (string) divisero_get_base_currency(), (string) $found['currency'] );
		}
		return (string) $found['price'];
	}

	/** Mercenza's price service, when the plugin runs and offers what is needed. */
	private function wholesale(): ?object {
		if ( ! class_exists( '\Mercenza\Core\Plugin', false ) || ! is_callable( array( '\Mercenza\Pricing\PricingHooks', 'is_managed' ) ) || ! is_callable( array( '\Mercenza\Pricing\PricingHooks', 'priced_elsewhere' ) ) ) {
			return null;
		}
		try {
			$service = \Mercenza\Core\Plugin::instance()->container()->get( '\Mercenza\Pricing\PricingService' );
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_object( $service ) && is_callable( array( $service, 'resolve' ) ) ? $service : null;
	}

	/**
	 * @param array<string, mixed> $item Cart item.
	 */
	private function pricedByOthers( array $item ): bool {
		$this->asking = true;
		$others       = (bool) \Mercenza\Pricing\PricingHooks::priced_elsewhere( $item );
		$this->asking = false;
		return $others;
	}
}
