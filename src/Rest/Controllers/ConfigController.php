<?php
/**
 * Editor configuration endpoint.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest\Controllers;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Application\Service\ClipartLibrary;
use Visuaro\ProductDesigner\Infrastructure\Font\FontManager;
use Visuaro\ProductDesigner\Rest\AbstractController;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class ConfigController extends AbstractController {

	public function registerRoutes(): void {
		$this->route(
			'/config/(?P<product_id>\d+)',
			'GET',
			array( $this, 'get' ),
			array( $this, 'publicPermission' ),
			array(
				'product_id'   => $this->intArg( true, 1 ),
				'variation_id' => $this->intArg( false ),
			)
		);
	}

	public function get( WP_REST_Request $request ): WP_REST_Response {
		$product_id   = (int) $request['product_id'];
		$variation_id = (int) ( $request['variation_id'] ?? 0 );
		$product      = wc_get_product( $product_id );
		if ( ! $product || ! self::viewable( $product ) ) {
			return $this->error( 'not_found', __( 'Product not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		/** @var ProductConfigService $configs */
		$configs = $this->container->get( ProductConfigService::class );
		$config  = $configs->resolve( $product_id, $variation_id );
		if ( null === $config ) {
			return $this->error( 'not_customizable', __( 'This product cannot be customized.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		/** @var Settings $settings */
		$settings = $this->container->get( Settings::class );
		/** @var FontManager $fonts */
		$fonts = $this->container->get( FontManager::class );
		/** @var ClipartLibrary $clipart_library */
		$clipart_library = $this->container->get( ClipartLibrary::class );
		$clipart         = $clipart_library->editorItems( $product_id );
		$response      = new WP_REST_Response(
			array(
				'config'   => $config,
				'fonts'    => $fonts->editorFonts(),
				'clipart'  => $clipart,
				'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
				'user'     => array(
					'logged_in' => is_user_logged_in(),
					'can_save'  => is_user_logged_in() || $settings->bool( 'allow_guest_designs' ),
				),
				'product'  => array(
					'id'       => $product_id,
					'name'     => $product->get_name(),
					'type'     => $product->get_type(),
					'price'    => (float) wc_get_price_to_display( $product ),
					'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				),
				'settings' => array(
					'autosave_seconds'       => $settings->int( 'autosave_seconds' ),
					'require_preflight_pass' => $settings->bool( 'require_preflight_pass' ),
					'max_upload_mb'          => $settings->int( 'max_upload_mb' ),
					'theme'                  => $settings->string( 'theme' ),
					'primary_color'          => $settings->string( 'primary_color' ),
					'show_branding'          => $settings->bool( 'show_branding' ),
					'editor_start'           => 'templates' === $settings->string( 'editor_start' ) ? 'templates' : 'start',
					'starter_layouts'        => $settings->bool( 'starter_layouts' ),
					'editor_layout'          => 'simple' === $settings->string( 'editor_layout' ) ? 'simple' : 'studio',
					'realistic_print'        => $settings->bool( 'realistic_print' ),
					'image_formats'          => ( new \Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor() )->decodableMimes(),
				),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Published products (including ones hidden from the shop listing and only
	 * reached by a direct link), or unpublished ones the visitor may read.
	 */
	private static function viewable( \WC_Product $product ): bool {
		$post_id = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		if ( 'publish' === get_post_status( $post_id ) && '' === (string) get_post_field( 'post_password', $post_id ) ) {
			return true;
		}
		return current_user_can( 'read_post', $post_id );
	}
}
