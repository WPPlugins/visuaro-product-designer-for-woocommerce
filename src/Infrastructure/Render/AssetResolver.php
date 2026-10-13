<?php
/**
 * Resolves layer asset references to local files.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;

defined( 'ABSPATH' ) || exit;

final class AssetResolver {

	private StorageManager $storage;
	/**
	 * @var array<string, array<string, mixed>>
	 */
	private array $assets;
	/**
	 * @param array<string, array<string, mixed>> $assets Asset rows keyed by uuid.
	 */
	public function __construct( StorageManager $storage, array $assets ) {
		$this->storage = $storage;
		$this->assets  = $assets;
	}

	/**
	 * @return array{path: string, mime: string, width: int, height: int}|null
	 */
	public function resolve( string $uuid ): ?array {
		$row = $this->assets[ $uuid ] ?? null;
		if ( null === $row ) {
			return null;
		}
		$path = $this->storage->driver( (string) ( $row['storage_driver'] ?? 'local' ) )->localPath( (string) $row['path'] );
		if ( null === $path ) {
			return null;
		}
		return array(
			'path'   => $path,
			'mime'   => (string) $row['mime'],
			'width'  => (int) $row['width'],
			'height' => (int) $row['height'],
		);
	}

	/** @return array<string, array<string, mixed>> */
	public function all(): array {
		return $this->assets;
	}
}
