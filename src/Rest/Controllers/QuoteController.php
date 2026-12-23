<?php
/**
 * Pricing, preflight and analytics endpoints.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest\Controllers;

use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\PreflightService;
use Visuaro\ProductDesigner\Application\Service\PricingService;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Rest\AbstractController;
use Visuaro\ProductDesigner\Security\Validator\DesignDocumentValidator;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class QuoteController extends AbstractController {

	public function registerRoutes(): void {
		$args   = array(
			'product_id'   => $this->intArg( true, 1 ),
			'variation_id' => $this->intArg( false ),
			'quantity'     => $this->intArg( false, 1 ),
			'document'     => array( 'required' => true ),
		);
		$this->route( '/pricing/quote', 'POST', array( $this, 'quote' ), array( $this, 'editorPermission' ), $args );
		$this->route( '/preflight', 'POST', array( $this, 'preflight' ), array( $this, 'editorPermission' ), $args );
		$this->route(
			'/events',
			'POST',
			array( $this, 'event' ),
			array( $this, 'editorPermission' ),
			array(
				'event'      => array(
					'required' => true,
					'type'     => 'string',
					'enum'     => AnalyticsService::EVENTS,
				),
				'product_id' => $this->intArg( false ),
			)
		);
	}

	public function quote( WP_REST_Request $request ): WP_REST_Response {
		$limited = $this->rateLimit( 'quote', 240, 300 );
		if ( null !== $limited ) {
			return $limited;
		}
		$document = $this->validated( $request );
		if ( $document instanceof WP_REST_Response ) {
			return $document;
		}
		/** @var PricingService $pricing */
		$pricing           = $this->container->get( PricingService::class );
		$breakdown         = $pricing->quote( $document, (int) $request['product_id'], (int) ( $request['variation_id'] ?? 0 ), (int) ( $request['quantity'] ?? 1 ) );
		$data              = $breakdown->toArray();
		$product_id        = (int) $request['product_id'];
		$variation_id      = (int) ( $request['variation_id'] ?? 0 );
		// Shown the way the shop shows prices (including or excluding tax).
		$shown             = static fn( float $amount ): string => $pricing->format( $pricing->display( $amount, $product_id, $variation_id ) );
		$data['formatted'] = array(
			'unit_price' => $shown( $breakdown->unitPrice() ),
			'total'      => $shown( $breakdown->total() ),
			'lines'      => array_map(
				static fn( array $l ): array => array(
					'label'    => $l['label'],
					'amount'   => $shown( (float) $l['amount'] ),
					'per_unit' => $l['per_unit'],
				),
				$breakdown->lines()
			),
		);
		return new WP_REST_Response( $data );
	}

	public function preflight( WP_REST_Request $request ): WP_REST_Response {
		$limited = $this->rateLimit( 'preflight', 240, 300 );
		if ( null !== $limited ) {
			return $limited;
		}
		$document = $this->validated( $request );
		if ( $document instanceof WP_REST_Response ) {
			return $document;
		}
		/** @var PreflightService $preflight */
		$preflight = $this->container->get( PreflightService::class );
		$report    = $preflight->run( $document, (int) $request['product_id'], (int) ( $request['variation_id'] ?? 0 ) );
		if ( $report->hasBlockers() ) {
			/** @var AnalyticsService $analytics */
			$analytics = $this->container->get( AnalyticsService::class );
			$analytics->record( 'preflight_blocked', (int) $request['product_id'] );
		}
		return new WP_REST_Response( $report->toArray() );
	}

	public function event( WP_REST_Request $request ): WP_REST_Response {
		$limited = $this->rateLimit( 'events', 120, 300 );
		if ( null !== $limited ) {
			return $limited;
		}
		/** @var AnalyticsService $analytics */
		$analytics = $this->container->get( AnalyticsService::class );
		$analytics->record( (string) $request['event'], (int) ( $request['product_id'] ?? 0 ) );
		return new WP_REST_Response( array( 'ok' => true ), 202 );
	}

	/**
	 * @return \Visuaro\ProductDesigner\Domain\Design\DesignDocument|\WP_REST_Response
	 */
	private function validated( WP_REST_Request $request ) {
		$raw = $this->documentParam( $request );
		if ( null === $raw ) {
			return $this->error( 'invalid_document', __( 'The design document is missing.', 'visuaro-product-designer-for-woocommerce' ), 422 );
		}
		/** @var ProductConfigService $configs */
		$configs = $this->container->get( ProductConfigService::class );
		$product_id   = (int) $request['product_id'];
		$variation_id = (int) ( $request['variation_id'] ?? 0 );
		if ( ! ProductConfigService::viewable( $product_id, $variation_id ) || ! $configs->isEnabled( $product_id, $variation_id ) ) {
			return $this->error( 'not_customizable', __( 'This product cannot be customized.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		/** @var DesignDocumentValidator $validator */
		$validator = $this->container->get( DesignDocumentValidator::class );
		$result    = $validator->validate( $raw );
		if ( $result->isFail() ) {
			return $this->fromResult( $result );
		}
		return $this->container->get( \Visuaro\ProductDesigner\Application\Service\ImageSources::class )->trusted( new DesignDocument( (array) $result->value() ) );
	}
}
