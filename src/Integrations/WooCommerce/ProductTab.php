<?php
/**
 * Product data tab.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "Designer" tab to the product data box for enabling and configuring
 * customization per product.
 */
final class ProductTab {

	private ProductConfigRepository $configs;
	private TemplateRepository $templates;
	private AuditLogger $audit;
	private ?Settings $store;

	/** Largest print area side accepted, in millimetres (20 m). */
	private const MAX_SIDE_MM = 20000.0;
	/** Largest bleed or safe margin accepted, in millimetres. */
	private const MAX_MARGIN_MM = 500.0;

	public function __construct( ProductConfigRepository $configs, TemplateRepository $templates, AuditLogger $audit, ?Settings $store = null ) {
		$this->configs   = $configs;
		$this->templates = $templates;
		$this->audit     = $audit;
		$this->store     = $store;
	}

	/** The store's measurement unit (mm, cm or in). */
	private function unit(): string {
		return null !== $this->store ? $this->store->unit() : 'mm';
	}

	public function register(): void {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ), 20 );
	}

	/**
	 * @param array<string, array<string, mixed>> $tabs Tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public function tab( array $tabs ): array {
		$tabs['visuaro'] = array(
			'label'    => __( 'Designer', 'visuaro-product-designer-for-woocommerce' ),
			'target'   => 'visuaro_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 75,
		);
		return $tabs;
	}

	public function panel(): void {
		global $post;
		if ( ! current_user_can( CapabilityMap::MANAGE_PRODUCTS ) ) {
			return;
		}
		$config    = $this->configs->findForProduct( (int) $post->ID );
		$settings  = is_array( $config['settings'] ?? null ) ? $config['settings'] : array();
		$enabled   = null !== $config && 1 === (int) $config['enabled'];
		$templates = $this->templates->listByType( 'mockup', null, 500 );
		$methods   = PrintMethod::cases();
		$unit       = $this->unit();
		$unit_label = null !== $this->store ? $this->store->unitLabel() : 'mm';
		$view      = VISUARO_PATH . 'templates/admin/product-tab.php';
		if ( is_file( $view ) ) {
			include $view;
		}
	}

	public function save( int $product_id ): void {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['woocommerce_meta_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( CapabilityMap::MANAGE_PRODUCTS ) || ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		// Nonce verified above with WooCommerce's product data nonce. Sanitized on arrival; each value is then validated by key below.
		$raw = isset( $_POST['visuaro'] ) && is_array( $_POST['visuaro'] ) ? map_deep( wp_unslash( $_POST['visuaro'] ), 'sanitize_textarea_field' ) : array();

		$enabled  = ! empty( $raw['enabled'] );
		$template = absint( $raw['template_id'] ?? 0 );
		// Sizes arrive in the unit the form was shown in (a form without it predates the setting and is in mm).
		$unit   = Units::displayUnit( (string) ( $raw['unit'] ?? 'mm' ) );
		$length = static function ( string $key, float $fallback_mm, float $min_mm, float $max_mm ) use ( $raw, $unit ): float {
			$value = $raw[ $key ] ?? null;
			$mm    = is_numeric( $value ) ? Units::displayToMm( (float) $value, $unit ) : $fallback_mm;
			return min( $max_mm, max( $min_mm, $mm ) );
		};
		$settings = array(
			// Empty means "use the store default" (Settings, Print output).
			'print_method'    => sanitize_key( (string) ( $raw['print_method'] ?? '' ) ),
			'width_mm'        => $length( 'width_mm', 200.0, 1.0, self::MAX_SIDE_MM ),
			'height_mm'       => $length( 'height_mm', 250.0, 1.0, self::MAX_SIDE_MM ),
			'bleed_mm'        => $length( 'bleed_mm', 0.0, 0.0, self::MAX_MARGIN_MM ),
			'safe_mm'         => $length( 'safe_mm', 3.0, 0.0, self::MAX_MARGIN_MM ),
			'target_dpi'      => isset( $raw['target_dpi'] ) && '' !== $raw['target_dpi'] ? min( 2400, max( 36, absint( $raw['target_dpi'] ) ) ) : '',
			'allow_uploads'   => ! empty( $raw['allow_uploads'] ),
			'allow_text'      => ! empty( $raw['allow_text'] ),
			'allow_shapes'    => ! empty( $raw['allow_shapes'] ),
			'allow_clipart'   => ! empty( $raw['allow_clipart'] ),
			'allow_qr'        => ! empty( $raw['allow_qr'] ),
			'require_design'  => ! empty( $raw['require_design'] ),
			'button_text'     => sanitize_text_field( (string) ( $raw['button_text'] ?? '' ) ),
			'max_layers'      => max( 1, absint( $raw['max_layers'] ?? 200 ) ),
			// Empty follows Settings, General, Customer layout.
			'editor_layout'   => in_array( (string) ( $raw['editor_layout'] ?? '' ), array( 'studio', 'simple' ), true ) ? (string) $raw['editor_layout'] : '',
		);
		foreach ( array( 'pricing_base', 'pricing_per_print_area', 'pricing_per_text', 'pricing_per_image', 'pricing_per_upload', 'pricing_per_cm2' ) as $key ) {
			$price            = isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ? (float) $raw[ $key ] : null;
			$settings[ $key ] = null !== $price && is_finite( $price ) ? (string) min( 1000000.0, max( 0.0, $price ) ) : '';
		}
		/**
		 * Fires when the product Designer tab is saved, after the nonce and
		 * capability checks, so extensions can save their own options.
		 *
		 * @since 1.0.0
		 * @param int                  $product_id Product.
		 * @param array<string, mixed> $raw        Submitted visuaro[] values, already passed through sanitize_textarea_field().
		 */
		do_action( 'visuaro/product/tab/save', $product_id, $raw );
		$before = $this->configs->findForProduct( $product_id );
		$this->configs->upsert( $product_id, 0, $template > 0 ? $template : null, $enabled, $settings );
		$this->audit->record(
			'product.config_saved',
			'product',
			$product_id,
			is_array( $before ) ? array(
				'enabled'     => $before['enabled'],
				'template_id' => $before['template_id'],
			) : null,
			array(
				'enabled'     => $enabled ? 1 : 0,
				'template_id' => $template,
			)
		);
	}
}
