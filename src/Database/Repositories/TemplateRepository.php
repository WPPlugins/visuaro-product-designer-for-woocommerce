<?php
/**
 * Template repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

final class TemplateRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'templates';
	}

	protected function columns(): array {
		return array( 'id', 'uuid', 'type', 'category', 'name', 'slug', 'manifest', 'version', 'author_id', 'license', 'status', 'source', 'created_at', 'updated_at', 'deleted_at' );
	}

	/** @return array<string, mixed>|null */
	public function findBySlug( string $slug ): ?array {
		return $this->query()->where( 'slug', '=', $slug )->whereNull( 'deleted_at' )->first();
	}

	/**
	 * Any template with this slug, including deleted ones (slugs stay unique after deletion).
	 *
	 * @return array<string, mixed>|null
	 */
	public function findBySlugIncludingDeleted( string $slug ): ?array {
		return $this->query()->where( 'slug', '=', $slug )->first();
	}

	/** @return list<array<string, mixed>> */
	public function listByType( string $type, ?string $category = null, int $limit = 200, int $offset = 0 ): array {
		$query = $this->query()->where( 'type', '=', $type )->where( 'status', '=', 'published' )->whereNull( 'deleted_at' )->orderBy( 'name' )->limit( $limit, $offset );
		if ( null !== $category && '' !== $category ) {
			$query->where( 'category', '=', $category );
		}
		return $query->get();
	}

	/** Whether any template, also a deleted one that can come back, shows this file. File names are random, so the name is enough. */
	public function usesFile( string $key ): bool {
		return null !== $this->query()->where( 'manifest', 'LIKE', '%' . $this->wpdb->esc_like( basename( $key ) ) . '%' )->first();
	}

	public function countByType( string $type ): int {
		return $this->query()->where( 'type', '=', $type )->whereNull( 'deleted_at' )->count();
	}

	/**
	 * @return array<string, mixed> Decoded manifest.
	 */
	public function manifest( array $row ): array {
		return Json::decode( (string) ( $row['manifest'] ?? '{}' ) ) ?? array();
	}
}
