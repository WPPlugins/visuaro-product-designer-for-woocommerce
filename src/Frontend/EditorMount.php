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
		$label         = (string) ( $config['settings']['button_text'] ?? '' ) ?: $this->settings->string( 'button_text' );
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
				'page_url'    => 'fullpage' === $mode ? add_query_arg( array_filter( array( 'visuaro_editor' => $product->get_id(), 'visuaro_design' => $design, 'visuaro_cart' => $cart ) ), home_url( '/' ) ) : '',
			)
		);
	}

	/**
	 * Shortcode and block mount for an arbitrary product.
	 */
	public function renderInline( int $product_id, string $label = '' ): string {
		$product = wc_get_product( $product_id );
		if ( ! $product || null === $this->configs->resolve( $product_id ) ) {
			return '';
		}
		$handle = $this->assets->enqueue( 'editor' );
		$this->printBootstrap( $handle, $product_id, 'inline', '', '' );
		ob_start();
		$this->view(
			'editor/mount.php',
			array(
				'product'     => $product,
				'label'       => '' !== $label ? $label : $this->settings->string( 'button_text' ),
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
		if ( ! $product || null === $this->configs->resolve( $product_id ) ) {
			return;
		}
		$nonce = wp_create_nonce( 'visuaro_csp' );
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
		$this->view(
			'editor/standalone.php',
			array(
				'product'     => $product,
				'built'       => null !== $handle,
				'csp_nonce'   => $nonce,
				'design_uuid' => $design,
				'cart_key'    => $cart,
			)
		);
		exit;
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
			'primary'     => $this->settings->string( 'primary_color' ),
			'branding'    => $this->settings->bool( 'show_branding' ),
			'renderer'    => $this->settings->string( 'renderer_backend' ) ?: 'auto',
			'cartUrl'     => wc_get_cart_url(),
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
