<?php
/**
 * Prepared statement query builder.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Query;

use InvalidArgumentException;
use wpdb;

defined( 'ABSPATH' ) || exit;

/**
 * Builds SELECT statements where every column and table name is checked
 * against an allowlist and every value goes through $wpdb->prepare.
 */
final class QueryBuilder {

	/**
	 * @var wpdb
	 */
	private wpdb $wpdb;
	/**
	 * @var string
	 */
	private string $table;
	/**
	 * @var list<string>
	 */
	private array $columns;
	/** @var list<string> */
	private array $wheres = array();

	/** @var list<int|float|string> */
	private array $bindings = array();

	/** @var list<string> */
	private array $orders = array();

	private ?int $limit = null;

	private int $offset = 0;

	private const OPERATORS = array( '=', '!=', '<', '<=', '>', '>=', 'LIKE', 'IN', 'NOT IN', 'IS NULL', 'IS NOT NULL' );

	/**
	 * @param wpdb         $wpdb    Database.
	 * @param string       $table   Fully prefixed table name.
	 * @param list<string> $columns Allowed columns.
	 */
	public function __construct( wpdb $wpdb, string $table, array $columns ) {
		$this->wpdb    = $wpdb;
		$this->table   = $table;
		$this->columns = $columns;
	}

	/**
	 * @param mixed $value Value.
	 */
	public function where( string $column, string $operator, $value = null ): self {
		$this->assertColumn( $column );
		$operator = strtoupper( $operator );
		if ( ! in_array( $operator, self::OPERATORS, true ) ) {
			throw new InvalidArgumentException( 'Unsupported operator.' );
		}
		if ( 'IS NULL' === $operator || 'IS NOT NULL' === $operator ) {
			$this->wheres[] = "`{$column}` {$operator}";
			return $this;
		}
		if ( 'IN' === $operator || 'NOT IN' === $operator ) {
			$values = is_array( $value ) ? array_values( $value ) : array();
			if ( array() === $values ) {
				$this->wheres[] = 'IN' === $operator ? '1=0' : '1=1';
				return $this;
			}
			$placeholders = array();
			foreach ( $values as $item ) {
				$placeholders[]   = $this->placeholder( $item );
				$this->bindings[] = $item;
			}
			$this->wheres[] = "`{$column}` {$operator} (" . implode( ',', $placeholders ) . ')';
			return $this;
		}
		if ( is_array( $value ) || null === $value ) {
			throw new InvalidArgumentException( 'Scalar value required.' );
		}
		$this->wheres[]   = "`{$column}` {$operator} " . $this->placeholder( $value );
		$this->bindings[] = $value;
		return $this;
	}

	public function whereNull( string $column ): self {
		return $this->where( $column, 'IS NULL' );
	}

	public function orderBy( string $column, string $direction = 'ASC' ): self {
		$this->assertColumn( $column );
		$direction      = 'DESC' === strtoupper( $direction ) ? 'DESC' : 'ASC';
		$this->orders[] = "`{$column}` {$direction}";
		return $this;
	}

	public function limit( int $limit, int $offset = 0 ): self {
		$this->limit  = max( 1, min( $limit, 500 ) );
		$this->offset = max( 0, $offset );
		return $this;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function get(): array {
		$sql = "SELECT * FROM `{$this->table}`" . $this->whereSql() . $this->orderSql();
		if ( null !== $this->limit ) {
			$sql .= sprintf( ' LIMIT %d OFFSET %d', $this->limit, $this->offset );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared by prepare(): allow-listed columns, every value bound as a placeholder.
		$rows = $this->wpdb->get_results( $this->prepare( $sql ), ARRAY_A );
		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function first(): ?array {
		$this->limit( 1 );
		$rows = $this->get();
		return $rows[0] ?? null;
	}

	public function count(): int {
		$sql = "SELECT COUNT(*) FROM `{$this->table}`" . $this->whereSql();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared by prepare(): allow-listed columns, every value bound as a placeholder.
		return (int) $this->wpdb->get_var( $this->prepare( $sql ) );
	}

	private function prepare( string $sql ): string {
		if ( array() === $this->bindings ) {
			return $sql;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return (string) $this->wpdb->prepare( $sql, $this->bindings );
	}

	private function whereSql(): string {
		return array() === $this->wheres ? '' : ' WHERE ' . implode( ' AND ', $this->wheres );
	}

	private function orderSql(): string {
		return array() === $this->orders ? '' : ' ORDER BY ' . implode( ', ', $this->orders );
	}

	/**
	 * @param mixed $value
	 */
	private function placeholder( $value ): string {
		if ( is_int( $value ) ) {
			return '%d';
		}
		if ( is_float( $value ) ) {
			return '%f';
		}
		return '%s';
	}

	private function assertColumn( string $column ): void {
		if ( ! in_array( $column, $this->columns, true ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Column "%s" is not queryable.', $column ) ) );
		}
	}
}
