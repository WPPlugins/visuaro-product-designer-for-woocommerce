<?php
/**
 * Design version repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

final class DesignVersionRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'design_versions';
	}

	protected function columns(): array {
		return array( 'id', 'design_id', 'version', 'document', 'content_hash', 'author_id', 'note', 'created_at' );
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

	public function pruneOlderThan( int $design_id, int $keep ): int {
		$rows    = $this->query()->where( 'design_id', '=', $design_id )->orderBy( 'version', 'DESC' )->limit( 500 )->get();
		$removed = 0;
		foreach ( array_slice( $rows, $keep ) as $row ) {
			if ( $this->delete( (int) $row['id'] ) ) {
				++$removed;
			}
		}
		return $removed;
	}
}
