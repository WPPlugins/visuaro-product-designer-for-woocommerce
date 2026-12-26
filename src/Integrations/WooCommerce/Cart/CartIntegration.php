<?php
/**
 * Cart integration.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce\Cart;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\DesignService;
use Visuaro\ProductDesigner\Domain\Preflight\ProductRules;
use Visuaro\ProductDesigner\Application\Service\PreflightService;
use Visuaro\ProductDesigner\Application\Service\PricingService;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\Pricing\PriceBreakdown;
use Visuaro\ProductDesigner\Security\Policy\DesignPolicy;

defined( 'ABSPATH' ) || exit;

/**
 * Attaches the design to the cart item, re-prices it server side, renders
 * the thumbnail and breakdown in the cart, and supports editing from the cart.
 */
final class CartIntegration {

	private DesignRepository $designs;
	private DesignService $design_service;
	private DesignPolicy $policy;
	private PricingService $pricing;
	private PreflightService $preflight;
	private ProductConfigService $configs;
	private AnalyticsService $analytics;
	private Settings $settings;
	/** @var array<string, string> Design fields of the current Store API add to cart request. */
	private array $store_api = array();
	/** @var array<string, bool> Designs that passed every check in this request. */
	private array $accepted = array();
	/** @var array<int, array{product: \WC_Product, start: string, charge: float, set: ?float, end: ?float}> Prices of designed items in this request, by product object. The object is kept so its id is not reused. */
	private array $priced = array();
	public const FIELD_UUID     = 'visuaro_design';
	public const FIELD_HASH     = 'visuaro_hash';
	public const FIELD_CART_KEY = 'visuaro_replace';

	public function __construct( DesignRepository $designs, DesignService $design_service, DesignPolicy $policy, PricingService $pricing, PreflightService $preflight, ProductConfigService $configs, AnalyticsService $analytics, Settings $settings ) {
		$this->designs        = $designs;
		$this->design_service = $design_service;
		$this->policy         = $policy;
		$this->pricing        = $pricing;
		$this->preflight      = $preflight;
		$this->configs        = $configs;
		$this->analytics      = $analytics;
		$this->settings       = $settings;
	}

	public function register(): void {
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), 10, 6 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'addItemData' ), 10, 3 );
		add_filter( 'woocommerce_store_api_add_to_cart_data', array( $this, 'storeApiData' ), 10, 2 );
		add_filter( 'woocommerce_order_again_cart_item_data', array( $this, 'orderAgainData' ), 10, 3 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'afterAdd' ), 10, 6 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'startPrices' ), -1000 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'adjustPreorders' ), 19 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'adjustPrices' ), 20 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'finishPrices' ), PHP_INT_MAX );
		add_filter( 'woocommerce_get_item_data', array( $this, 'itemData' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'thumbnail' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_name', array( $this, 'editLink' ), 10, 3 );
		add_filter( 'woocommerce_cart_item_permalink', array( $this, 'permalink' ), 10, 2 );
		add_filter( 'woocommerce_store_api_cart_item_images', array( $this, 'blockImages' ), 10, 3 );
	}

	/**
	 * Show the design thumbnail in the Cart and Checkout blocks.
	 *
	 * @param list<object>         $images    Image objects.
	 * @param array<string, mixed> $cart_item Cart item.
	 * @return list<object>
	 */
	public function blockImages( array $images, array $cart_item, string $cart_item_key ): array {
		$thumb = $cart_item['visuaro']['thumbnail'] ?? null;
		if ( empty( $thumb ) ) {
			return $images;
		}
		$thumb = \Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver::currentUrl( (string) $thumb );
		return array(
			(object) array(
				'id'        => 0,
				'src'       => (string) $thumb,
				'thumbnail' => (string) $thumb,
				'srcset'    => '',
				'sizes'     => '',
				'name'      => __( 'Your design', 'visuaro-product-designer-for-woocommerce' ),
				'alt'       => __( 'Your design', 'visuaro-product-designer-for-woocommerce' ),
			),
		);
	}

	/**
	 * Design fields of the add to cart request being handled. The Store API
	 * (Cart and product blocks) passes them as request parameters, classic
	 * forms post them, and the "add to cart" link the designer falls back to
	 * carries them in the query string.
	 */
	private function requestField( string $name ): string {
		if ( isset( $this->store_api[ $name ] ) ) {
			return $this->store_api[ $name ];
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Add to cart requests carry no nonce in WooCommerce; the design is checked against its owner below.
		if ( isset( $_POST[ $name ] ) ) {
			return sanitize_text_field( wp_unslash( (string) $_POST[ $name ] ) );
		}
		if ( isset( $_GET[ $name ], $_GET['add-to-cart'] ) ) {
			return sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) );
		}
		// phpcs:enable
		return '';
	}

	/**
	 * Store API add to cart (blocks): keep the request's design fields for the
	 * validation and cart item data filters that run next.
	 *
	 * @param array<string, mixed> $data    Add to cart data.
	 * @param \WP_REST_Request     $request Store API request.
	 * @return array<string, mixed>
	 */
	public function storeApiData( array $data, $request ): array {
		$this->store_api = array();
		if ( $request instanceof \WP_REST_Request ) {
			$extension = $request->get_param( 'extensions' );
			$extension = is_array( $extension ) && is_array( $extension['visuaro'] ?? null ) ? $extension['visuaro'] : array();
			foreach (
				array(
					self::FIELD_UUID     => 'design',
					self::FIELD_HASH     => 'hash',
					self::FIELD_CART_KEY => 'replace',
				) as $field => $short
			) {
				$value = $request->get_param( $field ) ?? ( $extension[ $short ] ?? null );
				if ( is_scalar( $value ) && '' !== (string) $value ) {
					$this->store_api[ $field ] = sanitize_text_field( (string) $value );
				}
			}
		}
		return $data;
	}

	/**
	 * Order again: the new cart item reuses the ordered design version, so the
	 * reorder prints the same artwork at the designed price.
	 *
	 * @param array<string, mixed>   $data  Cart item data.
	 * @param \WC_Order_Item_Product $item  Ordered item.
	 * @param \WC_Order              $order Order.
	 * @return array<string, mixed>
	 */
	public function orderAgainData( array $data, $item, $order ): array {
		if ( ! $item instanceof \WC_Order_Item_Product ) {
			return $data;
		}
		$uuid    = (string) $item->get_meta( '_visuaro_design', true );
		$version = (int) $item->get_meta( '_visuaro_version', true );
		$design  = '' !== $uuid ? $this->designs->findByUuid( $uuid ) : null;
		if ( null === $design || ! $this->policy->canView( $design ) ) {
			return $data;
		}
		$version = $version > 0 ? $version : (int) $design['current_version_id'];
		$this->design_service->pinVersion( $version );
		$data['visuaro'] = array(
			'uuid'       => (string) $design['uuid'],
			'design_id'  => (int) $design['id'],
			'version_id' => $version,
			'hash'       => (string) $design['content_hash'],
			'thumbnail'  => $this->design_service->thumbnailUrl( $design ),
			'views'      => array(),
			'replace'    => '',
		);
		return $data;
	}

	/**
	 * @param array<string, mixed> $variations     Variation attributes (unused).
	 * @param array<string, mixed> $cart_item_data Cart item data (set by Order again).
	 */
	public function validate( bool $passed, int $product_id, int $quantity, int $variation_id = 0, $variations = array(), $cart_item_data = array() ): bool {
		if ( 0 === $variation_id ) {
			// WooCommerce's AJAX add to cart validates a variation by its own id.
			$variation = wc_get_product( $product_id );
			if ( $variation instanceof \WC_Product_Variation ) {
				$variation_id = $product_id;
				$product_id   = (int) $variation->get_parent_id();
			}
		}
		if ( ! $this->configs->isEnabled( $product_id, $variation_id ) ) {
			return $passed;
		}
		// Order again brings its design along: it was checked when it was first ordered.
		if ( is_array( $cart_item_data ) && ! empty( $cart_item_data['visuaro']['design_id'] ) ) {
			$ordered = $this->design_service->document( (int) $cart_item_data['visuaro']['design_id'], (int) ( $cart_item_data['visuaro']['version_id'] ?? 0 ) ?: null );
			if ( null !== $ordered && ! $this->configs->sizeAllowed( $ordered, $product_id, $variation_id ) ) {
				wc_add_notice( $this->wrongSize(), 'error' );
				return false;
			}
			return $passed;
		}
		$uuid   = $this->requestField( self::FIELD_UUID );
		$hash   = $this->requestField( self::FIELD_HASH );
		$config = $this->configs->resolve( $product_id, $variation_id );
		if ( '' === $uuid ) {
			if ( ! empty( $config['settings']['require_design'] ) ) {
				wc_add_notice( __( 'Please customize this product before adding it to the cart.', 'visuaro-product-designer-for-woocommerce' ), 'error' );
				return false;
			}
			return $passed;
		}
		$problem = $this->problem( $this->designs->findByUuid( $uuid ), $hash, $product_id, $variation_id );
		if ( null !== $problem ) {
			wc_add_notice( $problem, 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Why a design may not be ordered with this product, or null when it may.
	 *
	 * @param array<string, mixed>|null $design Design row.
	 */
	public function problem( ?array $design, string $hash, int $product_id, int $variation_id ): ?string {
		if ( null === $design || ! $this->policy->canView( $design ) || (int) $design['product_id'] !== $product_id ) {
			return __( 'The design could not be found. Please open the designer and try again.', 'visuaro-product-designer-for-woocommerce' );
		}
		if ( '' !== $hash && ! hash_equals( (string) $design['content_hash'], $hash ) ) {
			return __( 'The design changed since it was last saved. Please save it again.', 'visuaro-product-designer-for-woocommerce' );
		}
		$checked = $design['id'] . '|' . $design['current_version_id'] . '|' . $product_id . '|' . $variation_id;
		if ( isset( $this->accepted[ $checked ] ) ) {
			return null;
		}
		$document = $this->design_service->document( (int) $design['id'], (int) $design['current_version_id'] ?: null );
		if ( null === $document ) {
			return __( 'The design could not be found. Please open the designer and try again.', 'visuaro-product-designer-for-woocommerce' );
		}
		// A design made for another variation with another print size would print at the wrong size.
		if ( ! $this->configs->fits( $document, $product_id, $variation_id ) ) {
			return $this->wrongSize();
		}
		// The product's own restrictions apply even when the print check does not block the cart.
		$config = $this->configs->resolve( $product_id, $variation_id );
		$broken = ProductRules::findings( $document, is_array( $config['settings'] ?? null ) ? $config['settings'] : array() );
		if ( array() !== $broken ) {
			return $broken[0]->message;
		}
		if ( $this->settings->bool( 'require_preflight_pass' ) ) {
			$report = $this->preflight->run( $document, $product_id, $variation_id );
			if ( $report->hasBlockers() ) {
				/**
				 * Fires when a design is kept out of the cart because the print check found blockers.
				 *
				 * @since 1.0.0
				 * @param array<string, mixed>                                      $design     Design row.
				 * @param \Visuaro\ProductDesigner\Domain\Preflight\PreflightReport $report     Report.
				 * @param int                                                       $product_id Product.
				 */
				do_action( 'visuaro/cart/preflight_blocked', $design, $report, $product_id );
				return __( 'The design has problems that must be fixed before ordering. Open the designer to review them.', 'visuaro-product-designer-for-woocommerce' );
			}
		}
		$this->accepted[ $checked ] = true;
		return null;
	}

	/**
	 * @param array<string, mixed> $cart_item_data Data.
	 * @return array<string, mixed>
	 * @throws \Exception When the design may not be ordered with this product.
	 */
	public function addItemData( array $cart_item_data, int $product_id, int $variation_id ): array {
		if ( ! empty( $cart_item_data['visuaro']['design_id'] ) ) {
			return $cart_item_data;
		}
		$uuid    = $this->requestField( self::FIELD_UUID );
		$replace = $this->requestField( self::FIELD_CART_KEY );
		if ( '' === $uuid ) {
			return $cart_item_data;
		}
		if ( ! $this->configs->isEnabled( $product_id, $variation_id ) ) {
			return $cart_item_data;
		}
		// The same checks as validate(): not every way into the cart runs that filter with the ids used here.
		$design  = $this->designs->findByUuid( $uuid );
		$problem = $this->problem( $design, $this->requestField( self::FIELD_HASH ), $product_id, $variation_id );
		if ( null !== $problem ) {
			if ( array() !== $this->store_api && class_exists( RouteException::class ) ) {
				throw new RouteException( 'visuaro_design', esc_html( $problem ), 400 );
			}
			// WooCommerce shows the message as a notice and adds nothing.
			throw new \Exception( esc_html( $problem ) );
		}
		$cart_item_data['visuaro'] = array(
			'uuid'       => (string) $design['uuid'],
			'design_id'  => (int) $design['id'],
			'version_id' => (int) $design['current_version_id'],
			'hash'       => (string) $design['content_hash'],
			'thumbnail'  => $this->design_service->thumbnailUrl( $design ),
			'views'      => array(),
			'replace'    => $replace,
		);
		$this->design_service->pinVersion( (int) $design['current_version_id'] );
		if ( WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $key => $item ) {
				// Reopened designs replace their own line instead of adding a duplicate.
				if ( $key === $replace || ( ( $item['visuaro']['uuid'] ?? '' ) === $cart_item_data['visuaro']['uuid'] ) ) {
					WC()->cart->remove_cart_item( $key );
				}
			}
		}
		return $cart_item_data;
	}

	/**
	 * @param array<string, mixed> $cart_item_data Data.
	 */
	public function afterAdd( string $cart_item_key, int $product_id, int $quantity, int $variation_id, array $variation, array $cart_item_data ): void {
		if ( empty( $cart_item_data['visuaro']['design_id'] ) ) {
			return;
		}
		$this->designs->update(
			(int) $cart_item_data['visuaro']['design_id'],
			array(
				'status'     => 'in_cart',
				'updated_at' => $this->designs->now(),
			)
		);
		$this->analytics->record( 'add_to_cart', $product_id, (int) $cart_item_data['visuaro']['design_id'] );
	}

	/**
	 * Puts designed items back to the price they had before the last
	 * calculation. Totals are calculated several times per request on the same
	 * product objects, and discount, wholesale and add-on plugins change the
	 * price as well, before or after Visuaro. Starting over each time keeps
	 * every charge and discount from being applied twice. A price that was
	 * changed between two calculations is the new starting price.
	 */
	public function startPrices( \WC_Cart $cart ): void {
		foreach ( $this->designedItems( $cart ) as $item ) {
			$product = $item['data'];
			$id      = spl_object_id( $product );
			$current = (string) $product->get_price( 'edit' );
			$last    = $this->priced[ $id ] ?? null;
			if ( null !== $last && ( self::samePrice( $current, $last['end'] ) || self::samePrice( $current, $last['set'] ) ) ) {
				$current = $last['start'];
				$product->set_price( $current );
				/**
				 * Fires when a designed cart item is back at its price before
				 * the last calculation, so notes kept about the old price can go.
				 *
				 * @since 1.6.1
				 * @param \WC_Product          $product Cart item product.
				 * @param array<string, mixed> $item    Cart item.
				 */
				do_action( 'visuaro/cart/price_restored', $product, $item );
			}
			$this->priced[ $id ] = array(
				'product' => $product,
				'start'   => $current,
				'charge'  => 0.0,
				'set'     => null,
				'end'     => null,
			);
		}
	}

	/** Remembers the price every plugin together arrived at. */
	public function finishPrices( \WC_Cart $cart ): void {
		foreach ( $this->designedItems( $cart ) as $item ) {
			$product = $item['data'];
			$id      = spl_object_id( $product );
			if ( isset( $this->priced[ $id ] ) ) {
				$this->priced[ $id ]['end'] = (float) $product->get_price( 'edit' );
			}
		}
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function designedItems( \WC_Cart $cart ): array {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return array();
		}
		$items = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item['visuaro']['design_id'] ) && ( $item['data'] ?? null ) instanceof \WC_Product ) {
				$items[] = $item;
			}
		}
		return $items;
	}

	/** What the design adds to the unit price of a cart product, in the store currency. */
	public function chargeOf( \WC_Product $product ): float {
		$known = $this->priced[ spl_object_id( $product ) ] ?? null;
		return null !== $known && $known['product'] === $product ? $known['charge'] : 0.0;
	}

	private static function samePrice( string $price, ?float $other ): bool {
		return null !== $other && abs( (float) $price - $other ) < 0.00001;
	}

	/**
	 * Pre-orders of Anticipo get their charges first, so the deposit and the
	 * balance are worked out from the whole price, design included.
	 */
	public function adjustPreorders( \WC_Cart $cart ): void {
		$this->applyCharges( $cart, true );
	}

	public function adjustPrices( \WC_Cart $cart ): void {
		$this->applyCharges( $cart, false );
	}

	private function applyCharges( \WC_Cart $cart, bool $preorders ): void {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['visuaro']['design_id'] ) || ! isset( $item['data'] ) ) {
				continue;
			}
			// A price the customer names is set later and would replace the charges.
			$preorder = ! empty( $item['anticipo_po'] ) && empty( $item['inputo_nyp'] );
			if ( $preorders !== $preorder ) {
				continue;
			}
			$document = $this->design_service->cartDocument( (int) $item['visuaro']['design_id'], (int) $item['visuaro']['version_id'], (string) ( $item['visuaro']['hash'] ?? '' ) );
			// A size the store stopped offering while the item was in the cart has no price any more.
			if ( null === $document || ! $this->configs->sizeAllowed( $document, (int) $item['product_id'], (int) ( $item['variation_id'] ?? 0 ) ) ) {
				// Never sell a designed item at the plain product price: the design it was added with is gone.
				$cart->remove_cart_item( $key );
				if ( function_exists( 'wc_add_notice' ) && ! wc_has_notice( $this->missingNotice(), 'notice' ) ) {
					wc_add_notice( $this->missingNotice(), 'notice' );
				}
				continue;
			}
			$product_id   = (int) $item['product_id'];
			$variation_id = (int) ( $item['variation_id'] ?? 0 );
			$base         = (float) $item['data']->get_price( 'edit' );
			$breakdown    = $this->pricing->quote( $document, $product_id, $variation_id, (int) $item['quantity'], $base );
			/**
			 * Filter the price breakdown of one designed cart line, for example
			 * to charge one time fees once across several lines of one order.
			 *
			 * @since 1.2.0
			 * @param PriceBreakdown       $breakdown Breakdown of the line.
			 * @param array<string, mixed> $item      Cart item.
			 * @param string               $key       Cart item key.
			 * @param DesignDocument       $document  Design the line was added with.
			 */
			$filtered  = apply_filters( 'visuaro/cart/item_breakdown', $breakdown, $item, (string) $key, $document );
			$breakdown = $filtered instanceof PriceBreakdown ? $filtered : $breakdown;
			/**
			 * Filter the unit price set on a designed cart item.
			 *
			 * @since 1.6.1
			 * @param float                $unit   Unit price with the charges.
			 * @param float                $charge What the design adds, in the store currency.
			 * @param array<string, mixed> $item   Cart item.
			 */
			$unit = apply_filters( 'visuaro/cart/unit_price', $breakdown->unitPrice(), $breakdown->unitPrice() - $base, $item );
			$item['data']->set_price( is_numeric( $unit ) ? (float) $unit : $breakdown->unitPrice() );
			$id = spl_object_id( $item['data'] );
			if ( isset( $this->priced[ $id ] ) ) {
				$this->priced[ $id ]['set']    = (float) $item['data']->get_price( 'edit' );
				$this->priced[ $id ]['charge'] = $breakdown->unitPrice() - $base;
			}
			$cart->cart_contents[ $key ]['visuaro']['breakdown'] = $breakdown->toArray();
			$cart->cart_contents[ $key ]['visuaro']['views']     = $document->usedViewIds();
		}
	}

	private function wrongSize(): string {
		return __( 'This design was made for a different size. Open the designer again so it fits the size you chose.', 'visuaro-product-designer-for-woocommerce' );
	}

	private function missingNotice(): string {
		return __( 'A designed item was removed from your cart because its design is no longer available. Please open the designer and add it again.', 'visuaro-product-designer-for-woocommerce' );
	}

	/**
	 * @param list<array<string, string>> $data Item data.
	 * @param array<string, mixed>        $item Cart item.
	 * @return list<array<string, string>>
	 */
	public function itemData( array $data, array $item ): array {
		if ( empty( $item['visuaro']['uuid'] ) ) {
			return $data;
		}
		$data[] = array(
			'key'   => __( 'Design', 'visuaro-product-designer-for-woocommerce' ),
			'value' => substr( (string) $item['visuaro']['uuid'], 0, 8 ),
		);
		foreach ( $item['visuaro']['breakdown']['lines'] ?? array() as $line ) {
			$data[] = array(
				'key'   => (string) $line['label'],
				'value' => wc_price( (float) $line['amount'] ) . ( ! empty( $line['per_unit'] ) ? '' : ' <small>' . esc_html__( '(one time)', 'visuaro-product-designer-for-woocommerce' ) . '</small>' ),
			);
		}
		return $data;
	}

	/**
	 * @param array<string, mixed> $item Cart item.
	 */
	public function thumbnail( string $html, array $item, string $key ): string {
		$thumb = $item['visuaro']['thumbnail'] ?? null;
		if ( empty( $thumb ) ) {
			return $html;
		}
		$thumb = \Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver::currentUrl( (string) $thumb );
		return sprintf( '<img src="%s" alt="%s" class="dsgn-cart-thumb" width="80" height="80" loading="lazy" style="object-fit:contain;background:#fff"/>', esc_url( (string) $thumb ), esc_attr__( 'Your design', 'visuaro-product-designer-for-woocommerce' ) );
	}

	/**
	 * @param array<string, mixed> $item Cart item.
	 */
	public function editLink( string $html, array $item, string $key ): string {
		if ( empty( $item['visuaro']['uuid'] ) ) {
			return $html;
		}
		$product = wc_get_product( (int) $item['product_id'] );
		if ( ! $product ) {
			return $html;
		}
		$url = add_query_arg(
			array(
				'visuaro_design' => $item['visuaro']['uuid'],
				'visuaro_cart'   => $key,
			),
			$product->get_permalink()
		);
		return $html . sprintf( ' <a class="dsgn-cart-edit" href="%s">%s</a>', esc_url( $url ), esc_html__( 'Edit design', 'visuaro-product-designer-for-woocommerce' ) );
	}

	/**
	 * @param array<string, mixed> $item Cart item.
	 */
	public function permalink( string $permalink, array $item ): string {
		if ( empty( $item['visuaro']['uuid'] ) || '' === $permalink ) {
			return $permalink;
		}
		$args = array( 'visuaro_design' => $item['visuaro']['uuid'] );
		if ( ! empty( $item['key'] ) ) {
			$args['visuaro_cart'] = (string) $item['key'];
		}
		return add_query_arg( $args, $permalink );
	}
}
