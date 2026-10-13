<?php
/**
 * Analytics event repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class EventRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'events';
	}

	protected function columns(): array {
		return array( 'id', 'event', 'product_id', 'design_id', 'session_hash', 'meta', 'created_at' );
	}

	public function countSince( string $event, int $days ): int {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		return $this->query()->where( 'event', '=', $event )->where( 'created_at', '>=', $cutoff )->count();
	}

	public function pruneOlderThan( int $days ): void {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb   = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Housekeeping delete on the plugin's own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $this->table(), $cutoff ) );
	}
}
