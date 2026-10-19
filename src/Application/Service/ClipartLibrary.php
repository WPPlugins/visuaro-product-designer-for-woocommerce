<?php
/**
 * Merchant clipart library.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Domain\Clipart\ClipartCategories;
use Visuaro\ProductDesigner\Domain\Clipart\ClipartManifest;
use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Result;
use Visuaro\ProductDesigner\Support\TempFile;

defined( 'ABSPATH' ) || exit;

/**
 * The shared clipart shoppers can add in the editor: merchant uploads and the
 * bundled starter pack, each an asset of kind "clipart" with its name and
 * category slug in the asset meta. Removing an item only takes it out of the
 * library (kind "clipart_removed"): the file stays, so saved designs and
 * orders that use it still show and print it.
 */
final class ClipartLibrary {

	public const KIND           = 'clipart';
	public const REMOVED_KIND   = 'clipart_removed';
	public const STARTER_OPTION = 'visuaro_clipart_starter';
	public const LIMIT          = 1000;

	private AssetRepository $assets;
	private AssetService $service;
	private string $directory;

	public function __construct( AssetRepository $assets, AssetService $service, string $directory = '' ) {
		$this->assets    = $assets;
		$this->service   = $service;
		$this->directory = '' !== $directory ? rtrim( $directory, '/' ) : VISUARO_PATH . 'library/clipart';
	}

	/** @return array<string, string> Slug to name, in the merchant's order. */
	public function categories(): array {
		return ClipartCategories::normalize( get_option( ClipartCategories::OPTION, array() ) );
	}

	/**
	 * @param array<string, string> $categories Slug to name.
	 */
	public function saveCategories( array $categories ): void {
		update_option( ClipartCategories::OPTION, ClipartCategories::normalize( $categories ), false );
	}

	/** The slug of a category name or slug, created when it is new ('' for none). */
	public function ensureCategory( string $name ): string {
		$current = $this->categories();
		list( $categories, $slug ) = ClipartCategories::ensure( $current, $name );
		if ( $categories !== $current ) {
			$this->saveCategories( $categories );
		}
		return $slug;
	}

	public function renameCategory( string $slug, string $name ): bool {
		$categories = $this->categories();
		$name       = ClipartCategories::sanitizeName( $name );
		if ( ! isset( $categories[ $slug ] ) || '' === $name ) {
			return false;
		}
		$categories[ $slug ] = $name;
		$this->saveCategories( $categories );
		return true;
	}

	/**
	 * Deletes a category; its clipart stays in the library without a category.
	 *
	 * @return int Items that lost the category.
	 */
	public function deleteCategory( string $slug ): int {
		$categories = $this->categories();
		if ( ! isset( $categories[ $slug ] ) ) {
			return 0;
		}
		unset( $categories[ $slug ] );
		$this->saveCategories( $categories );
		$count = 0;
		foreach ( $this->rows() as $row ) {
			if ( (string) ( self::meta( $row )['category'] ?? '' ) === $slug ) {
				$this->setMeta( $row, array( 'category' => '' ) );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Library rows, newest first. Vector stickers (stored as clipart once used) have their own panel and are left out.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function rows(): array {
		$stickers = array_flip( StickerLibrary::assetIds() );
		return array_values( array_filter( $this->assets->listByKind( self::KIND, self::LIMIT ), static fn( array $row ): bool => ! isset( $stickers[ (string) $row['uuid'] ] ) ) );
	}

	/**
	 * @param array<string, mixed> $row Asset row.
	 * @return array<string, mixed>
	 */
	public static function meta( array $row ): array {
		$meta = Json::decode( (string) ( $row['meta'] ?? '' ) );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * The editor payload of an asset plus its category.
	 *
	 * @param array<string, mixed>  $row        Asset row.
	 * @param array<string, string> $categories Slug to name.
	 * @return array<string, mixed>
	 */
	public function item( array $row, array $categories ): array {
		$meta = self::meta( $row );
		$slug = (string) ( $meta['category'] ?? '' );
		return $this->service->present( $row ) + array(
			'categoryId' => isset( $categories[ $slug ] ) ? $slug : '',
			'category'   => $categories[ $slug ] ?? '',
			'starter'    => (string) ( $meta['starter'] ?? '' ),
		);
	}

	/**
	 * Clipart for the editor, grouped in category order (uncategorised last), then by name.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function editorItems( int $product_id = 0 ): array {
		$categories = $this->categories();
		$order      = array_flip( array_keys( $categories ) );
		$items      = array();
		foreach ( array_slice( $this->rows(), 0, 500 ) as $row ) {
			$items[] = $this->item( $row, $categories );
		}
		usort(
			$items,
			static function ( array $a, array $b ) use ( $order ): int {
				$pa = '' === $a['categoryId'] ? PHP_INT_MAX : (int) $order[ $a['categoryId'] ];
				$pb = '' === $b['categoryId'] ? PHP_INT_MAX : (int) $order[ $b['categoryId'] ];
				return $pa === $pb ? strnatcasecmp( (string) $a['name'], (string) $b['name'] ) : $pa <=> $pb;
			}
		);
		/**
		 * Filter the clipart handed to the editor for a product.
		 *
		 * @since 1.3.0
		 * @param list<array<string, mixed>> $items      Asset payloads with categoryId and category.
		 * @param int                        $product_id Product.
		 */
		return array_values( (array) apply_filters( 'visuaro/clipart/editor_items', $items, $product_id ) );
	}

	/**
	 * Validates, sanitizes and stores one uploaded file as clipart.
	 *
	 * @param array<string, mixed> $file     One $_FILES entry.
	 * @param string               $category Category slug or name; a new name creates the category.
	 * @return Result<array<string, mixed>>
	 */
	public function upload( array $file, string $category = '' ): Result {
		$result = $this->service->uploadClipart( $file );
		if ( $result->isFail() ) {
			return $result;
		}
		$slug = '' !== trim( $category ) ? $this->ensureCategory( $category ) : '';
		$row  = $this->assets->findByUuid( (string) $result->value()['id'] );
		if ( null !== $row && '' !== $slug ) {
			$this->setMeta( $row, array( 'category' => $slug ) );
			$row = $this->assets->findByUuid( (string) $row['uuid'] ) ?? $row;
		}
		return Result::ok( null !== $row ? $this->item( $row, $this->categories() ) : $result->value() );
	}

	/** The library row for a UUID, or null when it is not (or no longer) library clipart. */
	public function find( string $uuid ): ?array {
		$row = $this->assets->findByUuid( $uuid );
		return null !== $row && self::KIND === (string) $row['kind'] ? $row : null;
	}

	/**
	 * Renames an item and or moves it to a category ('' for none). Unknown keys are ignored.
	 *
	 * @param array{name?: string, category?: string} $changes Changes.
	 */
	public function update( string $uuid, array $changes ): bool {
		$row = $this->find( $uuid );
		if ( null === $row ) {
			return false;
		}
		$patch = array();
		if ( isset( $changes['name'] ) ) {
			$name = ClipartCategories::sanitizeName( (string) $changes['name'] );
			if ( '' !== $name ) {
				$patch['name'] = $name;
			}
		}
		if ( isset( $changes['category'] ) ) {
			$slug              = (string) $changes['category'];
			$patch['category'] = isset( $this->categories()[ $slug ] ) ? $slug : '';
		}
		$meta = self::meta( $row );
		if ( array_merge( $meta, $patch ) === $meta ) {
			return false;
		}
		return $this->setMeta( $row, $patch );
	}

	/** Takes an item out of the library; designs that already use it keep working. */
	public function remove( string $uuid ): bool {
		$row = $this->find( $uuid );
		if ( null === $row ) {
			return false;
		}
		return $this->assets->update(
			(int) $row['id'],
			array(
				'kind'       => self::REMOVED_KIND,
				'updated_at' => $this->assets->now(),
			)
		);
	}

	/**
	 * Installs the bundled starter pack (library/clipart). Items already in the
	 * library are left alone; items the merchant removed stay removed unless
	 * $restore is true.
	 *
	 * @return array{installed: int, restored: int, failed: int}
	 */
	public function installStarter( bool $restore = false ): array {
		$manifest   = $this->starterManifest();
		$state      = $this->starterState();
		$categories = $this->categories();
		$names      = self::starterCategoryNames();
		$counts     = array(
			'installed' => 0,
			'restored'  => 0,
			'failed'    => 0,
		);
		foreach ( $manifest['items'] as $item ) {
			$uuid = (string) ( $state['items'][ $item['id'] ] ?? '' );
			$row  = '' !== $uuid ? $this->assets->findByUuid( $uuid ) : null;
			if ( null !== $row && self::KIND === (string) $row['kind'] ) {
				continue;
			}
			if ( null !== $row && self::REMOVED_KIND === (string) $row['kind'] ) {
				if ( $restore ) {
					$this->assets->update(
						(int) $row['id'],
						array(
							'kind'       => self::KIND,
							'updated_at' => $this->assets->now(),
						)
					);
					++$counts['restored'];
				}
				continue;
			}
			$file = $this->directory . '/' . $item['file'];
			if ( ! is_readable( $file ) ) {
				++$counts['failed'];
				continue;
			}
			$slug = $item['category'];
			if ( '' !== $slug && ! isset( $categories[ $slug ] ) ) {
				if ( count( $categories ) < ClipartCategories::MAX_CATEGORIES ) {
					$categories[ $slug ] = $names[ $slug ] ?? $manifest['categories'][ $slug ];
				} else {
					$slug = '';
				}
			}
			$temp = TempFile::create( 'visuaro-clipart' );
			copy( $file, $temp );
			$result = $this->service->uploadFromPath( $temp, 'image/svg+xml', $item['name'] . '.svg', self::KIND, true );
			wp_delete_file( $temp );
			if ( $result->isFail() ) {
				++$counts['failed'];
				continue;
			}
			$new = $this->assets->findByUuid( (string) $result->value()['id'] );
			if ( null !== $new ) {
				$this->setMeta(
					$new,
					array(
						'name'     => $item['name'],
						'category' => $slug,
						'starter'  => $item['id'],
					)
				);
			}
			$state['items'][ $item['id'] ] = (string) $result->value()['id'];
			++$counts['installed'];
		}
		$this->saveCategories( $categories );
		$state['version'] = $manifest['version'];
		update_option( self::STARTER_OPTION, $state, false );
		return $counts;
	}

	/**
	 * Installs the starter pack once (and the items a newer pack adds), on the
	 * first admin request by someone who manages clipart.
	 */
	public function maybeInstallStarter(): void {
		$stored = get_option( self::STARTER_OPTION, false );
		$state  = $this->starterState();
		if ( false !== $stored && version_compare( $state['version'], $this->starterManifest()['version'], '>=' ) ) {
			return;
		}
		if ( get_transient( 'visuaro_t_clipart_install' ) ) {
			return;
		}
		set_transient( 'visuaro_t_clipart_install', 1, 5 * MINUTE_IN_SECONDS );
		try {
			$this->installStarter( false );
		} finally {
			delete_transient( 'visuaro_t_clipart_install' );
		}
	}

	/** Number of starter items in the pack. */
	public function starterCount(): int {
		return count( $this->starterManifest()['items'] );
	}

	/**
	 * @return array{version: string, categories: array<string, string>, items: list<array{id: string, name: string, category: string, file: string}>}
	 */
	public function starterManifest(): array {
		$file = $this->directory . '/manifest.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return ClipartManifest::parse( is_readable( $file ) ? (string) file_get_contents( $file ) : '' );
	}

	/** @return array{version: string, items: array<string, string>} */
	private function starterState(): array {
		$state = get_option( self::STARTER_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'version' => is_string( $state['version'] ?? null ) ? $state['version'] : '0',
			'items'   => is_array( $state['items'] ?? null ) ? array_map( 'strval', $state['items'] ) : array(),
		);
	}

	/**
	 * Translated names of the starter categories (the manifest holds the English ones).
	 *
	 * @return array<string, string>
	 */
	private static function starterCategoryNames(): array {
		return array(
			'shapes'      => __( 'Shapes', 'visuaro-product-designer-for-woocommerce' ),
			'badges'      => __( 'Badges and banners', 'visuaro-product-designer-for-woocommerce' ),
			'arrows'      => __( 'Arrows', 'visuaro-product-designer-for-woocommerce' ),
			'celebration' => __( 'Celebration', 'visuaro-product-designer-for-woocommerce' ),
			'sports'      => __( 'Sports', 'visuaro-product-designer-for-woocommerce' ),
			'nature'      => __( 'Nature', 'visuaro-product-designer-for-woocommerce' ),
		);
	}

	/**
	 * Merges keys into an asset's meta.
	 *
	 * @param array<string, mixed> $row   Asset row.
	 * @param array<string, mixed> $patch Keys to set.
	 */
	private function setMeta( array $row, array $patch ): bool {
		return $this->assets->update(
			(int) $row['id'],
			array(
				'meta'       => Json::encode( array_merge( self::meta( $row ), $patch ) ),
				'updated_at' => $this->assets->now(),
			)
		);
	}
}
