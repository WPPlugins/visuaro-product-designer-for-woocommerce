<?php
/**
 * Merchant facing endpoints (templates, production, analytics).
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest\Controllers;

use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Infrastructure\Queue\Jobs\GeneratePrintFilesJob;
use Visuaro\ProductDesigner\Infrastructure\Queue\JobRunner;
use Visuaro\ProductDesigner\Database\Repositories\JobRepository;
use Visuaro\ProductDesigner\Infrastructure\Queue\Queue;
use Visuaro\ProductDesigner\Rest\AbstractController;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class AdminController extends AbstractController {

	public function registerRoutes(): void {
		$production = $this->capability( CapabilityMap::MANAGE_PRODUCTION );
		$this->route( '/production/(?P<id>\d+)/regenerate', 'POST', array( $this, 'regenerate' ), $production, array( 'id' => $this->intArg( true, 1 ) ) );
		$this->route(
			'/production/(?P<id>\d+)/status',
			'POST',
			array( $this, 'status' ),
			$production,
			array(
				'id'     => $this->intArg( true, 1 ),
				'status' => array(
					'required' => true,
					'type'     => 'string',
					'enum'     => array( 'pending', 'ready', 'in_production', 'completed', 'on_hold', 'cancelled' ),
				),
			)
		);
		$this->route(
			'/production/(?P<id>\d+)',
			'GET',
			array( $this, 'show' ),
			$production,
			array(
				'id'  => $this->intArg( true, 1 ),
				'job' => $this->intArg( false, 1 ),
			)
		);
		$this->route( '/production/jobs/(?P<job>\d+)/run', 'POST', array( $this, 'runJob' ), $production, array( 'job' => $this->intArg( true, 1 ) ) );
		$this->route( '/analytics', 'GET', array( $this, 'analytics' ), $this->capability( CapabilityMap::VIEW_ANALYTICS ), array( 'days' => $this->intArg( false, 1 ) ) );
	}

	public function regenerate( WP_REST_Request $request ): WP_REST_Response {
		/** @var Queue $queue */
		$queue = $this->container->get( Queue::class );
		$job   = $queue->push( GeneratePrintFilesJob::TYPE, array( 'order_design_id' => (int) $request['id'] ) );
		return new WP_REST_Response(
			array(
				'queued' => $job > 0,
				'job_id' => $job,
			),
			202
		);
	}

	/** Production row state for polling: status, notes, download links and the tracked job. */
	public function show( WP_REST_Request $request ): WP_REST_Response {
		/** @var OrderDesignRepository $repo */
		$repo = $this->container->get( OrderDesignRepository::class );
		$row  = $repo->find( (int) $request['id'] );
		if ( null === $row ) {
			return $this->error( 'not_found', __( 'Order design not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		$job = null;
		if ( ! empty( $request['job'] ) ) {
			$found = $this->container->get( JobRepository::class )->find( (int) $request['job'] );
			$job   = null === $found ? null : array(
				'status' => (string) $found['status'],
				'error'  => $found['last_error'],
			);
		}
		/** @var PrintFileService $service */
		$service = $this->container->get( PrintFileService::class );
		$files   = array_map(
			static fn( array $f ): array => array(
				'format' => (string) $f['format'],
				'role'   => (string) ( $f['role'] ?? 'artwork' ),
				'area'   => (string) $f['area'],
				'url'    => $service->downloadUrl( $f ),
			),
			$service->files( $row )
		);
		return new WP_REST_Response(
			array(
				'status' => (string) $row['production_status'],
				'notes'  => (string) ( $row['notes'] ?? '' ),
				'files'  => $files,
				'job'    => $job,
			)
		);
	}

	/** Runs a queued print job now, so operators get files without waiting for the background runner. */
	public function runJob( WP_REST_Request $request ): WP_REST_Response {
		$jobs = $this->container->get( JobRepository::class );
		$job  = $jobs->find( (int) $request['job'] );
		if ( null === $job || GeneratePrintFilesJob::TYPE !== $job['type'] ) {
			return $this->error( 'not_found', __( 'Job not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		$this->container->get( JobRunner::class )->run( (int) $job['id'] );
		$job = $jobs->find( (int) $job['id'] ) ?? $job;
		return new WP_REST_Response(
			array(
				'status' => (string) $job['status'],
				'error'  => $job['last_error'],
			)
		);
	}

	public function status( WP_REST_Request $request ): WP_REST_Response {
		/** @var OrderDesignRepository $repo */
		$repo = $this->container->get( OrderDesignRepository::class );
		$row  = $repo->find( (int) $request['id'] );
		if ( null === $row ) {
			return $this->error( 'not_found', __( 'Order design not found.', 'visuaro-product-designer-for-woocommerce' ), 404 );
		}
		$repo->update(
			(int) $row['id'],
			array(
				'production_status' => (string) $request['status'],
				'updated_at'        => $repo->now(),
			)
		);
		/** @var AuditLogger $audit */
		$audit = $this->container->get( AuditLogger::class );
		$audit->record( 'production.status', 'order_design', (int) $row['id'], array( 'status' => $row['production_status'] ), array( 'status' => (string) $request['status'] ) );
		/**
		 * Fires when a production status changes.
		 *
		 * @since 1.0.0
		 * @param int    $order_design_id Row id.
		 * @param string $status          New status.
		 * @param string $previous        Previous status.
		 */
		do_action( 'visuaro/production/status_changed', (int) $row['id'], (string) $request['status'], (string) $row['production_status'] );
		return new WP_REST_Response( array( 'status' => (string) $request['status'] ) );
	}




	public function analytics( WP_REST_Request $request ): WP_REST_Response {
		/** @var AnalyticsService $analytics */
		$analytics = $this->container->get( AnalyticsService::class );
		return new WP_REST_Response( $analytics->dashboard( (int) ( $request['days'] ?? 30 ) ) );
	}
}
