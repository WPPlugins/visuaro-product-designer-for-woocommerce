<?php
/**
 * Base repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

use Visuaro\ProductDesigner\Database\Query\QueryBuilder;
use Visuaro\ProductDesigner\Database\Schema\SchemaDefinition;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Thin wrapper over $wpdb that guarantees prepared statements, a column
 * allowlist per table, and a per request identity map.
 */
abstract class AbstractRepository {

	protected wpdb $wpdb;

	/** @var array<int, array<string, mixed>> */
	private array $identity = array();

	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	abstract protected function tableKey(): string;

	/** @return list<string> Queryable columns. */
	abstract protected function columns(): array;

	public function table(): string {
		return SchemaDefinition::table( $this->tableKey() );
	}

	public function query(): QueryBuilder {
		return new QueryBuilder( $this->wpdb, $this->table(), $this->columns() );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		if ( $id <= 0 ) {
			return null;
		}
		if ( isset( $this->identity[ $id ] ) ) {
			return $this->identity[ $id ];
		}
		$row = $this->query()->where( 'id', '=', $id )->first();
		if ( null !== $row ) {
			$this->identity[ $id ] = $row;
		}
		return $row;
	}

	/**
	 * @param array<string, mixed> $data Column values.
	 * @return int New row id, 0 on failure.
	 */
	public function insert( array $data ): int {
		$data = $this->onlyColumns( $data );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $this->wpdb->insert( $this->table(), $data, $this->formats( $data ) );
		return false === $ok ? 0 : (int) $this->wpdb->insert_id;
	}

	/**
	 * @param array<string, mixed> $data Column values.
	 */
	public function update( int $id, array $data ): bool {
		$data = $this->onlyColumns( $data );
		if ( array() === $data ) {
			return false;
		}
		unset( $this->identity[ $id ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $this->wpdb->update( $this->table(), $data, array( 'id' => $id ), $this->formats( $data ), array( '%d' ) );
		return false !== $result;
	}

	public function delete( int $id ): bool {
		unset( $this->identity[ $id ] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return false !== $this->wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
	}

	public function softDelete( int $id ): bool {
		return $this->update( $id, array( 'deleted_at' => $this->now() ) );
	}

	public function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public function forget( int $id ): void {
		unset( $this->identity[ $id ] );
	}

	/**
	 * @param array<string, mixed> $data Data.
	 * @return array<string, mixed>
	 */
	protected function onlyColumns( array $data ): array {
		return array_intersect_key( $data, array_flip( $this->columns() ) );
	}

	/**
	 * @param array<string, mixed> $data Data.
	 * @return list<string>
	 */
	protected function formats( array $data ): array {
		$formats = array();
		foreach ( $data as $value ) {
			$formats[] = is_int( $value ) ? '%d' : ( is_float( $value ) ? '%f' : '%s' );
		}
		return $formats;
	}
}
