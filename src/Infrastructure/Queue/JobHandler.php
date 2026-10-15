<?php
/**
 * Job handler contract.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue;

use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

interface JobHandler {

	public function type(): string;

	/**
	 * @param array<string, mixed> $payload Payload.
	 * @return Result<mixed>
	 */
	public function handle( array $payload ): Result;

	public function maxAttempts(): int;
}
