<?php
/**
 * Product data tab.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce;

use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "Designer" tab to the product data box for enabling and configuring
 * customization per product.
 */
final class ProductTab {

	private ProductConfigRepository $configs;
	private TemplateRepository $templates;
	private AuditLogger $audit;
	public function __construct( ProductConfigRepository $configs, TemplateRepository $templates, AuditLogger $audit ) {
		$this->configs   = $configs;
		$this->templates = $templates;
		$this->audit     = $audit;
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
		$settings = array(
			// Empty means "use the store default" (Settings, Print output).
			'print_method'    => sanitize_key( (string) ( $raw['print_method'] ?? '' ) ),
			'width_mm'        => max( 1, (float) ( $raw['width_mm'] ?? 200 ) ),
			'height_mm'       => max( 1, (float) ( $raw['height_mm'] ?? 250 ) ),
			'bleed_mm'        => max( 0, (float) ( $raw['bleed_mm'] ?? 0 ) ),
			'safe_mm'         => max( 0, (float) ( $raw['safe_mm'] ?? 3 ) ),
			'target_dpi'      => isset( $raw['target_dpi'] ) && '' !== $raw['target_dpi'] ? min( 2400, max( 36, absint( $raw['target_dpi'] ) ) ) : '',
			'allow_uploads'   => ! empty( $raw['allow_uploads'] ),
			'allow_text'      => ! empty( $raw['allow_text'] ),
			'allow_shapes'    => ! empty( $raw['allow_shapes'] ),
			'allow_clipart'   => ! empty( $raw['allow_clipart'] ),
			'allow_qr'        => ! empty( $raw['allow_qr'] ),
			'require_design'  => ! empty( $raw['require_design'] ),
			'button_text'     => sanitize_text_field( (string) ( $raw['button_text'] ?? '' ) ),
			'max_layers'      => max( 1, absint( $raw['max_layers'] ?? 200 ) ),
		);
		foreach ( array( 'pricing_base', 'pricing_per_print_area', 'pricing_per_text', 'pricing_per_image', 'pricing_per_upload', 'pricing_per_cm2' ) as $key ) {
			$settings[ $key ] = isset( $raw[ $key ] ) && '' !== $raw[ $key ] ? (string) max( 0, (float) $raw[ $key ] ) : '';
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
