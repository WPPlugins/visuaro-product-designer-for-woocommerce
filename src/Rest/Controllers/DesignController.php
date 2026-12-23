<?php
/**
 * Design endpoints.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest\Controllers;

use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\AssetService;
use Visuaro\ProductDesigner\Application\Service\DesignService;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Rest\AbstractController;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class DesignController extends AbstractController {

	public function registerRoutes(): void {
		$this->route( '/designs', 'GET', array( $this, 'index' ), array( $this, 'editorPermission' ) );
		$this->route( '/designs', 'POST', array( $this, 'save' ), array( $this, 'editorPermission' ), $this->saveArgs() );
		$this->route( '/designs/(?P<uuid>[0-9a-fA-F-]{36})', 'GET', array( $this, 'show' ), array( $this, 'editorPermission' ), array( 'uuid' => $this->uuidArg() ) );
		$this->route( '/designs/(?P<uuid>[0-9a-fA-F-]{36})', 'PUT', array( $this, 'save' ), array( $this, 'editorPermission' ), array_merge( $this->saveArgs(), array( 'uuid' => $this->uuidArg() ) ) );
		$this->route( '/designs/(?P<uuid>[0-9a-fA-F-]{36})', 'DELETE', array( $this, 'delete' ), array( $this, 'editorPermission' ), array( 'uuid' => $this->uuidArg() ) );
		$this->route( '/designs/(?P<uuid>[0-9a-fA-F-]{36})/duplicate', 'POST', array( $this, 'duplicate' ), array( $this, 'editorPermission' ), array( 'uuid' => $this->uuidArg() ) );
	}

	/** @return array<string, mixed> */
	private function saveArgs(): array {
		return array(
			'product_id'   => $this->intArg( true, 1 ),
			'variation_id' => $this->intArg( false ),
			'document'     => array( 'required' => true ),
			'thumbnail'    => array(
				'type'     => 'string',
				'required' => false,
			),
			'thumbnail_view' => array(
				'type'     => 'string',
				'required' => false,
			),
			'previews'     => array(
				'type'     => 'array',
				'required' => false,
				'items'    => array( 'type' => 'object' ),
			),
			'name'         => array(
				'type'              => 'string',
				'required'          => false,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'status'       => array(
				'type'     => 'string',
				'required' => false,
				'enum'     => array( 'draft', 'saved' ),
			),
		);
	}

	public function index(): WP_REST_Response {
		/** @var DesignService $service */
		$service = $this->container->get( DesignService::class );
		return new WP_REST_Response( array( 'designs' => $service->listMine() ) );
	}

	public function show( WP_REST_Request $request ): WP_REST_Response {
		/** @var DesignService $service */
		$service = $this->container->get( DesignService::class );
		$result  = $service->get( (string) $request['uuid'] );
		if ( $result->isFail() ) {
			/**
			 * Filter a design the caller may not open as its owner (for example
			 * through a share link). Return the presented design array to allow it.
			 *
			 * @since 1.0.0
			 * @since 1.2.0 May return a WP_REST_Response (for example "a password is needed"), which is sent as is.
			 * @param array<string, mixed>|WP_REST_Response|null $shared  Presented design or null.
			 * @param string                                     $uuid    Design uuid.
			 * @param WP_REST_Request                            $request Request.
			 */
			$shared = apply_filters( 'visuaro/design/shared_view', null, (string) $request['uuid'], $request );
			if ( is_array( $shared ) ) {
				return new WP_REST_Response( $this->withAssets( $shared ) );
			}
			if ( $shared instanceof WP_REST_Response ) {
				return $shared;
			}
		}
		return $result->isOk() ? new WP_REST_Response( $this->withAssets( (array) $result->value() ) ) : $this->fromResult( $result );
	}



	/**
	 * Adds the images a design references, so an editor reopening it (from the cart,
	 * My designs or a share link) can resolve and draw them. Only reached after the
	 * caller has been allowed to view the design itself.
	 *
	 * @param array<string, mixed> $payload Presented design.
	 * @return array<string, mixed>
	 */
	public function withAssets( array $payload ): array {
		$ids  = array();
		$walk = static function ( array $layers ) use ( &$walk, &$ids ): void {
			foreach ( $layers as $layer ) {
				if ( ! is_array( $layer ) ) {
					continue;
				}
				if ( ! empty( $layer['assetId'] ) && is_string( $layer['assetId'] ) ) {
					$ids[] = $layer['assetId'];
				}
				if ( ! empty( $layer['children'] ) && is_array( $layer['children'] ) ) {
					$walk( $layer['children'] );
				}
			}
		};
		foreach ( (array) ( $payload['document']['views'] ?? array() ) as $view ) {
			$walk( is_array( $view ) ? (array) ( $view['layers'] ?? array() ) : array() );
		}
		/** @var AssetRepository $assets */
		$assets = $this->container->get( AssetRepository::class );
		/** @var AssetService $service */
		$service = $this->container->get( AssetService::class );
		/** @var \Visuaro\ProductDesigner\Security\Policy\DesignPolicy $policy */
		$policy = $this->container->get( \Visuaro\ProductDesigner\Security\Policy\DesignPolicy::class );
		$design = isset( $payload['id'] ) && is_string( $payload['id'] ) ? $this->container->get( \Visuaro\ProductDesigner\Database\Repositories\DesignRepository::class )->findByUuid( $payload['id'] ) : null;
		// Sign only images the design may use: shared library files, images of the
		// design owner or of the caller, and images uploaded by store staff (templates).
		// A design that names someone else's image UUID gets no link for it.
		$allowed = static function ( array $row ) use ( $policy, $design ): bool {
			$owner = (int) ( $row['owner_id'] ?? 0 );
			$guest = (string) ( $row['guest_token'] ?? '' );
			if ( 'clipart' === ( $row['kind'] ?? '' ) || ( 0 === $owner && '' === $guest ) || $policy->owns( $row ) ) {
				$ok = true;
			} elseif ( null !== $design && $owner > 0 ) {
				$ok = (int) $design['user_id'] === $owner || user_can( $owner, \Visuaro\ProductDesigner\Security\Policy\CapabilityMap::MANAGE_TEMPLATES ) || user_can( $owner, \Visuaro\ProductDesigner\Security\Policy\CapabilityMap::MANAGE_ASSETS );
			} elseif ( null !== $design ) {
				$ok = '' !== (string) ( $design['guest_token'] ?? '' ) && hash_equals( (string) $design['guest_token'], $guest );
			} else {
				$ok = $owner > 0 && ( user_can( $owner, \Visuaro\ProductDesigner\Security\Policy\CapabilityMap::MANAGE_TEMPLATES ) || user_can( $owner, \Visuaro\ProductDesigner\Security\Policy\CapabilityMap::MANAGE_ASSETS ) );
			}
			/**
			 * Filter whether a design may show (and get a signed link for) an image.
			 *
			 * @since 1.2.0
			 * @param bool                      $ok     Allowed.
			 * @param array<string, mixed>      $row    Asset row.
			 * @param array<string, mixed>|null $design Design row, null when unknown.
			 */
			return (bool) apply_filters( 'visuaro/design/asset_allowed', $ok, $row, $design );
		};
		$rows              = array_filter( $assets->findManyByUuid( array_slice( array_values( array_unique( $ids ) ), 0, 200 ) ), $allowed );
		$payload['assets'] = array_values( array_map( array( $service, 'present' ), $rows ) );
		return $payload;
	}

	public function save( WP_REST_Request $request ): WP_REST_Response {
		$limited = $this->rateLimit( 'design_save', 120, 300 );
		if ( null !== $limited ) {
			return $limited;
		}
		$document = $this->documentParam( $request );
		if ( null === $document ) {
			return $this->error( 'invalid_document', __( 'The design document is missing.', 'visuaro-product-designer-for-woocommerce' ), 422 );
		}
		$product_id   = (int) $request['product_id'];
		$variation_id = (int) ( $request['variation_id'] ?? 0 );
		/** @var ProductConfigService $configs */
		$configs = $this->container->get( ProductConfigService::class );
		if ( ! ProductConfigService::viewable( $product_id, $variation_id ) || ! $configs->isEnabled( $product_id, $variation_id ) ) {
			return $this->error( 'not_customizable', __( 'This product cannot be customized.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		/** @var DesignService $service */
		$service = $this->container->get( DesignService::class );
		$result  = $service->save( $document, $product_id, $variation_id, isset( $request['uuid'] ) ? (string) $request['uuid'] : null, is_string( $request['thumbnail'] ) ? $request['thumbnail'] : null, (string) ( $request['name'] ?? '' ), (string) ( $request['status'] ?? 'draft' ), self::sidesParam( $request ) );
		if ( $result->isOk() ) {
			/** @var AnalyticsService $analytics */
			$analytics = $this->container->get( AnalyticsService::class );
			$analytics->record( 'design_saved', $product_id );
		}
		return $this->fromResult( $result, isset( $request['uuid'] ) ? 200 : 201 );
	}

	/**
	 * The pictures of the other sides, sent next to the thumbnail. The design
	 * service checks them.
	 *
	 * @return array<string, mixed>
	 */
	public static function sidesParam( WP_REST_Request $request ): array {
		return array(
			'thumbnail_view' => $request->get_param( 'thumbnail_view' ),
			'previews'       => $request->get_param( 'previews' ),
		);
	}

	public function delete( WP_REST_Request $request ): WP_REST_Response {
		/** @var DesignService $service */
		$service = $this->container->get( DesignService::class );
		return $this->fromResult( $service->delete( (string) $request['uuid'] ) );
	}

	public function duplicate( WP_REST_Request $request ): WP_REST_Response {
		$limited = $this->rateLimit( 'design_save', 120, 300 );
		if ( null !== $limited ) {
			return $limited;
		}
		/** @var DesignService $service */
		$service = $this->container->get( DesignService::class );
		return $this->fromResult( $service->duplicate( (string) $request['uuid'] ), 201 );
	}
}
