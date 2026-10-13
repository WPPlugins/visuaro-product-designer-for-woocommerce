<?php
/**
 * Action Scheduler backed queue.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue;

defined( 'ABSPATH' ) || exit;

final class ActionSchedulerQueue extends AbstractQueue {

	public function name(): string {
		return 'action_scheduler';
	}

	public function push( string $type, array $payload, int $delay_seconds = 0 ): int {
		$job_id = $this->persist( $type, $payload, $delay_seconds );
		if ( $job_id > 0 ) {
			if ( $delay_seconds > 0 ) {
				as_schedule_single_action( time() + $delay_seconds, self::HOOK, array( $job_id ), 'visuaro' );
			} else {
				as_enqueue_async_action( self::HOOK, array( $job_id ), 'visuaro' );
			}
		}
		return $job_id;
	}
}
