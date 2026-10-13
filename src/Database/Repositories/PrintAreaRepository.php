<?php
/**
 * Print area repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class PrintAreaRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'print_areas';
	}

	protected function columns(): array {
		return array( 'id', 'template_id', 'view_id', 'area_key', 'name', 'geometry', 'bleed_mm', 'safe_mm', 'target_dpi', 'methods', 'sort_order' );
	}

	/** @return list<array<string, mixed>> */
	public function listForTemplate( int $template_id ): array {
		return $this->query()->where( 'template_id', '=', $template_id )->orderBy( 'sort_order' )->orderBy( 'id' )->limit( 100 )->get();
	}

	public function deleteForTemplate( int $template_id ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$this->wpdb->delete( $this->table(), array( 'template_id' => $template_id ), array( '%d' ) );
	}
}
