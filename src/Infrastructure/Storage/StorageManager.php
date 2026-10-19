<?php
/**
 * Storage manager.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Storage;

use Visuaro\ProductDesigner\Support\Str;

defined( 'ABSPATH' ) || exit;

/**
 * Chooses the driver and generates non guessable keys. Third party drivers
 * (S3, R2, GCS, Azure) register through the visuaro/storage/drivers filter.
 */
final class StorageManager {

	private string $default;
	/** @var array<string, StorageDriver> */
	private array $drivers = array();

	public function __construct( string $default ) {
		$this->default          = $default;
		$this->drivers['local'] = new LocalDriver();
	}

	public function register( StorageDriver $driver ): void {
		$this->drivers[ $driver->name() ] = $driver;
	}

	public function driver( ?string $name = null ): StorageDriver {
		$name = $name ?? $this->default;
		if ( ! isset( $this->drivers[ $name ] ) ) {
			/**
			 * Filter the registered storage drivers, letting add-ons provide S3, R2, GCS or Azure.
			 *
			 * @since 1.0.0
			 * @param array<string, StorageDriver> $drivers Drivers keyed by name.
			 */
			$this->drivers = (array) apply_filters( 'visuaro/storage/drivers', $this->drivers );
		}
		return $this->drivers[ $name ] ?? $this->drivers['local'];
	}

	public function defaultName(): string {
		return $this->default;
	}

	/**
	 * Every registered driver, keyed by name.
	 *
	 * @return array<string, StorageDriver>
	 */
	public function drivers(): array {
		$this->driver();
		return array_filter( $this->drivers, static fn( $driver ): bool => $driver instanceof StorageDriver );
	}

	/**
	 * The driver that holds a key: the preferred one (for example the driver
	 * recorded on the row), then the default, then any other registered
	 * driver, so files saved before a storage switch are still found.
	 */
	public function locate( string $key, string $preferred = '' ): ?StorageDriver {
		$tried      = array();
		$candidates = array();
		if ( '' !== $preferred && isset( $this->drivers()[ $preferred ] ) ) {
			$candidates[] = $this->drivers[ $preferred ];
		}
		$candidates[] = $this->driver();
		foreach ( $this->drivers() as $driver ) {
			$candidates[] = $driver;
		}
		foreach ( $candidates as $driver ) {
			$id = spl_object_id( $driver );
			if ( isset( $tried[ $id ] ) ) {
				continue;
			}
			$tried[ $id ] = true;
			if ( $driver->exists( $key ) ) {
				return $driver;
			}
		}
		return null;
	}

	/**
	 * Random storage key inside a dated folder, for example "private/2026/09/3f9a...c2.png".
	 */
	public function newKey( string $visibility, string $extension, string $folder = '' ): string {
		$visibility = 'public' === $visibility ? 'public' : 'private';
		$folder     = '' !== $folder ? trim( $folder, '/' ) . '/' : '';
		return sprintf( '%s/%s%s/%s.%s', $visibility, $folder, gmdate( 'Y/m' ), Str::randomToken( 16 ), preg_replace( '/[^a-z0-9]/', '', strtolower( $extension ) ) );
	}
}
