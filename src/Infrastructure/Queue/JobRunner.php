<?php
/**
 * Job runner with retry and dead letter handling.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue;

use Visuaro\ProductDesigner\Database\Repositories\JobRepository;
use Visuaro\ProductDesigner\Infrastructure\Logger\Logger;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

final class JobRunner {

	private JobRepository $jobs;
	private Queue $queue;
	private Logger $logger;
	/** @var array<string, JobHandler> */
	private array $handlers = array();

	public function __construct( JobRepository $jobs, Queue $queue, Logger $logger ) {
		$this->jobs   = $jobs;
		$this->queue  = $queue;
		$this->logger = $logger;
	}

	public function register( JobHandler $handler ): void {
		$this->handlers[ $handler->type() ] = $handler;
	}

	public function run( int $job_id ): void {
		$job = $this->jobs->find( $job_id );
		if ( null === $job || in_array( $job['status'], array( 'completed', 'running' ), true ) ) {
			return;
		}
		$handler = $this->handlers[ (string) $job['type'] ] ?? null;
		if ( null === $handler ) {
			$this->jobs->update(
				$job_id,
				array(
					'status'     => 'failed',
					'last_error' => 'No handler registered for ' . $job['type'],
				)
			);
			return;
		}
		$attempt = (int) $job['attempts'] + 1;
		$this->jobs->update(
			$job_id,
			array(
				'status'   => 'running',
				'attempts' => $attempt,
			)
		);
		$this->raiseLimits();
		$finished = false;
		// A fatal error (memory or time limit) skips the catch below; record it so the job never stays running.
		register_shutdown_function(
			function () use ( $job_id, $job, &$finished ): void {
				if ( $finished ) {
						return;
				}
				$last  = error_get_last();
				$fatal = null !== $last && in_array( $last['type'], array( E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true );
				$error = $fatal ? (string) $last['message'] : 'The job stopped unexpectedly.';
				$this->jobs->update(
					$job_id,
					array(
						'status'     => 'failed',
						'last_error' => $error,
					)
				);
				$this->logger->error(
					'Job crashed',
					array(
						'job'   => $job_id,
						'type'  => $job['type'],
						'error' => $error,
					)
				);
				do_action( 'visuaro/queue/job_failed', $job_id, (string) $job['type'], $error );
			}
		);
		try {
			$result = $handler->handle( Json::decode( (string) $job['payload'] ) ?? array() );
			$error  = $result->isOk() ? null : $result->message();
		} catch ( \Throwable $e ) {
			$error = $e->getMessage();
			$this->logger->error(
				'Job crashed',
				array(
					'job'   => $job_id,
					'type'  => $job['type'],
					'error' => $error,
				)
			);
		}
		$finished = true;
		if ( null === $error ) {
			$this->jobs->update(
				$job_id,
				array(
					'status'       => 'completed',
					'completed_at' => $this->jobs->now(),
					'last_error'   => null,
				)
			);
			return;
		}
		if ( $attempt < $handler->maxAttempts() ) {
			$delay = min( 3600, 30 * ( 2 ** $attempt ) );
			$this->jobs->update(
				$job_id,
				array(
					'status'       => 'queued',
					'last_error'   => $error,
					'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + $delay ),
				)
			);
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + $delay, AbstractQueue::HOOK, array( $job_id ), 'visuaro' );
			}
			return;
		}
		$this->jobs->update(
			$job_id,
			array(
				'status'     => 'failed',
				'last_error' => $error,
			)
		);
		$this->logger->error(
			'Job moved to dead letter',
			array(
				'job'   => $job_id,
				'type'  => $job['type'],
				'error' => $error,
			)
		);

		/**
		 * Fires when a job has exhausted its retries.
		 *
		 * @since 1.0.0
		 * @param int    $job_id Job id.
		 * @param string $type   Job type.
		 * @param string $error  Last error.
		 */
		do_action( 'visuaro/queue/job_failed', $job_id, (string) $job['type'], $error );
	}

	private function raiseLimits(): void {
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}
		if ( function_exists( 'set_time_limit' ) && ! ini_get( 'safe_mode' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged -- Print file rendering of large areas can exceed the default limit; hosts that forbid it are left alone.
			@set_time_limit( 300 );
		}
	}
}
