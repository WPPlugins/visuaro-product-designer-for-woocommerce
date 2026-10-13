<?php
/**
 * Product configuration repository.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Repositories;

use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

final class ProductConfigRepository extends AbstractRepository {

	protected function tableKey(): string {
		return 'product_config';
	}

	protected function columns(): array {
		return array( 'id', 'product_id', 'variation_id', 'template_id', 'enabled', 'settings', 'updated_at' );
	}

	/** @return array<string, mixed>|null */
	public function findForProduct( int $product_id, int $variation_id = 0 ): ?array {
		$cache_key = "product_config_{$product_id}_{$variation_id}";
		$cached    = wp_cache_get( $cache_key, 'visuaro' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$row = $this->query()->where( 'product_id', '=', $product_id )->where( 'variation_id', '=', $variation_id )->first();
		if ( null === $row && $variation_id > 0 ) {
			$row = $this->query()->where( 'product_id', '=', $product_id )->where( 'variation_id', '=', 0 )->first();
		}
		if ( null !== $row ) {
			$row['settings'] = Json::decode( (string) ( $row['settings'] ?? '' ) ) ?? array();
			wp_cache_set( $cache_key, $row, 'visuaro', 15 * MINUTE_IN_SECONDS );
		}
		return $row;
	}

	/**
	 * @param array<string, mixed> $settings Settings.
	 */
	public function upsert( int $product_id, int $variation_id, ?int $template_id, bool $enabled, array $settings ): int {
		$existing = $this->query()->where( 'product_id', '=', $product_id )->where( 'variation_id', '=', $variation_id )->first();
		$data     = array(
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
			'template_id'  => $template_id,
			'enabled'      => $enabled ? 1 : 0,
			'settings'     => Json::encode( $settings ),
			'updated_at'   => $this->now(),
		);
		wp_cache_delete( "product_config_{$product_id}_{$variation_id}", 'visuaro' );
		wp_cache_delete( "product_config_{$product_id}_0", 'visuaro' );
		if ( null !== $existing ) {
			$this->update( (int) $existing['id'], $data );
			return (int) $existing['id'];
		}
		return $this->insert( $data );
	}

	public function countEnabled(): int {
		return $this->query()->where( 'enabled', '=', 1 )->count();
	}

	/** @return list<array<string, mixed>> */
	public function listForTemplate( int $template_id ): array {
		return $this->query()->where( 'template_id', '=', $template_id )->limit( 500 )->get();
	}
}
