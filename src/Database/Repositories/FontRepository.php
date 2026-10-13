<?php
/**
 * Font repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

defined( 'ABSPATH' ) || exit;

final class FontRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'fonts';
	}

	protected function columns(): array {
		return array( 'id', 'family', 'style', 'weight', 'files', 'license', 'subsettable', 'scripts', 'source', 'active', 'created_at' );
	}

	/** @return list<array<string, mixed>> */
	public function listActive(): array {
		$cached = wp_cache_get( 'fonts_active', 'visuaro' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$rows = $this->query()->where( 'active', '=', 1 )->orderBy( 'family' )->orderBy( 'weight' )->limit( 500 )->get();
		wp_cache_set( 'fonts_active', $rows, 'visuaro', 15 * MINUTE_IN_SECONDS );
		return $rows;
	}

	/** @return list<array<string, mixed>> */
	public function listAll(): array {
		return $this->query()->orderBy( 'family' )->orderBy( 'weight' )->limit( 500 )->get();
	}

	/** @return array<string, mixed>|null */
	public function findByFamily( string $family, int $weight = 400, string $style = 'normal' ): ?array {
		foreach ( $this->listActive() as $row ) {
			if ( strcasecmp( (string) $row['family'], $family ) === 0 && (int) $row['weight'] === $weight && (string) $row['style'] === $style ) {
				return $row;
			}
		}
		foreach ( $this->listActive() as $row ) {
			if ( strcasecmp( (string) $row['family'], $family ) === 0 ) {
				return $row;
			}
		}
		return null;
	}

	public function flushCache(): void {
		wp_cache_delete( 'fonts_active', 'visuaro' );
	}
}
