<?php
/**
 * Queue contract.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue;

defined( 'ABSPATH' ) || exit;

interface Queue {

	/**
	 * Persist a job and schedule its execution. Returns the job id.
	 *
	 * @param array<string, mixed> $payload Payload.
	 */
	public function push( string $type, array $payload, int $delay_seconds = 0 ): int;

	public function name(): string;
}
