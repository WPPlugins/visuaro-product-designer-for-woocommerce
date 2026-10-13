<?php
/**
 * Synchronous queue fallback.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Runs jobs on shutdown of the current request when Action Scheduler is not
 * available. Keeps the plugin functional on minimal installs.
 */
final class SyncQueue extends AbstractQueue {

	/** @var list<int> */
	private array $pending = array();

	private bool $hooked = false;

	public function name(): string {
		return 'sync';
	}

	public function push( string $type, array $payload, int $delay_seconds = 0 ): int {
		$job_id = $this->persist( $type, $payload, 0 );
		if ( $job_id > 0 ) {
			$this->pending[] = $job_id;
			if ( ! $this->hooked ) {
				$this->hooked = true;
				add_action( 'shutdown', array( $this, 'flush' ), 100 );
			}
		}
		return $job_id;
	}

	public function flush(): void {
		$ids           = $this->pending;
		$this->pending = array();
		foreach ( $ids as $id ) {
			do_action( 'visuaro_run_job', $id );
		}
	}
}
