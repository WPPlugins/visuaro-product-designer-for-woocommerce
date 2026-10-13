<?php
/**
 * Print file generation job.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue\Jobs;

use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Infrastructure\Queue\JobHandler;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

final class GeneratePrintFilesJob implements JobHandler {

	private PrintFileService $service;
	public const TYPE = 'generate_print_files';

	public function __construct( PrintFileService $service ) {
		$this->service = $service;
	}

	public function type(): string {
		return self::TYPE;
	}

	public function maxAttempts(): int {
		return 3;
	}

	public function handle( array $payload ): Result {
		$id = (int) ( $payload['order_design_id'] ?? 0 );
		if ( $id <= 0 ) {
			return Result::fail( 'bad_payload', 'Missing order_design_id.' );
		}
		$result = $this->service->generate( $id );
		return $result->isOk() ? Result::ok( true ) : $result;
	}
}
