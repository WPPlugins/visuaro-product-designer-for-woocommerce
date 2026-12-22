<?php
/**
 * Design repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class DesignRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'designs';
	}

	protected function columns(): array {
		return array( 'id', 'uuid', 'user_id', 'guest_token', 'product_id', 'variation_id', 'template_id', 'status', 'name', 'content_hash', 'current_version_id', 'thumbnail_path', 'previews', 'created_at', 'updated_at', 'deleted_at' );
	}

	/** @return array<string, mixed>|null */
	public function findByUuid( string $uuid ): ?array {
		return $this->query()->where( 'uuid', '=', $uuid )->whereNull( 'deleted_at' )->first();
	}

	/**
	 * Also finds a deleted design, for orders placed with a design that was
	 * deleted while it sat in the cart.
	 *
	 * @return array<string, mixed>|null
	 */
	public function findByUuidIncludingDeleted( string $uuid ): ?array {
		return $this->query()->where( 'uuid', '=', $uuid )->first();
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listForUser( int $user_id, int $limit = 50, int $offset = 0 ): array {
		return $this->query()
			->where( 'user_id', '=', $user_id )
			->whereNull( 'deleted_at' )
			->where( 'status', '!=', 'abandoned' )
			->orderBy( 'updated_at', 'DESC' )
			->limit( $limit, $offset )
			->get();
	}

	public function countForUser( int $user_id ): int {
		return $this->query()->where( 'user_id', '=', $user_id )->whereNull( 'deleted_at' )->count();
	}

	/**
	 * Move guest owned designs to a user account after login or registration.
	 */
	public function claimGuestDesigns( string $guest_token, int $user_id ): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $this->wpdb->update(
			$this->table(),
			array(
				'user_id'     => $user_id,
				'guest_token' => null,
			),
			array(
				'guest_token' => $guest_token,
				'user_id'     => 0,
			),
			array( '%d', null ),
			array( '%s', '%d' )
		);
		return false === $result ? 0 : (int) $result;
	}

	/**
	 * Draft designs not touched for the given number of days.
	 *
	 * @return list<int>
	 */
	public function findAbandonedIds( int $days, int $limit = 200 ): array {
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows   = $this->query()
			->where( 'status', '=', 'draft' )
			->where( 'updated_at', '<', $cutoff )
			->whereNull( 'deleted_at' )
			->limit( $limit )
			->get();
		return array_map( static fn( array $row ): int => (int) $row['id'], $rows );
	}

	public function countByStatus( string $status ): int {
		return $this->query()->where( 'status', '=', $status )->whereNull( 'deleted_at' )->count();
	}
}
