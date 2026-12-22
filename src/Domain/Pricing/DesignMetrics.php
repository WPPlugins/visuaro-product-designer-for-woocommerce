<?php
/**
 * Measurable facts about a design used by pricing and analytics.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Pricing;

use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\Transform\LayerBounds;
use Visuaro\ProductDesigner\Domain\Transform\PathData;
use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * Computed server side from the document, never sent by the client, so the
 * pricing rules can never be gamed by editing a request.
 */
final class DesignMetrics {

	/** @var array<string, int|float|string|list<string>> */
	private array $values;

	/**
	 * @param array<string, int|float|string|list<string>> $values Metrics.
	 */
	private function __construct( array $values ) {
		$this->values = $values;
	}

	public static function fromDocument( DesignDocument $document, int $quantity = 1 ): self {
		$layers  = array_values( array_filter( $document->allLayers(), static fn( array $l ): bool => 'group' !== ( $l['type'] ?? '' ) && false !== ( $l['visible'] ?? true ) ) );
		$colors  = array();
		$fonts   = array();
		$area    = 0.0;
		$chars   = 0;
		$counts  = array(
			'text'        => 0,
			'image'       => 0,
			'shape'       => 0,
			'path'        => 0,
			'qrcode'      => 0,
			'barcode'     => 0,
			'placeholder' => 0,
			'field'       => 0,
		);
		$uploads = 0;
		$images  = array();
		foreach ( $layers as $layer ) {
			$type = (string) ( $layer['type'] ?? '' );
			// Fields print as text, and a placeholder with a picture prints that picture.
			if ( 'field' === $type ) {
				$type = 'text';
				$text = (string) ( $layer['value'] ?? '' );
				$text = '' !== $text ? $text : (string) ( $layer['label'] ?? '' );
			} else {
				$text = (string) ( $layer['text'] ?? '' );
			}
			if ( 'placeholder' === $type && ! empty( $layer['assetId'] ) ) {
				$type = 'image';
			}
			if ( isset( $counts[ $type ] ) ) {
				++$counts[ $type ];
			}
			if ( 'image' === $type && 'upload' === ( $layer['source'] ?? 'upload' ) ) {
				++$uploads;
			}
			if ( 'image' === $type && is_string( $layer['assetId'] ?? null ) && '' !== $layer['assetId'] ) {
				$images[] = $layer['assetId'];
			}
			if ( 'text' === $type ) {
				$chars += mb_strlen( $text );
				$fonts[ strtolower( (string) ( $layer['fontFamily'] ?? '' ) ) ] = true;
			}
			foreach ( array( 'fill', 'stroke', 'color' ) as $key ) {
				if ( ! empty( $layer[ $key ] ) && is_string( $layer[ $key ] ) && strncmp( $layer[ $key ], '#', strlen( '#' ) ) === 0 ) {
					$colors[ strtolower( $layer[ $key ] ) ] = true;
				}
			}
			$bounds = LayerBounds::of( $layer );
			$area  += max( Units::ptToCm2( $bounds['w'], $bounds['h'] ), self::leastArea( $layer, $type, $text ) );
		}
		unset( $fonts[''] );
		return new self(
			array(
				'object_count'     => count( $layers ),
				'text_count'       => $counts['text'],
				'image_count'      => $counts['image'],
				'shape_count'      => $counts['shape'] + $counts['path'],
				'qr_count'         => $counts['qrcode'] + $counts['barcode'],
				'upload_count'     => $uploads,
				'print_areas_used' => count( $document->usedViewIds() ),
				'color_count'      => count( $colors ),
				'font_count'       => count( $fonts ),
				'char_count'       => $chars,
				'area_cm2'         => round( $area, 2 ),
				'quantity'         => max( 1, $quantity ),
				'views'            => $document->usedViewIds(),
				'colors'           => array_keys( $colors ),
				// One asset UUID per image layer, whatever the layer claims as its source (an asset placed twice is listed twice).
				'image_asset_ids'  => $images,
			)
		);
	}

	/**
	 * The least area a layer covers whatever box it claims, in cm2. Text and
	 * paths may print outside their box, so a tiny box cannot make a large
	 * print cheap. Layers made in the designer are always above this.
	 *
	 * @param array<string, mixed> $layer Layer.
	 */
	private static function leastArea( array $layer, string $type, string $text ): float {
		$scale = abs( (float) ( $layer['scaleX'] ?? 1 ) * (float) ( $layer['scaleY'] ?? 1 ) );
		$area  = 0.0;
		if ( 'text' === $type && empty( $layer['autoFit'] ) ) {
			$size = (float) ( $layer['fontSize'] ?? 0 );
			$area = 0.2 * $size * $size * mb_strlen( (string) preg_replace( '/\s+/u', '', $text ) );
		}
		if ( 'path' === $type ) {
			$box  = is_array( $layer['viewBox'] ?? null ) ? array_values( $layer['viewBox'] ) : array();
			$path = PathData::parse( (string) ( $layer['d'] ?? '' ) )->bounds();
			if ( null !== $path && 4 === count( $box ) ) {
				$drawn = ( $path[2] - $path[0] ) * (float) ( $layer['width'] ?? 0 ) / max( 0.0001, (float) $box[2] ) * ( $path[3] - $path[1] ) * (float) ( $layer['height'] ?? 0 ) / max( 0.0001, (float) $box[3] );
				$own   = (float) ( $layer['width'] ?? 0 ) * (float) ( $layer['height'] ?? 0 );
				// Curves may reach a little outside their box; only a path much larger than it counts.
				$area = $drawn > 1.5 * $own ? $drawn : 0.0;
			}
		}
		$stroke = (string) ( $layer['stroke'] ?? '' );
		if ( '' !== $stroke && 'transparent' !== $stroke ) {
			$area = max( $area, (float) ( $layer['strokeWidth'] ?? 0 ) ** 2 );
		}
		return Units::ptToCm2( $area * $scale, 1.0 );
	}

	/**
	 * @return int|float|string|null
	 */
	public function get( string $key ) {
		$value = $this->values[ $key ] ?? null;
		return is_array( $value ) ? count( $value ) : $value;
	}

	/** @return list<string> */
	public function list( string $key ): array {
		$value = $this->values[ $key ] ?? array();
		return is_array( $value ) ? $value : array();
	}

	/** @return array<string, int|float|string|list<string>> */
	public function toArray(): array {
		return $this->values;
	}

	/** @return list<string> Metric keys a rule condition may reference. */
	public static function keys(): array {
		return array( 'object_count', 'text_count', 'image_count', 'shape_count', 'qr_count', 'upload_count', 'print_areas_used', 'color_count', 'font_count', 'char_count', 'area_cm2', 'quantity' );
	}
}
