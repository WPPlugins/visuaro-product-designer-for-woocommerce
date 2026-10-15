<?php
/**
 * CIE Lab value object.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Color;

defined( 'ABSPATH' ) || exit;

final class Lab {

	/**
	 * @readonly
	 */
	public float $l;
	/**
	 * @readonly
	 */
	public float $a;
	/**
	 * @readonly
	 */
	public float $b;
	public function __construct( float $l, float $a, float $b ) {
		$this->l = $l;
		$this->a = $a;
		$this->b = $b;
	}
}
