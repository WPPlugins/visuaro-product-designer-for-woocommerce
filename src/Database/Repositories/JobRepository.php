<?php
/**
 * Job repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class JobRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'jobs';
	}

	protected function columns(): array {
		return array( 'id', 'type', 'payload', 'status', 'attempts', 'last_error', 'scheduled_at', 'completed_at', 'created_at' );
	}

	/** @return list<array<string, mixed>> */
	public function listRecent( int $limit = 50, ?string $status = null ): array {
		$query = $this->query()->orderBy( 'id', 'DESC' )->limit( $limit );
		if ( null !== $status ) {
			$query->where( 'status', '=', $status );
		}
		return $query->get();
	}

	public function countByStatus( string $status ): int {
		return $this->query()->where( 'status', '=', $status )->count();
	}
}
