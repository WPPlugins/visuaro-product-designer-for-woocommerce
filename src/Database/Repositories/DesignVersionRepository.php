<?php
/**
 * Design version repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

use Visuaro\ProductDesigner\Database\Migrations\MigrationRunner;
use Visuaro\ProductDesigner\Database\Schema\SchemaDefinition;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

final class DesignVersionRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'design_versions';
	}

	protected function columns(): array {
		return array( 'id', 'design_id', 'version', 'document', 'content_hash', 'author_id', 'note', 'created_at', 'pinned_until' );
	}

	/** Days a cart keeps its design version safe from pruning; renewed while the cart is used. */
	public const PIN_DAYS = 30;

	/** The pinned_until column arrives with schema version 2. */
	private function pinsAvailable(): bool {
		return (int) get_option( MigrationRunner::OPTION, 0 ) >= 2;
	}

	/**
	 * Keep a version (the one a cart uses) out of the pruning for the given number of days.
	 */
	public function pin( int $version_id, int $days = self::PIN_DAYS ): bool {
		if ( $version_id <= 0 || ! $this->pinsAvailable() ) {
			return false;
		}
		return $this->update( $version_id, array( 'pinned_until' => gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) ) );
	}

	/**
	 * Renew a cart's pin when less than a week is left, so active carts never lose their version.
	 *
	 * @param array<string, mixed> $row Version row.
	 */
	public function renewPin( array $row ): void {
		$until = isset( $row['pinned_until'] ) ? strtotime( (string) $row['pinned_until'] . ' UTC' ) : false;
		if ( false === $until || $until - time() < 7 * DAY_IN_SECONDS ) {
			$this->pin( (int) $row['id'] );
		}
	}

	public function nextVersionNumber( int $design_id ): int {
		$last = $this->query()->where( 'design_id', '=', $design_id )->orderBy( 'version', 'DESC' )->first();
		return null === $last ? 1 : (int) $last['version'] + 1;
	}

	/**
	 * @return list<array<string, mixed>> Without the document column, newest first.
	 */
	public function listForDesign( int $design_id, int $limit = 50 ): array {
		$rows = $this->query()->where( 'design_id', '=', $design_id )->orderBy( 'version', 'DESC' )->limit( $limit )->get();
		foreach ( $rows as &$row ) {
			unset( $row['document'] );
		}
		return $rows;
	}

	/**
	 * Decoded document for a version.
	 *
	 * @return array<string, mixed>|null
	 */
	public function document( int $version_id ): ?array {
		$row = $this->find( $version_id );
		if ( null === $row ) {
			return null;
		}
		return Json::decode( Json::unpack( (string) $row['document'] ) );
	}

	/**
	 * Delete all but the newest $keep versions of a design. Versions an order
	 * points to and versions pinned by a cart are always kept.
	 */
	public function pruneOlderThan( int $design_id, int $keep ): int {
		$rows = $this->query()->where( 'design_id', '=', $design_id )->orderBy( 'version', 'DESC' )->limit( 500 )->get();
		$old  = array_slice( $rows, $keep );
		if ( array() === $old ) {
			return 0;
		}
		$kept    = $this->orderedVersionIds( $design_id );
		$now     = $this->now();
		$removed = 0;
		foreach ( $old as $row ) {
			if ( in_array( (int) $row['id'], $kept, true ) || ( ! empty( $row['pinned_until'] ) && (string) $row['pinned_until'] > $now ) ) {
				continue;
			}
			if ( $this->delete( (int) $row['id'] ) ) {
				++$removed;
			}
		}
		return $removed;
	}

	/**
	 * Version ids referenced by order items of a design.
	 *
	 * @return list<int>
	 */
	private function orderedVersionIds( int $design_id ): array {
		$table = SchemaDefinition::table( 'order_designs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared in place with %i and %d; read at prune time, must be current.
		$ids = $this->wpdb->get_col( $this->wpdb->prepare( 'SELECT DISTINCT version_id FROM %i WHERE design_id = %d', $table, $design_id ) );
		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}
}
