<?php
/**
 * Asset repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class AssetRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'assets';
	}

	protected function columns(): array {
		return array( 'id', 'uuid', 'owner_id', 'guest_token', 'kind', 'storage_driver', 'path', 'preview_path', 'mime', 'bytes', 'width', 'height', 'dpi', 'color_space', 'checksum', 'sanitized', 'meta', 'created_at', 'updated_at', 'deleted_at' );
	}

	/** @return array<string, mixed>|null */
	public function findByUuid( string $uuid ): ?array {
		return $this->query()->where( 'uuid', '=', $uuid )->whereNull( 'deleted_at' )->first();
	}

	/**
	 * @param list<string> $uuids UUIDs.
	 * @return array<string, array<string, mixed>> Keyed by uuid.
	 */
	public function findManyByUuid( array $uuids ): array {
		if ( array() === $uuids ) {
			return array();
		}
		$rows = $this->query()->where( 'uuid', 'IN', array_values( $uuids ) )->whereNull( 'deleted_at' )->limit( 500 )->get();
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (string) $row['uuid'] ] = $row;
		}
		return $out;
	}

	/** @return list<array<string, mixed>> */
	public function listForOwner( int $owner_id, ?string $guest_token, string $kind = 'upload', int $limit = 60 ): array {
		$query = $this->query()->where( 'kind', '=', $kind )->whereNull( 'deleted_at' )->orderBy( 'id', 'DESC' )->limit( $limit );
		if ( $owner_id > 0 ) {
			$query->where( 'owner_id', '=', $owner_id );
		} elseif ( null !== $guest_token && '' !== $guest_token ) {
			$query->where( 'guest_token', '=', $guest_token );
		} else {
			return array();
		}
		return $query->get();
	}

	/** @return list<array<string, mixed>> */
	public function listByKind( string $kind, int $limit = 200 ): array {
		return $this->query()->where( 'kind', '=', $kind )->whereNull( 'deleted_at' )->orderBy( 'id', 'DESC' )->limit( $limit )->get();
	}

	public function claimGuestAssets( string $guest_token, int $user_id ): void {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$this->wpdb->update(
			$this->table(),
			array(
				'owner_id'    => $user_id,
				'guest_token' => null,
			),
			array(
				'guest_token' => $guest_token,
				'owner_id'    => 0,
			),
			array( '%d', null ),
			array( '%s', '%d' )
		);
	}
}
