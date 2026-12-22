<?php
/**
 * Where the pictures of a design come from.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

/**
 * The designer labels every picture as an upload, clipart or generated image,
 * and prices and product rules depend on that label. A request can claim
 * anything, so the label is replaced with what the stored file really is.
 */
final class ImageSources {

	private AssetRepository $assets;

	/** @var array<string, string> Kind by asset, for the current request. */
	private array $kinds = array();

	public function __construct( AssetRepository $assets ) {
		$this->assets = $assets;
	}

	public function trusted( DesignDocument $document ): DesignDocument {
		$ids = array();
		foreach ( $document->allLayers() as $layer ) {
			$id = strtolower( (string) ( $layer['assetId'] ?? '' ) );
			if ( '' !== $id && ! isset( $this->kinds[ $id ] ) ) {
				$ids[ $id ] = true;
			}
		}
		foreach ( array_chunk( array_map( 'strval', array_keys( $ids ) ), 200 ) as $chunk ) {
			foreach ( $this->assets->findManyByUuid( $chunk ) as $uuid => $row ) {
				$this->kinds[ strtolower( (string) $uuid ) ] = '' !== self::clipartOf( $row ) ? ClipartLibrary::KIND : (string) $row['kind'];
			}
		}
		return new DesignDocument( self::apply( $document->toArray(), $this->kinds ) );
	}

	/**
	 * The clipart item a picture is, or was made from with an image tool. Empty for other pictures.
	 *
	 * @param array<string, mixed> $row Asset row.
	 */
	public static function clipartOf( array $row ): string {
		if ( in_array( (string) $row['kind'], array( ClipartLibrary::KIND, ClipartLibrary::REMOVED_KIND ), true ) ) {
			return strtolower( (string) $row['uuid'] );
		}
		$from = Json::decode( (string) ( $row['meta'] ?? '' ) )['clipart'] ?? '';
		return is_string( $from ) ? strtolower( $from ) : '';
	}

	/**
	 * @param array<string, mixed>  $data  Document.
	 * @param array<string, string> $kinds Stored kind by lowercase asset id.
	 * @return array<string, mixed>
	 */
	public static function apply( array $data, array $kinds ): array {
		foreach ( (array) ( $data['views'] ?? array() ) as $index => $view ) {
			if ( is_array( $view ) && is_array( $view['layers'] ?? null ) ) {
				$data['views'][ $index ]['layers'] = self::layers( $view['layers'], $kinds );
			}
		}
		return $data;
	}

	/**
	 * @param array<int, mixed>     $layers Layers.
	 * @param array<string, string> $kinds  Stored kind by lowercase asset id.
	 * @return array<int, mixed>
	 */
	private static function layers( array $layers, array $kinds ): array {
		foreach ( $layers as $index => $layer ) {
			if ( ! is_array( $layer ) ) {
				continue;
			}
			if ( is_array( $layer['children'] ?? null ) ) {
				$layers[ $index ]['children'] = self::layers( $layer['children'], $kinds );
			}
			if ( in_array( $layer['type'] ?? '', array( 'image', 'placeholder' ), true ) ) {
				$kind = $kinds[ strtolower( (string) ( $layer['assetId'] ?? '' ) ) ] ?? '';
				if ( ClipartLibrary::KIND === $kind || ClipartLibrary::REMOVED_KIND === $kind ) {
					$kind = 'clipart';
				}
				$layers[ $index ]['source'] = in_array( $kind, array( 'clipart', 'ai' ), true ) ? $kind : 'upload';
			}
		}
		return $layers;
	}
}
