<?php
/**
 * Design document aggregate.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Design;

defined( 'ABSPATH' ) || exit;

/**
 * Read only accessor over a validated design document array.
 *
 * The document format (see assets/shared/design-schema/design-schema.json):
 *   schemaVersion, id, product, dpi, colorSpace,
 *   views: [ { id, printAreaId, width, height, layers: [ Layer ] } ]
 * Geometry is expressed in points relative to the print area origin.
 */
final class DesignDocument {

	/**
	 * @var array<string, mixed>
	 */
	private array $data;
	public const SCHEMA_VERSION = 1;

	/**
	 * @param array<string, mixed> $data Validated document.
	 */
	public function __construct( array $data ) {
		$this->data = $data;
	}

	/** @return array<string, mixed> */
	public function toArray(): array {
		return $this->data;
	}

	public function schemaVersion(): int {
		return (int) ( $this->data['schemaVersion'] ?? self::SCHEMA_VERSION );
	}

	public function dpi(): int {
		return (int) ( $this->data['dpi'] ?? 300 );
	}

	public function colorSpace(): string {
		return (string) ( $this->data['colorSpace'] ?? 'srgb' );
	}

	/** @return list<array<string, mixed>> */
	public function views(): array {
		$views = $this->data['views'] ?? array();
		return is_array( $views ) ? array_values( $views ) : array();
	}

	/** @return array<string, mixed>|null */
	public function view( string $view_id ): ?array {
		foreach ( $this->views() as $view ) {
			if ( ( $view['id'] ?? '' ) === $view_id ) {
				return $view;
			}
		}
		return null;
	}

	/**
	 * Every layer across all views, groups flattened depth first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function allLayers(): array {
		$out = array();
		foreach ( $this->views() as $view ) {
			foreach ( self::flatten( $view['layers'] ?? array() ) as $layer ) {
				$out[] = $layer;
			}
		}
		return $out;
	}

	/**
	 * @param array<int, mixed> $layers Layers.
	 * @return list<array<string, mixed>>
	 */
	public static function flatten( array $layers ): array {
		$out = array();
		foreach ( $layers as $layer ) {
			if ( ! is_array( $layer ) ) {
				continue;
			}
			$out[] = $layer;
			if ( 'group' === ( $layer['type'] ?? '' ) && isset( $layer['children'] ) && is_array( $layer['children'] ) ) {
				foreach ( self::flatten( $layer['children'] ) as $child ) {
					$out[] = $child;
				}
			}
		}
		return $out;
	}

	/**
	 * Views that actually contain at least one visible layer.
	 *
	 * @return list<string>
	 */
	public function usedViewIds(): array {
		$ids = array();
		foreach ( $this->views() as $view ) {
			foreach ( self::flatten( $view['layers'] ?? array() ) as $layer ) {
				if ( false !== ( $layer['visible'] ?? true ) && 'group' !== ( $layer['type'] ?? '' ) ) {
					$ids[] = (string) $view['id'];
					break;
				}
			}
		}
		return $ids;
	}

	/**
	 * Asset UUIDs referenced by image layers.
	 *
	 * @return list<string>
	 */
	public function assetIds(): array {
		$ids = array();
		foreach ( $this->allLayers() as $layer ) {
			if ( 'image' === ( $layer['type'] ?? '' ) && ! empty( $layer['assetId'] ) ) {
				$ids[ (string) $layer['assetId'] ] = true;
			}
		}
		return array_keys( $ids );
	}

	public function contentHash(): string {
		return ContentHash::of( $this->data );
	}
}
