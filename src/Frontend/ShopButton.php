<?php
/**
 * Button of designer products in product lists.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Frontend;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;

defined( 'ABSPATH' ) || exit;

/**
 * On the shop page, in related products and in product blocks, a product with
 * the designer leads to the designer instead of going into the cart without a
 * design. Products with options lead to the product page, where they are
 * chosen first.
 */
final class ShopButton {

	/** Part of the product address that opens the designer (see main.ts). */
	public const HASH = '#customize';

	private ProductConfigService $service;
	private ProductConfigRepository $configs;
	private Settings $settings;
	private EditorMount $mount;

	public function __construct( ProductConfigService $service, ProductConfigRepository $configs, Settings $settings, EditorMount $mount ) {
		$this->service  = $service;
		$this->configs  = $configs;
		$this->settings = $settings;
		$this->mount    = $mount;
	}

	public function register(): void {
		add_filter( 'woocommerce_product_supports', array( $this, 'supports' ), 10, 3 );
		add_filter( 'woocommerce_product_has_options', array( $this, 'hasOptions' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_url', array( $this, 'url' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( $this, 'text' ), 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_description', array( $this, 'description' ), 10, 2 );
	}

	/** @param mixed $product Product. */
	private function customizes( $product ): bool {
		if ( ! $product instanceof \WC_Product || ! $product->is_type( array( 'simple', 'variable' ) ) || ! $product->is_purchasable() || ! $product->is_in_stock() || ! $this->service->isEnabled( $product->get_id() ) ) {
			return false;
		}
		$customize = 'customize' === $this->settings->string( 'shop_button' );
		if ( ! $customize ) {
			// A product that cannot be bought without a design never offers it.
			$config    = $this->service->resolve( $product->get_id() );
			$customize = ! empty( $config['settings']['require_design'] );
		}
		/**
		 * Filter whether a product's button in product lists leads to the designer.
		 *
		 * @since 1.7.0
		 * @param bool        $customize Whether it leads to the designer.
		 * @param \WC_Product $product   Product.
		 */
		return (bool) apply_filters( 'visuaro/shop/customize', $customize, $product );
	}

	/**
	 * @param mixed $supports Supported.
	 * @param mixed $feature  Feature.
	 * @param mixed $product  Product.
	 */
	public function supports( $supports, $feature = '', $product = null ): bool {
		return (bool) $supports && ! ( 'ajax_add_to_cart' === $feature && $this->customizes( $product ) );
	}

	/**
	 * Blocks that build the button in the browser only link to the product
	 * when it has options. A design is one.
	 *
	 * @param mixed $has     Has options.
	 * @param mixed $product Product.
	 */
	public function hasOptions( $has, $product = null ): bool {
		return (bool) $has || $this->customizes( $product );
	}

	/**
	 * @param mixed $url     Address.
	 * @param mixed $product Product.
	 */
	public function url( $url, $product = null ): string {
		return $this->customizes( $product ) ? $product->get_permalink() . ( $product->is_type( 'simple' ) ? self::HASH : '' ) : (string) $url;
	}

	/**
	 * @param mixed $text    Label.
	 * @param mixed $product Product.
	 */
	public function text( $text, $product = null ): string {
		if ( ! $this->customizes( $product ) ) {
			return (string) $text;
		}
		$row   = $this->configs->findForProduct( $product->get_id() );
		$label = (string) ( $row['settings']['button_text'] ?? '' );
		return $this->mount->buttonLabel( '' !== $label ? $label : $this->settings->string( 'button_text' ), $product->get_id() );
	}

	/**
	 * What screen readers announce.
	 *
	 * @param mixed $text    Description.
	 * @param mixed $product Product.
	 */
	public function description( $text, $product = null ): string {
		if ( ! $this->customizes( $product ) ) {
			return (string) $text;
		}
		/* translators: 1: button text such as Customize, 2: product name */
		return sprintf( __( '%1$s: %2$s', 'visuaro-product-designer-for-woocommerce' ), wp_strip_all_tags( (string) $product->add_to_cart_text() ), wp_strip_all_tags( $product->get_name() ) );
	}
}
