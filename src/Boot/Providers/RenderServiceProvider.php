<?php
/**
 * Rendering and queue bindings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Database\Repositories\AuditLogRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\EventRepository;
use Visuaro\ProductDesigner\Database\Repositories\JobRepository;
use Visuaro\ProductDesigner\Infrastructure\Font\FontManager;
use Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor;
use Visuaro\ProductDesigner\Infrastructure\Logger\Logger;
use Visuaro\ProductDesigner\Infrastructure\Queue\AbstractQueue;
use Visuaro\ProductDesigner\Infrastructure\Queue\ActionSchedulerQueue;
use Visuaro\ProductDesigner\Infrastructure\Queue\JobRunner;
use Visuaro\ProductDesigner\Infrastructure\Queue\Jobs\GeneratePrintFilesJob;
use Visuaro\ProductDesigner\Infrastructure\Queue\Jobs\PurgeAbandonedDesignsJob;
use Visuaro\ProductDesigner\Infrastructure\Queue\Queue;
use Visuaro\ProductDesigner\Infrastructure\Queue\SyncQueue;
use Visuaro\ProductDesigner\Infrastructure\Render\RenderManager;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;

defined( 'ABSPATH' ) || exit;

final class RenderServiceProvider extends ServiceProvider {

	public function register(): void {
		$c = $this->container;
		$c->singleton( RenderManager::class, static fn( Container $c ): RenderManager => new RenderManager( $c->get( StorageManager::class ), $c->get( FontManager::class ), $c->get( ImageProcessor::class ) ) );
		$c->singleton(
			Queue::class,
			static function ( Container $c ): Queue {
				$jobs = $c->get( JobRepository::class );
				/**
				 * Filter the queue implementation (for example a Redis backed queue from an add-on).
				 *
				 * @since 1.0.0
				 * @param Queue|null $queue Queue or null for the default.
				 */
				$custom = apply_filters( 'visuaro/queue/driver', null );
				if ( $custom instanceof Queue ) {
					return $custom;
				}
				return function_exists( 'as_enqueue_async_action' ) ? new ActionSchedulerQueue( $jobs ) : new SyncQueue( $jobs );
			}
		);
		$c->singleton( GeneratePrintFilesJob::class, static fn( Container $c ): GeneratePrintFilesJob => new GeneratePrintFilesJob( $c->get( PrintFileService::class ) ) );
		$c->singleton( PurgeAbandonedDesignsJob::class, static fn( Container $c ): PurgeAbandonedDesignsJob => new PurgeAbandonedDesignsJob( $c->get( DesignRepository::class ), $c->get( AuditLogRepository::class ), $c->get( EventRepository::class ), $c->get( Settings::class ) ) );
		$c->singleton(
			JobRunner::class,
			static function ( Container $c ): JobRunner {
				$runner = new JobRunner( $c->get( JobRepository::class ), $c->get( Queue::class ), $c->get( Logger::class ) );
				$runner->register( $c->get( GeneratePrintFilesJob::class ) );
				$runner->register( $c->get( PurgeAbandonedDesignsJob::class ) );
				/**
				 * Fires so add-ons can register job handlers.
				 *
				 * @since 1.0.0
				 * @param JobRunner $runner Runner.
				 */
				do_action( 'visuaro/queue/register_handlers', $runner );
				return $runner;
			}
		);
	}

	public function boot(): void {
		$c = $this->container;
		add_action( AbstractQueue::HOOK, static fn( $job_id ) => $c->get( JobRunner::class )->run( (int) $job_id ) );
		add_action(
			'visuaro/queue/job_failed',
			static function ( $job_id, $type, $error ) use ( $c ): void {
				if ( GeneratePrintFilesJob::TYPE !== $type ) {
					return;
				}
				$job     = $c->get( JobRepository::class )->find( (int) $job_id );
				$payload = \Visuaro\ProductDesigner\Support\Json::decode( (string) ( $job['payload'] ?? '' ) ) ?? array();
				$id      = (int) ( $payload['order_design_id'] ?? 0 );
				if ( $id <= 0 ) {
					return;
				}
				$repo    = $c->get( \Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository::class );
				$message = strpos( (string) $error, 'memory' ) !== false
					? __( 'Print file generation ran out of server memory. Raise WP_MAX_MEMORY_LIMIT or lower the print area DPI, then click Generate again.', 'visuaro-product-designer-for-woocommerce' )
					/* translators: %s: error message */
					: sprintf( __( 'Print file generation failed: %s', 'visuaro-product-designer-for-woocommerce' ), (string) $error );
				$repo->update(
					$id,
					array(
						'production_status' => 'failed',
						'notes'             => $message,
						'updated_at'        => $repo->now(),
					)
				);
			},
			10,
			3
		);
	}
}
