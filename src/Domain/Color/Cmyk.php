<?php
/**
 * CMYK color value object, components 0..1.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Color;

defined( 'ABSPATH' ) || exit;

final class Cmyk {

	/**
	 * @readonly
	 */
	public float $c;
	/**
	 * @readonly
	 */
	public float $m;
	/**
	 * @readonly
	 */
	public float $y;
	/**
	 * @readonly
	 */
	public float $k;
	public function __construct( float $c, float $m, float $y, float $k ) {
		$this->c = $c;
		$this->m = $m;
		$this->y = $y;
		$this->k = $k;
	}

	/** Total area coverage in percent (0 to 400). */
	public function totalInk(): float {
		return ( $this->c + $this->m + $this->y + $this->k ) * 100;
	}

	/**
	 * Scale ink so total coverage does not exceed the limit, preserving hue.
	 */
	public function clampToTac( float $limit ): self {
		$total = $this->totalInk();
		if ( $total <= $limit || $total <= 0 ) {
			return $this;
		}
		$factor = $limit / $total;
		return new self( $this->c * $factor, $this->m * $factor, $this->y * $factor, $this->k * $factor );
	}

	/** PDF operator arguments. */
	public function toPdf(): string {
		return sprintf( '%.4F %.4F %.4F %.4F', $this->c, $this->m, $this->y, $this->k );
	}

	public function toRgb(): Rgb {
		return new Rgb(
			(int) round( 255 * ( 1 - $this->c ) * ( 1 - $this->k ) ),
			(int) round( 255 * ( 1 - $this->m ) * ( 1 - $this->k ) ),
			(int) round( 255 * ( 1 - $this->y ) * ( 1 - $this->k ) ),
		);
	}
}
