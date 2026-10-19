<?php
/**
 * Template management endpoints (merchant facing).
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest\Controllers;

use Visuaro\ProductDesigner\Application\Service\TemplateMediaService;
use Visuaro\ProductDesigner\Application\Service\TemplateService;
use Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\PrintArea\TemplatePresets;
use Visuaro\ProductDesigner\Rest\AbstractController;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Validator\UploadValidator;
use Visuaro\ProductDesigner\Support\Result;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class TemplateController extends AbstractController {

	public function registerRoutes(): void {
		$id   = array( 'id' => $this->intArg( true, 1 ) );
		$view = $id + array(
			'view' => array(
				'required' => true,
				'type'     => 'string',
				'pattern'  => '^[a-z0-9-]{1,40}$',
			),
			'role' => array(
				'type'    => 'string',
				'enum'    => array( 'base', 'colorable', 'shadow', 'highlight', 'texture', 'occlusion' ),
				'default' => 'base',
			),
		);
		$this->route(
			'/templates',
			'GET',
			array( $this, 'index' ),
			array( $this, 'canManageProducts' ),
			array(
				'type' => array(
					'type'    => 'string',
					'enum'    => array( 'mockup', 'design' ),
					'default' => 'mockup',
				),
			)
		);
		$this->route(
			'/templates',
			'POST',
			array( $this, 'create' ),
			array( $this, 'canManageTemplates' ),
			array(
				'name'      => array(
					'required' => true,
					'type'     => 'string',
				),
				'preset'    => array(
					'type'    => 'string',
					'default' => 'custom',
				),
				'category'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'views'     => array(
					'type'    => 'string',
					'default' => '',
				),
				'colorways' => array(
					'type'    => 'string',
					'default' => '',
				),
			)
		);
		$this->route( '/templates/presets', 'GET', array( $this, 'presets' ), array( $this, 'canManageTemplates' ) );
		$this->route( '/templates/(?P<id>\d+)', 'GET', array( $this, 'show' ), array( $this, 'canManageTemplates' ), $id );
		$this->route( '/templates/(?P<id>\d+)', 'PUT', array( $this, 'update' ), array( $this, 'canManageTemplates' ), $id );
		$this->route( '/templates/(?P<id>\d+)', 'DELETE', array( $this, 'delete' ), array( $this, 'canManageTemplates' ), $id );
		$this->route( '/templates/(?P<id>\d+)/duplicate', 'POST', array( $this, 'duplicate' ), array( $this, 'canManageTemplates' ), $id );
		$this->route( '/templates/(?P<id>\d+)/print-areas', 'POST', array( $this, 'savePrintAreas' ), array( $this, 'canManageTemplates' ), $id + array( 'areas' => array( 'required' => true ) ) );
		$this->route( '/templates/(?P<id>\d+)/views/(?P<view>[a-z0-9-]+)/image', 'POST', array( $this, 'setImage' ), array( $this, 'canManageTemplates' ), $view );
		$this->route( '/templates/(?P<id>\d+)/views/(?P<view>[a-z0-9-]+)/image', 'DELETE', array( $this, 'removeImage' ), array( $this, 'canManageTemplates' ), $view );
	}

	public function index( WP_REST_Request $request ): WP_REST_Response {
		/** @var TemplateRepository $repo */
		$repo = $this->container->get( TemplateRepository::class );
		$rows = array_map(
			static fn( array $r ): array => array(
				'id'       => (int) $r['id'],
				'name'     => $r['name'],
				'slug'     => $r['slug'],
				'category' => $r['category'],
				'source'   => $r['source'],
			),
			$repo->listByType( (string) $request['type'] )
		);
		return new WP_REST_Response( array( 'templates' => $rows ) );
	}

	public function presets(): WP_REST_Response {
		return new WP_REST_Response( array( 'presets' => TemplatePresets::all() ) );
	}

	public function show( WP_REST_Request $request ): WP_REST_Response {
		/** @var TemplateRepository $repo */
		$repo = $this->container->get( TemplateRepository::class );
		/** @var PrintAreaRepository $areas */
		$areas = $this->container->get( PrintAreaRepository::class );
		$row   = $repo->find( (int) $request['id'] );
		if ( null === $row ) {
			return $this->error( 'not_found', __( 'Template not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		return new WP_REST_Response(
			array(
				'id'          => (int) $row['id'],
				'name'        => $row['name'],
				'manifest'    => $repo->manifest( $row ),
				'print_areas' => array_map( static fn( array $a ): array => PrintArea::fromArray( $a )->toArray(), $areas->listForTemplate( (int) $row['id'] ) ),
			)
		);
	}

	public function create( WP_REST_Request $request ): WP_REST_Response {
		$files  = $request->get_file_params();
		$images = array();
		$masks  = array();
		foreach ( $files as $field => $file ) {
			if ( ! preg_match( '/^(image|mask)_([a-z0-9-]{1,40})$/', (string) $field, $m ) ) {
				continue;
			}
			// Browsers send every file box, including ones left empty (an optional mask, a view without a photo yet).
			if ( UPLOAD_ERR_NO_FILE === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
				continue;
			}
			$checked = $this->validated( (array) $file );
			if ( $checked instanceof WP_REST_Response ) {
				return $checked;
			}
			if ( 'image' === $m[1] ) {
				$images[ $m[2] ] = $checked;
			} else {
				$masks[ $m[2] ] = $checked;
			}
		}
		/** @var TemplateMediaService $service */
		$service = $this->container->get( TemplateMediaService::class );
		$result  = $service->create( (string) $request['name'], (string) $request['preset'], (string) $request['category'], $this->jsonList( (string) $request['views'] ), $images, $masks, $this->jsonList( (string) $request['colorways'] ) );
		if ( $result->isFail() ) {
			return $this->fromResult( $result );
		}
		return new WP_REST_Response(
			array(
				'id'  => $result->value(),
				'url' => admin_url( 'admin.php?page=visuaro-templates&template=' . (int) $result->value() ),
			),
			201
		);
	}

	public function update( WP_REST_Request $request ): WP_REST_Response {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return $this->error( 'invalid_body', __( 'Send a JSON body.', 'visuaro-product-designer-for-woocommerce' ), 422 );
		}
		/** @var TemplateMediaService $service */
		$service = $this->container->get( TemplateMediaService::class );
		return $this->fromResult( $service->updateMeta( (int) $request['id'], $body ) );
	}

	public function duplicate( WP_REST_Request $request ): WP_REST_Response {
		/** @var TemplateMediaService $service */
		$service = $this->container->get( TemplateMediaService::class );
		$result  = $service->duplicate( (int) $request['id'] );
		return $result->isOk() ? new WP_REST_Response( array( 'id' => $result->value() ), 201 ) : $this->fromResult( $result );
	}

	public function setImage( WP_REST_Request $request ): WP_REST_Response {
		$files = $request->get_file_params();
		$file  = $files['file'] ?? $files['image'] ?? null;
		if ( ! is_array( $file ) ) {
			return $this->error( 'missing_file', __( 'Attach an image file.', 'visuaro-product-designer-for-woocommerce' ), 422 );
		}
		$checked = $this->validated( $file );
		if ( $checked instanceof WP_REST_Response ) {
			return $checked;
		}
		/** @var TemplateMediaService $service */
		$service = $this->container->get( TemplateMediaService::class );
		return $this->fromResult( $service->setViewImage( (int) $request['id'], (string) $request['view'], (string) $request['role'], $checked['path'], $checked['mime'] ) );
	}

	public function removeImage( WP_REST_Request $request ): WP_REST_Response {
		/** @var TemplateMediaService $service */
		$service = $this->container->get( TemplateMediaService::class );
		return $this->fromResult( $service->removeViewImage( (int) $request['id'], (string) $request['view'], (string) $request['role'] ) );
	}

	public function savePrintAreas( WP_REST_Request $request ): WP_REST_Response {
		$areas = $request->get_param( 'areas' );
		if ( is_string( $areas ) ) {
			$areas = json_decode( $areas, true );
		}
		if ( ! is_array( $areas ) || count( $areas ) > 50 ) {
			return $this->error( 'invalid_areas', __( 'Invalid print area list.', 'visuaro-product-designer-for-woocommerce' ), 422 );
		}
		/** @var TemplateService $service */
		$service = $this->container->get( TemplateService::class );
		$service->savePrintAreas( (int) $request['id'], array_values( array_filter( $areas, 'is_array' ) ) );
		return new WP_REST_Response( array( 'saved' => true ) );
	}

	public function delete( WP_REST_Request $request ): WP_REST_Response {
		/** @var TemplateRepository $repo */
		$repo = $this->container->get( TemplateRepository::class );
		$row  = $repo->find( (int) $request['id'] );
		if ( null === $row ) {
			return $this->error( 'not_found', __( 'Template not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		$repo->softDelete( (int) $row['id'] );
		/** @var AuditLogger $audit */
		$audit = $this->container->get( AuditLogger::class );
		$audit->record( 'template.deleted', 'template', (int) $row['id'] );
		wp_cache_flush_group( 'visuaro' );
		TemplateService::saved( (int) $row['id'] );
		return new WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * @param array<string, mixed> $file $_FILES entry.
	 * @return array{path: string, mime: string}|WP_REST_Response
	 */
	private function validated( array $file ) {
		/** @var UploadValidator $validator */
		$validator = $this->container->get( UploadValidator::class );
		$checked   = $validator->validate( $file, 'mockup' );
		if ( $checked->isFail() ) {
			return $this->fromResult( $checked );
		}
		return array(
			'path' => (string) $checked->value()['path'],
			'mime' => (string) $checked->value()['mime'],
		);
	}

	/** @return list<mixed> */
	private function jsonList( string $raw ): array {
		$decoded = '' === $raw ? array() : json_decode( $raw, true );
		return is_array( $decoded ) ? array_values( $decoded ) : array();
	}
}
