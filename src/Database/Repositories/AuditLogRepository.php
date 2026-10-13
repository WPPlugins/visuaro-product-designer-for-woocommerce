<?php
/**
 * Audit log repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class AuditLogRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'audit_log';
	}

	protected function columns(): array {
		return array( 'id', 'actor_id', 'action', 'subject_type', 'subject_id', 'diff', 'ip', 'user_agent', 'created_at' );
	}

	/** @return list<array<string, mixed>> */
	public function listRecent( int $limit, int $offset = 0 ): array {
		return $this->query()->orderBy( 'id', 'DESC' )->limit( $limit, $offset )->get();
	}

	public function countAll(): int {
		return $this->query()->count();
	}

	public function pruneOlderThan( int $days ): int {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb   = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Housekeeping delete on the plugin's own table.
		$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $this->table(), $cutoff ) );
		return false === $result ? 0 : (int) $result;
	}
}
