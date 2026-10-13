<?php
/**
 * Shared job persistence.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue;

use Visuaro\ProductDesigner\Database\Repositories\JobRepository;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

abstract class AbstractQueue implements Queue {

	protected JobRepository $jobs;
	public const HOOK = 'visuaro_run_job';

	public function __construct( JobRepository $jobs ) {
		$this->jobs = $jobs;
	}

	/**
	 * @param array<string, mixed> $payload Payload.
	 */
	protected function persist( string $type, array $payload, int $delay_seconds ): int {
		return $this->jobs->insert(
			array(
				'type'         => $type,
				'payload'      => Json::encode( $payload ),
				'status'       => 'queued',
				'attempts'     => 0,
				'scheduled_at' => gmdate( 'Y-m-d H:i:s', time() + $delay_seconds ),
				'created_at'   => $this->jobs->now(),
			)
		);
	}
}
