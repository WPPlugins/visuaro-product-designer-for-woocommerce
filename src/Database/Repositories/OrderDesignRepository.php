<?php
/**
 * Order design repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class OrderDesignRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'order_designs';
	}

	protected function columns(): array {
		return array( 'id', 'order_id', 'order_item_id', 'design_id', 'version_id', 'print_files', 'production_status', 'vendor_id', 'notes', 'created_at', 'updated_at', 'deleted_at' );
	}

	/** @return array<string, mixed>|null */
	public function findByOrderItem( int $order_item_id ): ?array {
		return $this->query()->where( 'order_item_id', '=', $order_item_id )->first();
	}

	/** @return list<array<string, mixed>> */
	public function listForOrder( int $order_id ): array {
		return $this->query()->where( 'order_id', '=', $order_id )->orderBy( 'id' )->limit( 100 )->get();
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listQueue( ?string $status, int $limit, int $offset ): array {
		$query = $this->query()->orderBy( 'id', 'DESC' )->limit( $limit, $offset );
		if ( null !== $status && '' !== $status ) {
			$query->where( 'production_status', '=', $status );
		}
		return $query->get();
	}

	public function countQueue( ?string $status ): int {
		$query = $this->query();
		if ( null !== $status && '' !== $status ) {
			$query->where( 'production_status', '=', $status );
		}
		return $query->count();
	}

	public function countForDesign( int $design_id ): int {
		return $this->query()->where( 'design_id', '=', $design_id )->count();
	}
}
