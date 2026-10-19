<?php
/**
 * My Account "Saved designs" endpoint.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce\MyAccount;

use Visuaro\ProductDesigner\Application\Service\DesignService;

defined( 'ABSPATH' ) || exit;

final class SavedDesignsEndpoint {

	private DesignService $designs;
	public const ENDPOINT = 'saved-designs';

	public function __construct( DesignService $designs ) {
		$this->designs = $designs;
	}

	public function register(): void {
		add_action( 'init', array( $this, 'addEndpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'menu' ) );
		add_filter( 'woocommerce_get_query_vars', array( $this, 'queryVars' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', static fn(): string => __( 'Saved designs', 'visuaro-product-designer-for-woocommerce' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueueStyles' ) );
		add_action( 'template_redirect', array( $this, 'handleAction' ) );
	}

	public const NONCE = 'visuaro_saved_design';

	/**
	 * Duplicate or delete a saved design from the list (nonce checked; the
	 * design service checks that the design belongs to the customer).
	 */
	public function handleAction(): void {
		if ( ! isset( $_POST['visuaro_saved_action'], $_POST['visuaro_saved_uuid'] ) || ! is_user_logged_in() ) {
			return;
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return;
		}
		$action = sanitize_key( wp_unslash( (string) $_POST['visuaro_saved_action'] ) );
		$uuid   = sanitize_text_field( wp_unslash( (string) $_POST['visuaro_saved_uuid'] ) );
		if ( 'delete' === $action ) {
			$result = $this->designs->delete( $uuid );
			$done   = __( 'The design was deleted.', 'visuaro-product-designer-for-woocommerce' );
		} elseif ( 'duplicate' === $action ) {
			$result = $this->designs->duplicate( $uuid );
			$done   = __( 'A copy of the design was saved.', 'visuaro-product-designer-for-woocommerce' );
		} else {
			return;
		}
		wc_add_notice( $result->isOk() ? $done : (string) $result->message(), $result->isOk() ? 'success' : 'error' );
		wp_safe_redirect( wc_get_account_endpoint_url( self::ENDPOINT ) );
		exit;
	}

	/**
	 * Registers the endpoint with WooCommerce, so is_wc_endpoint_url() and the account page know it.
	 *
	 * @param array<string, string> $vars Query vars.
	 * @return array<string, string>
	 */
	public function queryVars( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/** Styles for the Saved designs grid, only on that account page. */
	public function enqueueStyles(): void {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( self::ENDPOINT ) ) {
			wp_enqueue_style( 'visuaro-saved-designs', VISUARO_ASSETS_URL . 'frontend/saved-designs.css', array(), VISUARO_VERSION );
		}
	}

	public function addEndpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/**
	 * @param array<string, string> $items Items.
	 * @return array<string, string>
	 */
	public function menu( array $items ): array {
		$out = array();
		foreach ( $items as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'orders' === $key ) {
				$out[ self::ENDPOINT ] = __( 'Saved designs', 'visuaro-product-designer-for-woocommerce' );
			}
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out[ self::ENDPOINT ] = __( 'Saved designs', 'visuaro-product-designer-for-woocommerce' );
		}
		return $out;
	}

	public function render(): void {
		$designs = $this->designs->listMine( 100 );
		$view    = VISUARO_PATH . 'templates/myaccount/saved-designs.php';
		if ( is_file( $view ) ) {
			include $view;
		}
	}
}
