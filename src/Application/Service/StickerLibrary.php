<?php
/**
 * Bundled vector sticker library.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Support\Result;
use Visuaro\ProductDesigner\Support\TempFile;

defined( 'ABSPATH' ) || exit;

/**
 * Stickers are flat vector SVGs shipped in assets/stickers, so they print
 * sharp in PDF, SVG and PNG files (emoji fonts are bitmaps or missing on the
 * server). Each sticker becomes one shared clipart asset the first time
 * anyone uses it. Designs made with the old emoji stickers (a text layer
 * holding only an emoji) are upgraded to the matching vector sticker when
 * print files are rendered.
 */
final class StickerLibrary {

	private AssetService $assets;
	private AssetRepository $repository;
	private string $directory = '';
	private const OPTION      = 'visuaro_sticker_assets';

	/** @var list<array{id: string, name: string, group: string, emoji: list<string>}>|null */
	private ?array $manifest = null;

	public function __construct( AssetService $assets, AssetRepository $repository, string $directory = '' ) {
		$this->assets     = $assets;
		$this->repository = $repository;
		$this->directory  = $directory;
		$this->directory  = '' !== $directory ? rtrim( $directory, '/' ) : VISUARO_PATH . 'assets/stickers';
	}

	/** @return list<array{id: string, name: string, group: string, emoji: list<string>}> */
	public function manifest(): array {
		if ( null === $this->manifest ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$raw            = is_readable( $this->directory . '/manifest.json' ) ? (string) file_get_contents( $this->directory . '/manifest.json' ) : '';
			$decoded        = json_decode( $raw, true );
			$this->manifest = is_array( $decoded ) ? array_values( array_filter( $decoded, static fn( $s ): bool => is_array( $s ) && is_string( $s['id'] ?? null ) && 1 === preg_match( '/^[a-z0-9-]{1,40}$/', $s['id'] ) ) ) : array();
		}
		return $this->manifest;
	}

	/**
	 * Asset UUIDs of the stickers registered so far (kept out of the clipart library lists).
	 *
	 * @return list<string>
	 */
	public static function assetIds(): array {
		return array_values( array_filter( array_map( 'strval', (array) get_option( self::OPTION, array() ) ) ) );
	}

	/** @return array{id: string, name: string, group: string, emoji: list<string>}|null */
	public function find( string $id ): ?array {
		foreach ( $this->manifest() as $sticker ) {
			if ( $sticker['id'] === $id ) {
				return $sticker;
			}
		}
		return null;
	}

	/** The sticker whose emoji is exactly this text (variation selectors and spaces ignored). */
	public function forEmoji( string $text ): ?array {
		$needle = self::normalize( $text );
		if ( '' === $needle ) {
			return null;
		}
		foreach ( $this->manifest() as $sticker ) {
			foreach ( (array) ( $sticker['emoji'] ?? array() ) as $emoji ) {
				if ( self::normalize( (string) $emoji ) === $needle ) {
					return $sticker;
				}
			}
		}
		return null;
	}

	public function path( string $id ): ?string {
		$file = $this->directory . '/' . $id . '.svg';
		return null !== $this->find( $id ) && is_readable( $file ) ? $file : null;
	}

	/**
	 * The shared asset for a sticker, created on first use.
	 *
	 * @return Result<array<string, mixed>> Asset payload for the editor.
	 */
	public function register( string $id ): Result {
		$sticker = $this->find( $id );
		$file    = $this->path( $id );
		if ( null === $sticker || null === $file ) {
			return Result::fail( 'not_found', __( 'Sticker not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$map  = (array) get_option( self::OPTION, array() );
		$uuid = (string) ( $map[ $id ] ?? '' );
		if ( '' !== $uuid ) {
			$row = $this->repository->findByUuid( $uuid );
			if ( null !== $row && empty( $row['deleted_at'] ) ) {
				return Result::ok( $this->assets->present( $row ) );
			}
		}
		$temp = TempFile::create( 'visuaro-sticker' );
		copy( $file, $temp );
		$result = $this->assets->uploadFromPath( $temp, 'image/svg+xml', $sticker['name'] . '.svg', 'clipart', true );
		wp_delete_file( $temp );
		if ( $result->isOk() ) {
			$map[ $id ] = (string) $result->value()['id'];
			update_option( self::OPTION, $map, false );
		}
		return $result;
	}

	/** Replaces old emoji sticker text layers with their vector sticker so every print file shows them. */
	public function upgradeDocument( DesignDocument $document ): DesignDocument {
		$data    = $document->toArray();
		$changed = false;
		foreach ( $data['views'] ?? array() as $key => $view ) {
			if ( is_array( $view ) && is_array( $view['layers'] ?? null ) ) {
				$data['views'][ $key ]['layers'] = $this->upgradeLayers( $view['layers'], $changed );
			}
		}
		return $changed ? new DesignDocument( $data ) : $document;
	}

	/**
	 * @param list<array<string, mixed>> $layers Layers.
	 * @return list<array<string, mixed>>
	 */
	private function upgradeLayers( array $layers, bool &$changed ): array {
		foreach ( $layers as $index => $layer ) {
			if ( 'group' === ( $layer['type'] ?? '' ) && is_array( $layer['children'] ?? null ) ) {
				$layers[ $index ]['children'] = $this->upgradeLayers( $layer['children'], $changed );
				continue;
			}
			$sticker = 'text' === ( $layer['type'] ?? '' ) ? $this->forEmoji( (string) ( $layer['text'] ?? '' ) ) : null;
			if ( null === $sticker ) {
				continue;
			}
			$asset = $this->register( $sticker['id'] );
			if ( $asset->isFail() ) {
				continue;
			}
			$layers[ $index ] = self::asImage( $layer, (string) $asset->value()['id'], $sticker['name'] );
			$changed          = true;
		}
		return $layers;
	}

	/**
	 * An image layer covering the glyph of an emoji text layer: one em square centred on its first line.
	 *
	 * @param array<string, mixed> $layer Text layer.
	 * @return array<string, mixed>
	 */
	public static function asImage( array $layer, string $asset_id, string $name ): array {
		$size = (float) ( $layer['fontSize'] ?? 48 );
		$line = $size * (float) ( $layer['lineHeight'] ?? 1.2 );
		$cx   = (float) ( $layer['x'] ?? 0 ) + (float) ( $layer['width'] ?? $size ) / 2;
		$cy   = (float) ( $layer['y'] ?? 0 ) + min( (float) ( $layer['height'] ?? $line ), $line ) / 2;
		$keep = array_intersect_key( $layer, array_flip( array( 'id', 'rotation', 'scaleX', 'scaleY', 'opacity', 'blendMode', 'visible', 'locked', 'editable', 'removable', 'flipX', 'flipY', 'shadow' ) ) );
		return array_merge(
			$keep,
			array(
				'type'    => 'image',
				'name'    => 'Sticker ' . $name,
				'assetId' => $asset_id,
				'source'  => 'clipart',
				'x'       => $cx - $size / 2,
				'y'       => $cy - $size / 2,
				'width'   => $size,
				'height'  => $size,
				'crop'    => array(
					'x' => 0,
					'y' => 0,
					'w' => 1,
					'h' => 1,
				),
				'filters' => array(),
			)
		);
	}

	private static function normalize( string $text ): string {
		return trim( str_replace( array( "\u{FE0F}", "\u{FE0E}", "\u{200D}" ), '', $text ) );
	}
}
