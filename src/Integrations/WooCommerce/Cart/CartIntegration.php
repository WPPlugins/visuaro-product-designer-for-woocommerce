<?php
/**
 * Cart integration.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce\Cart;

use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\DesignService;
use Visuaro\ProductDesigner\Domain\Preflight\ProductRules;
use Visuaro\ProductDesigner\Application\Service\PreflightService;
use Visuaro\ProductDesigner\Application\Service\PricingService;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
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
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), 10, 4 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'addItemData' ), 10, 3 );
		add_action( 'woocommerce_add_to_cart', array( $this, 'afterAdd' ), 10, 6 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'adjustPrices' ), 20 );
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

	public function validate( bool $passed, int $product_id, int $quantity, int $variation_id = 0 ): bool {
		if ( ! $this->configs->isEnabled( $product_id, $variation_id ) ) {
			return $passed;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$uuid = isset( $_POST[ self::FIELD_UUID ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::FIELD_UUID ] ) ) : '';
		$hash = isset( $_POST[ self::FIELD_HASH ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::FIELD_HASH ] ) ) : '';
		// phpcs:enable
		$config = $this->configs->resolve( $product_id, $variation_id );
		if ( '' === $uuid ) {
			if ( ! empty( $config['settings']['require_design'] ) ) {
				wc_add_notice( __( 'Please customize this product before adding it to the cart.', 'visuaro-product-designer-for-woocommerce' ), 'error' );
				return false;
			}
			return $passed;
		}
		$design = $this->designs->findByUuid( $uuid );
		if ( null === $design || ! $this->policy->canView( $design ) || (int) $design['product_id'] !== $product_id ) {
			wc_add_notice( __( 'The design could not be found. Please open the designer and try again.', 'visuaro-product-designer-for-woocommerce' ), 'error' );
			return false;
		}
		if ( '' !== $hash && ! hash_equals( (string) $design['content_hash'], $hash ) ) {
			wc_add_notice( __( 'The design changed since it was last saved. Please save it again.', 'visuaro-product-designer-for-woocommerce' ), 'error' );
			return false;
		}
		$document = $this->design_service->document( (int) $design['id'] );
		// The product's own restrictions apply even when the print check does not block the cart.
		$broken = null !== $document ? ProductRules::findings( $document, is_array( $config['settings'] ?? null ) ? $config['settings'] : array() ) : array();
		if ( array() !== $broken ) {
			wc_add_notice( $broken[0]->message, 'error' );
			return false;
		}
		if ( $this->settings->bool( 'require_preflight_pass' ) ) {
			$report = null !== $document ? $this->preflight->run( $document, $product_id, $variation_id ) : null;
			if ( null !== $report && $report->hasBlockers() ) {
				/**
				 * Fires when a design is kept out of the cart because the print check found blockers.
				 *
				 * @since 1.0.0
				 * @param array<string, mixed>                                      $design     Design row.
				 * @param \Visuaro\ProductDesigner\Domain\Preflight\PreflightReport $report     Report.
				 * @param int                                                       $product_id Product.
				 */
				do_action( 'visuaro/cart/preflight_blocked', $design, $report, $product_id );
				wc_add_notice( __( 'The design has problems that must be fixed before ordering. Open the designer to review them.', 'visuaro-product-designer-for-woocommerce' ), 'error' );
				return false;
			}
		}
		return $passed;
	}

	/**
	 * @param array<string, mixed> $cart_item_data Data.
	 * @return array<string, mixed>
	 */
	public function addItemData( array $cart_item_data, int $product_id, int $variation_id ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$uuid    = isset( $_POST[ self::FIELD_UUID ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::FIELD_UUID ] ) ) : '';
		$replace = isset( $_POST[ self::FIELD_CART_KEY ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::FIELD_CART_KEY ] ) ) : '';
		// phpcs:enable
		if ( '' === $uuid ) {
			return $cart_item_data;
		}
		$design = $this->designs->findByUuid( $uuid );
		if ( null === $design || ! $this->policy->canView( $design ) ) {
			return $cart_item_data;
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

	public function adjustPrices( \WC_Cart $cart ): void {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item['visuaro']['design_id'] ) || ! isset( $item['data'] ) ) {
				continue;
			}
			$document = $this->design_service->document( (int) $item['visuaro']['design_id'], (int) $item['visuaro']['version_id'] );
			if ( null === $document ) {
				continue;
			}
			$product_id   = (int) $item['product_id'];
			$variation_id = (int) ( $item['variation_id'] ?? 0 );
			$breakdown    = $this->pricing->quote( $document, $product_id, $variation_id, (int) $item['quantity'] );
			$item['data']->set_price( $breakdown->unitPrice() );
			$cart->cart_contents[ $key ]['visuaro']['breakdown'] = $breakdown->toArray();
			$cart->cart_contents[ $key ]['visuaro']['views']     = $document->usedViewIds();
		}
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
