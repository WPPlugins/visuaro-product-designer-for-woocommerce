<?php
/**
 * Storage driver contract.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Paths are driver relative keys such as "private/2026/09/abcd.png".
 * Public keys live under "public/", everything else is private and only
 * reachable through a signed URL.
 */
interface StorageDriver {

	public function name(): string;

	public function put( string $key, string $contents ): bool;

	public function putFile( string $key, string $local_path ): bool;

	public function get( string $key ): ?string;

	public function exists( string $key ): bool;

	public function delete( string $key ): bool;

	public function size( string $key ): int;

	/** Absolute filesystem path when the driver is local, otherwise a temp copy. */
	public function localPath( string $key ): ?string;

	/** Public URL for keys under "public/", null for private keys. */
	public function publicUrl( string $key ): ?string;
}
