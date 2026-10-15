<?php
/**
 * Print method constraints.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\PrintMethod;

defined( 'ABSPATH' ) || exit;

/**
 * Constraint set that drives preflight rules and export behaviour for one
 * method. Merchants override any value through the visuaro/print_method/profile filter.
 */
final class PrintMethodProfile {

	/**
	 * @readonly
	 */
	public PrintMethod $method;
	/**
	 * @readonly
	 */
	public int $minDpi;
	/**
	 * @readonly
	 */
	public float $minTextPt;
	/**
	 * @readonly
	 */
	public float $minStrokePt;
	/**
	 * @readonly
	 */
	public ?int $maxColors;
	/**
	 * @readonly
	 */
	public bool $allowGradients;
	/**
	 * @readonly
	 */
	public bool $allowRaster;
	/**
	 * @readonly
	 */
	public bool $needsUnderbase;
	/**
	 * @readonly
	 */
	public bool $mirrorExport;
	/**
	 * @readonly
	 */
	public bool $vectorOnly;
	/**
	 * @readonly
	 */
	public ?int $maxStitches;
	/**
	 * @readonly
	 */
	public int $tacLimit;
	/**
	 * @readonly
	 */
	public string $preferredFormat;
	public function __construct( PrintMethod $method, int $minDpi, float $minTextPt, float $minStrokePt, ?int $maxColors, bool $allowGradients, bool $allowRaster, bool $needsUnderbase, bool $mirrorExport, bool $vectorOnly, ?int $maxStitches, int $tacLimit, string $preferredFormat ) {
		$this->method          = $method;
		$this->minDpi          = $minDpi;
		$this->minTextPt       = $minTextPt;
		$this->minStrokePt     = $minStrokePt;
		$this->maxColors       = $maxColors;
		$this->allowGradients  = $allowGradients;
		$this->allowRaster     = $allowRaster;
		$this->needsUnderbase  = $needsUnderbase;
		$this->mirrorExport    = $mirrorExport;
		$this->vectorOnly      = $vectorOnly;
		$this->maxStitches     = $maxStitches;
		$this->tacLimit        = $tacLimit;
		$this->preferredFormat = $preferredFormat;
	}

	public static function for( PrintMethod $method ): self {
		switch ( $method ) {
			case PrintMethod::Dtg():
				return new self( $method, 150, 6.0, 0.5, null, true, true, true, false, false, null, 300, 'png' );
			case PrintMethod::Dtf():
				return new self( $method, 150, 6.0, 0.75, null, true, true, true, true, false, null, 300, 'png' );
			case PrintMethod::Sublimation():
				return new self( $method, 150, 5.0, 0.3, null, true, true, false, true, false, null, 400, 'png' );
			case PrintMethod::ScreenPrint():
				return new self( $method, 150, 8.0, 1.0, 6, false, false, false, false, false, null, 300, 'pdf' );
			case PrintMethod::Vinyl():
				return new self( $method, 0, 12.0, 2.0, 3, false, false, false, true, true, null, 100, 'svg' );
			case PrintMethod::Embroidery():
				return new self( $method, 0, 18.0, 2.0, 12, false, false, false, false, true, 20000, 100, 'svg' );
			case PrintMethod::UvPrint():
				return new self( $method, 300, 4.0, 0.25, null, true, true, true, false, false, null, 320, 'pdf' );
			case PrintMethod::Laser():
				return new self( $method, 0, 8.0, 0.5, 1, false, true, false, false, false, null, 100, 'svg' );
			case PrintMethod::Cnc():
				return new self( $method, 0, 20.0, 3.0, 1, false, false, false, false, true, null, 100, 'svg' );
			case PrintMethod::Offset():
				return new self( $method, 300, 4.0, 0.25, null, true, true, false, false, false, null, 300, 'pdf' );
			case PrintMethod::WideFormat():
				return new self( $method, 100, 12.0, 1.0, null, true, true, false, false, false, null, 280, 'pdf' );
			case PrintMethod::Digital():
				return new self( $method, 300, 4.0, 0.25, null, true, true, false, false, false, null, 300, 'pdf' );
			default:
				return new self( $method, 150, 6.0, 0.5, null, true, true, true, false, false, null, 300, 'png' );
		}
	}

	/** @return array<string, mixed> */
	public function toArray(): array {
		return array(
			'method'          => $this->method->value,
			'label'           => $this->method->label(),
			'minDpi'          => $this->minDpi,
			'minTextPt'       => $this->minTextPt,
			'minStrokePt'     => $this->minStrokePt,
			'maxColors'       => $this->maxColors,
			'allowGradients'  => $this->allowGradients,
			'allowRaster'     => $this->allowRaster,
			'needsUnderbase'  => $this->needsUnderbase,
			'mirrorExport'    => $this->mirrorExport,
			'vectorOnly'      => $this->vectorOnly,
			'maxStitches'     => $this->maxStitches,
			'tacLimit'        => $this->tacLimit,
			'preferredFormat' => $this->preferredFormat,
		);
	}
}
