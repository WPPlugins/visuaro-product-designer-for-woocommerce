<?php
/**
 * Upload and asset endpoints.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest\Controllers;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\AssetService;
use Visuaro\ProductDesigner\Application\Service\ClipartLibrary;
use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Rest\AbstractController;
use Visuaro\ProductDesigner\Security\Policy\DesignPolicy;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class AssetController extends AbstractController {

	public function registerRoutes(): void {
		$this->route( '/assets', 'GET', array( $this, 'index' ), array( $this, 'editorPermission' ) );
		$this->route( '/assets', 'POST', array( $this, 'upload' ), array( $this, 'editorPermission' ) );
		$this->route( '/assets/(?P<uuid>[0-9a-fA-F-]{36})', 'DELETE', array( $this, 'delete' ), array( $this, 'editorPermission' ), array( 'uuid' => $this->uuidArg() ) );
		$this->route(
			'/stickers/(?P<id>[a-z0-9-]{1,40})',
			'POST',
			array( $this, 'sticker' ),
			array( $this, 'editorPermission' ),
			array(
				'id' => array(
					'required' => true,
					'type'     => 'string',
					'pattern'  => '^[a-z0-9-]{1,40}$',
				),
			)
		);
		$this->route( '/clipart', 'POST', array( $this, 'uploadClipart' ), array( $this, 'canManageAssets' ) );
		$this->route( '/clipart/(?P<uuid>[0-9a-fA-F-]{36})', 'DELETE', array( $this, 'deleteClipart' ), array( $this, 'canManageAssets' ), array( 'uuid' => $this->uuidArg() ) );
	}

	public function index(): WP_REST_Response {
		/** @var DesignPolicy $policy */
		$policy = $this->container->get( DesignPolicy::class );
		/** @var AssetRepository $assets */
		$assets = $this->container->get( AssetRepository::class );
		/** @var AssetService $service */
		$service = $this->container->get( AssetService::class );
		$actor   = $policy->actor( false );
		return new WP_REST_Response( array( 'assets' => array_map( array( $service, 'present' ), $assets->listForOwner( $actor['user_id'], $actor['guest_token'] ) ) ) );
	}

	public function upload( WP_REST_Request $request ): WP_REST_Response {
		/** @var Settings $settings */
		$settings = $this->container->get( Settings::class );
		$limited  = $this->rateLimit( 'upload', max( 5, $settings->int( 'max_uploads_per_hour' ) ), HOUR_IN_SECONDS );
		if ( null !== $limited ) {
			return $limited;
		}
		return $this->handleUpload( $request, 'upload' );
	}

	/** Shared asset for a bundled vector sticker (created on first use). */
	public function sticker( WP_REST_Request $request ): WP_REST_Response {
		/** @var \Visuaro\ProductDesigner\Application\Service\StickerLibrary $stickers */
		$stickers = $this->container->get( \Visuaro\ProductDesigner\Application\Service\StickerLibrary::class );
		return $this->fromResult( $stickers->register( (string) $request['id'] ) );
	}

	/** One merchant clipart file; the optional "category" is a category slug or a new category name. */
	public function uploadClipart( WP_REST_Request $request ): WP_REST_Response {
		$files = $request->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! is_array( $file ) ) {
			return $this->error( 'no_file', __( 'No file was uploaded.', 'visuaro-product-designer-for-woocommerce' ), 400 );
		}
		/** @var ClipartLibrary $library */
		$library = $this->container->get( ClipartLibrary::class );
		return $this->fromResult( $library->upload( $file, sanitize_text_field( (string) ( $request['category'] ?? '' ) ) ), 201 );
	}

	private function handleUpload( WP_REST_Request $request, string $kind ): WP_REST_Response {
		$files = $request->get_file_params();
		$file  = $files['file'] ?? null;
		if ( ! is_array( $file ) ) {
			return $this->error( 'no_file', __( 'No file was uploaded.', 'visuaro-product-designer-for-woocommerce' ), 400 );
		}
		/** @var AssetService $service */
		$service = $this->container->get( AssetService::class );
		return $this->fromResult( $service->upload( $file, $kind ), 201 );
	}

	public function delete( WP_REST_Request $request ): WP_REST_Response {
		return $this->remove( (string) $request['uuid'], false );
	}

	/** Takes clipart out of the library; saved designs and orders that use it keep the file. */
	public function deleteClipart( WP_REST_Request $request ): WP_REST_Response {
		/** @var ClipartLibrary $library */
		$library = $this->container->get( ClipartLibrary::class );
		if ( ! $library->remove( (string) $request['uuid'] ) ) {
			return $this->error( 'not_found', __( 'Asset not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	private function remove( string $uuid, bool $admin ): WP_REST_Response {
		/** @var AssetRepository $assets */
		$assets = $this->container->get( AssetRepository::class );
		/** @var DesignPolicy $policy */
		$policy = $this->container->get( DesignPolicy::class );
		$row    = $assets->findByUuid( $uuid );
		if ( null === $row || ( ! $admin && ! $policy->owns( $row ) ) ) {
			return $this->error( 'not_found', __( 'Asset not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		$assets->softDelete( (int) $row['id'] );
		return new WP_REST_Response( array( 'deleted' => true ) );
	}
}
