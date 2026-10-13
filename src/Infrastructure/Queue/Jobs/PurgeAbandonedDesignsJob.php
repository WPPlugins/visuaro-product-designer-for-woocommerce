<?php
/**
 * Retention job.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Queue\Jobs;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\AuditLogRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\EventRepository;
use Visuaro\ProductDesigner\Infrastructure\Queue\JobHandler;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Marks stale drafts abandoned and prunes audit and analytics rows past
 * the configured retention, so the tables never grow without bound.
 */
final class PurgeAbandonedDesignsJob implements JobHandler {

	private DesignRepository $designs;
	private AuditLogRepository $audit;
	private EventRepository $events;
	private Settings $settings;
	public const TYPE = 'purge_abandoned';

	public function __construct( DesignRepository $designs, AuditLogRepository $audit, EventRepository $events, Settings $settings ) {
		$this->designs  = $designs;
		$this->audit    = $audit;
		$this->events   = $events;
		$this->settings = $settings;
	}

	public function type(): string {
		return self::TYPE;
	}

	public function maxAttempts(): int {
		return 1;
	}

	public function handle( array $payload ): Result {
		$days = max( 1, $this->settings->int( 'abandoned_days' ) );
		foreach ( $this->designs->findAbandonedIds( $days ) as $id ) {
			$this->designs->update(
				$id,
				array(
					'status'     => 'abandoned',
					'updated_at' => $this->designs->now(),
				)
			);
		}
		$this->audit->pruneOlderThan( max( 7, $this->settings->int( 'audit_retention_days' ) ) );
		$this->events->pruneOlderThan( 400 );
		return Result::ok( true );
	}
}
