<?php
/**
 * Editor mount on the storefront.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Frontend;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Rest\AbstractController;
use Visuaro\ProductDesigner\Security\Headers\ContentSecurityPolicy;
use Visuaro\ProductDesigner\Security\Headers\SecurityHeaders;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Customize button and the editor root on customizable product
 * pages, and serves the standalone full page editor route. Assets are only
 * enqueued when a mount point is actually printed, so every other page stays
 * untouched.
 */
final class EditorMount {

	private ProductConfigService $configs;
	private AssetLoader $assets;
	private Settings $settings;
	private bool $mounted = false;

	public function __construct( ProductConfigService $configs, AssetLoader $assets, Settings $settings ) {
		$this->configs  = $configs;
		$this->assets   = $assets;
		$this->settings = $settings;
	}

	public function register(): void {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'productButton' ), 5 );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'productButtonAfter' ), 5 );
		add_action( 'template_redirect', array( $this, 'standalone' ) );
		add_filter( 'query_vars', array( $this, 'queryVars' ) );
		add_action( 'wp_footer', array( $this, 'footer' ), 5 );
	}

	/**
	 * @param list<string> $vars Vars.
	 * @return list<string>
	 */
	public function queryVars( array $vars ): array {
		$vars[] = 'visuaro_editor';
		return $vars;
	}

	public function productButton(): void {
		if ( 'before_add_to_cart' === $this->settings->string( 'button_position' ) ) {
			$this->renderProductMount();
		}
	}

	public function productButtonAfter(): void {
		if ( 'after_add_to_cart' === $this->settings->string( 'button_position' ) ) {
			$this->renderProductMount();
		}
	}

	private function renderProductMount(): void {
		global $product;
		if ( ! $product instanceof \WC_Product || $this->mounted ) {
			return;
		}
		$config = $this->configs->resolve( $product->get_id() );
		if ( null === $config ) {
			return;
		}
		$this->mounted = true;
		$handle        = $this->assets->enqueue( 'editor' );
		$label         = $this->buttonLabel( (string) ( $config['settings']['button_text'] ?? '' ) ?: $this->settings->string( 'button_text' ), $product->get_id() );
		$design        = isset( $_GET['visuaro_design'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['visuaro_design'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cart          = isset( $_GET['visuaro_cart'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['visuaro_cart'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$mode          = $this->settings->string( 'editor_mode' );
		$this->printBootstrap( $handle, $product->get_id(), 'product', $design, $cart );
		$this->view(
			'editor/mount.php',
			array(
				'product'     => $product,
				'label'       => $label,
				'built'       => null !== $handle,
				'design_uuid' => $design,
				'cart_key'    => $cart,
				'mode'        => $mode,
				// Full page mode: the button opens the dedicated designer page.
				'page_url'    => 'fullpage' === $mode ? $this->pageUrl( $product->get_id(), $design, $cart ) : '',
			)
		);
	}

	/**
	 * Address of the full page designer. It keeps the link parameters of the
	 * product page, so the designer opens what the visitor came for.
	 */
	private function pageUrl( int $product_id, string $design, string $cart ): string {
		$args = array_filter(
			array(
				'visuaro_design' => $design,
				'visuaro_cart'   => $cart,
			)
		);
		/**
		 * Filter the link parameters carried to the full page designer.
		 *
		 * @since 1.7.0
		 * @param array<string, string> $args       Parameter names and values.
		 * @param int                   $product_id Product.
		 */
		$args = array_filter( (array) apply_filters( 'visuaro/editor/page_args', $args, $product_id ), 'is_scalar' );

		$args['visuaro_editor'] = $product_id;
		return add_query_arg( array_map( static fn( $value ): string => rawurlencode( (string) $value ), $args ), home_url( '/' ) );
	}

	/** Label of the button that opens the designer, in the store's language. */
	public function buttonLabel( string $label, int $product_id ): string {
		// The stored default is English; a store that never changed it gets the label in its own language.
		if ( 'Customize' === $label ) {
			$label = __( 'Customize', 'visuaro-product-designer-for-woocommerce' );
		}
		/**
		 * Filter the customize button label (multilingual plugins translate it here).
		 *
		 * @since 1.2.0
		 * @param string $label      Label from the product or the store settings.
		 * @param int    $product_id Product.
		 */
		return (string) apply_filters( 'visuaro/editor/button_label', $label, $product_id );
	}

	/**
	 * Shortcode and block mount for an arbitrary product.
	 */
	public function renderInline( int $product_id, string $label = '' ): string {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! ProductConfigService::viewable( $product_id ) || null === $this->configs->resolve( $product_id ) ) {
			return '';
		}
		$handle = $this->assets->enqueue( 'editor' );
		$this->printBootstrap( $handle, $product_id, 'inline', '', '' );
		ob_start();
		$this->view(
			'editor/mount.php',
			array(
				'product'     => $product,
				'label'       => $this->buttonLabel( '' !== $label ? $label : $this->settings->string( 'button_text' ), $product_id ),
				'built'       => null !== $handle,
				'design_uuid' => '',
				'cart_key'    => '',
				'mode'        => 'inline',
			)
		);
		return (string) ob_get_clean();
	}

	public function standalone(): void {
		$product_id = absint( get_query_var( 'visuaro_editor', 0 ) );
		if ( $product_id <= 0 ) {
			return;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || ! ProductConfigService::viewable( $product_id ) || null === $this->configs->resolve( $product_id ) ) {
			return;
		}
		$nonce = ContentSecurityPolicy::newNonce();
		( new SecurityHeaders() )->sendForEditorPage( $nonce );
		// The page's Content Security Policy only runs scripts that carry its nonce.
		$with_nonce = static fn( array $attributes ): array => $attributes + array( 'nonce' => $nonce );
		add_filter( 'wp_inline_script_attributes', $with_nonce );
		add_filter( 'wp_script_attributes', $with_nonce );
		nocache_headers();
		$handle = $this->assets->enqueue( 'editor' );
		$design = isset( $_GET['visuaro_design'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['visuaro_design'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cart   = isset( $_GET['visuaro_cart'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['visuaro_cart'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->printBootstrap( $handle, $product_id, 'fullpage', $design, $cart );
		$variation = $this->requestedVariation( $product );
		$this->view(
			'editor/standalone.php',
			array(
				'product'     => $product,
				'built'       => null !== $handle,
				'csp_nonce'   => $nonce,
				'design_uuid' => $design,
				'cart_key'    => $cart,
				'variation'   => $variation,
			)
		);
		exit;
	}

	/**
	 * The variation chosen on the product page, carried to the full page
	 * designer in the link, so a variable product can be added to the cart.
	 *
	 * @return array{id: int, attributes: array<string, string>}
	 */
	private function requestedVariation( \WC_Product $product ): array {
		$out = array(
			'id'         => 0,
			'attributes' => array(),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only link parameters, checked against the product's variations.
		$id = isset( $_GET['variation_id'] ) ? absint( $_GET['variation_id'] ) : 0;
		if ( ! $product->is_type( 'variable' ) || $id <= 0 ) {
			return $out;
		}
		$variation = wc_get_product( $id );
		if ( ! $variation instanceof \WC_Product_Variation || $variation->get_parent_id() !== $product->get_id() ) {
			return $out;
		}
		$out['id'] = $id;
		foreach ( array_keys( $product->get_variation_attributes() ) as $name ) {
			$key = 'attribute_' . sanitize_title( (string) $name );
			if ( isset( $_GET[ $key ] ) ) {
				$out['attributes'][ $key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) );
			}
		}
		// phpcs:enable
		return $out;
	}

	public function footer(): void {
		if ( ! $this->mounted ) {
			return;
		}
		echo '<div id="dsgn-modal-root" class="dsgn-modal-root" hidden></div>';
	}

	private function printBootstrap( ?string $handle, int $product_id, string $mode, string $design, string $cart ): void {
		if ( null === $handle ) {
			return;
		}
		$data = array(
			'restUrl'     => esc_url_raw( rest_url( AbstractController::NAMESPACE . '/' ) ),
			'restNonce'   => wp_create_nonce( 'wp_rest' ),
			'editorNonce' => wp_create_nonce( AbstractController::NONCE_ACTION ),
			'productId'   => $product_id,
			'designUuid'  => $design,
			'cartKey'     => $cart,
			'mode'        => $mode,
			'locale'      => get_locale(),
			'rtl'         => is_rtl(),
			'theme'       => $this->settings->string( 'theme' ),
			'unit'        => $this->settings->unit(),
			'primary'     => $this->settings->string( 'primary_color' ),
			'branding'    => $this->settings->bool( 'show_branding' ),
			'renderer'    => $this->settings->string( 'renderer_backend' ) ?: 'auto',
			'cartUrl'     => wc_get_cart_url(),
			// Close in the full page designer returns here.
			'productUrl'  => esc_url_raw( (string) get_permalink( $product_id ) ),
			// Block themes add to the cart through the Store API, which needs its own nonce.
			'storeApiUrl'   => esc_url_raw( rest_url( 'wc/store/v1/cart/add-item' ) ),
			'storeApiNonce' => wp_create_nonce( 'wc_store_api' ),
			'assetsUrl'   => VISUARO_URL . 'assets/',
			'i18n'        => I18n::strings(),
		);
		/**
		 * Filter the data handed to the editor at boot.
		 *
		 * @since 1.0.0
		 * @param array<string, mixed> $data       Bootstrap data.
		 * @param int                  $product_id Product id.
		 */
		$data = (array) apply_filters( 'visuaro/editor/bootstrap', $data, $product_id );
		wp_add_inline_script( $handle, 'window.VisuaroBootstrap = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * @param array<string, mixed> $vars Variables.
	 */
	private function view( string $file, array $vars ): void {
		TemplateLoader::render( $file, $vars );
	}
}
