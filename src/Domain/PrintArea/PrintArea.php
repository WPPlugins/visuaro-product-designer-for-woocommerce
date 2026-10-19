<?php
/**
 * Print area value object.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\PrintArea;

use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * A printable region on one product view, described in real world units.
 * Bleed grows outward from the trim box, safe zone shrinks inward.
 */
final class PrintArea {

	/**
	 * @readonly
	 */
	public string $key;
	/**
	 * @readonly
	 */
	public string $viewId;
	/**
	 * @readonly
	 */
	public string $name;
	/**
	 * @readonly
	 */
	public float $widthMm;
	/**
	 * @readonly
	 */
	public float $heightMm;
	/**
	 * @readonly
	 */
	public float $bleedMm;
	/**
	 * @readonly
	 */
	public float $safeMm;
	/**
	 * @readonly
	 */
	public int $targetDpi;
	public string $shape = 'rect';
	/**
	 * @var list<string>
	 */
	public array $methods = array();
	/**
	 * @var array<string, mixed>
	 */
	public array $mockup = array();
	/**
	 * @var string|null
	 */
	public ?string $path = null;
	public array $params = array();
	/**
	 * @param list<string>         $methods Allowed print method slugs.
	 * @param array<string, mixed> $mockup  Placement over the mockup base image as fractions (x, y, w, h, rotation).
	 * @param string|null          $path    Optional SVG path (in mm, relative to bounds) for non rectangular areas.
	 */
	public function __construct( string $key, string $viewId, string $name, float $widthMm, float $heightMm, float $bleedMm, float $safeMm, int $targetDpi, string $shape = 'rect', array $methods = array(), array $mockup = array(), ?string $path = null, array $params = array() ) {
		$this->key       = $key;
		$this->viewId    = $viewId;
		$this->name      = $name;
		$this->widthMm   = $widthMm;
		$this->heightMm  = $heightMm;
		$this->bleedMm   = $bleedMm;
		$this->safeMm    = $safeMm;
		$this->targetDpi = $targetDpi;
		$this->shape     = $shape;
		$this->methods   = $methods;
		$this->mockup    = $mockup;
		$this->path      = $path;
		// Shape parameters kept for re-editing (kind, radius, sides, bend, points).
		$this->params = $params;
	}

	/**
	 * Build from a stored row (geometry column decoded) or a manifest entry.
	 *
	 * @param array<string, mixed> $data Row or manifest entry.
	 */
	public static function fromArray( array $data ): self {
		$geometry = $data['geometry'] ?? $data;
		if ( is_string( $geometry ) ) {
			$decoded  = json_decode( $geometry, true );
			$geometry = is_array( $decoded ) ? $decoded : array();
		}
		$bounds  = is_array( $geometry['bounds_mm'] ?? null ) ? $geometry['bounds_mm'] : array();
		$methods = $data['methods'] ?? $geometry['print_methods'] ?? array();
		if ( is_string( $methods ) ) {
			$decoded = json_decode( $methods, true );
			$methods = is_array( $decoded ) ? $decoded : array();
		}
		return new self(
			(string) ( $data['area_key'] ?? $data['id'] ?? 'main' ),
			(string) ( $data['view_id'] ?? $data['view'] ?? 'front' ),
			(string) ( $data['name'] ?? 'Print area' ),
			max( 1.0, (float) ( $bounds['w'] ?? $geometry['width_mm'] ?? 100 ) ),
			max( 1.0, (float) ( $bounds['h'] ?? $geometry['height_mm'] ?? 100 ) ),
			max( 0.0, (float) ( $data['bleed_mm'] ?? $geometry['bleed_mm'] ?? 0 ) ),
			max( 0.0, (float) ( $data['safe_mm'] ?? $geometry['safe_mm'] ?? 3 ) ),
			max( 36, (int) ( $data['target_dpi'] ?? $geometry['target_dpi'] ?? \Visuaro\ProductDesigner\Admin\Settings\Settings::defaultDpi() ) ),
			(string) ( $geometry['shape'] ?? 'rect' ),
			array_values( array_map( 'strval', is_array( $methods ) ? $methods : array() ) ),
			is_array( $geometry['mockup'] ?? null ) ? $geometry['mockup'] : array(),
			isset( $geometry['path'] ) && is_string( $geometry['path'] ) ? $geometry['path'] : null,
			is_array( $geometry['params'] ?? null ) ? $geometry['params'] : array(),
		);
	}

	public function widthPt(): float {
		return Units::mmToPt( $this->widthMm );
	}

	public function heightPt(): float {
		return Units::mmToPt( $this->heightMm );
	}

	public function bleedPt(): float {
		return Units::mmToPt( $this->bleedMm );
	}

	public function safePt(): float {
		return Units::mmToPt( $this->safeMm );
	}

	/** Pixel size of the trim box at the target DPI. */
	public function pixelWidth(): int {
		return Units::ptToPx( $this->widthPt(), (float) $this->targetDpi );
	}

	public function pixelHeight(): int {
		return Units::ptToPx( $this->heightPt(), (float) $this->targetDpi );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'key'       => $this->key,
			'viewId'    => $this->viewId,
			'name'      => $this->name,
			'widthMm'   => $this->widthMm,
			'heightMm'  => $this->heightMm,
			'widthPt'   => round( $this->widthPt(), 3 ),
			'heightPt'  => round( $this->heightPt(), 3 ),
			'bleedMm'   => $this->bleedMm,
			'safeMm'    => $this->safeMm,
			'targetDpi' => $this->targetDpi,
			'shape'     => $this->shape,
			'methods'   => $this->methods,
			'mockup'    => $this->mockup,
			'path'      => $this->path,
			'params'    => (object) $this->params,
		);
	}
}
