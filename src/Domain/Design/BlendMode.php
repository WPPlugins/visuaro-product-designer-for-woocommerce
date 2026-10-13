<?php
/**
 * Blend mode enum.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Design;

use Visuaro\ProductDesigner\Support\StringEnum;

defined( 'ABSPATH' ) || exit;

/**
 * Blend modes map one to one onto Canvas2D globalCompositeOperation values
 * and PDF blend mode names, so the preview and the print master agree.
 */

/**
 * Backed by strings; see StringEnum.
 *
 * @method static self Normal()
 * @method static self Multiply()
 * @method static self Screen()
 * @method static self Overlay()
 * @method static self Darken()
 * @method static self Lighten()
 * @method static self ColorDodge()
 * @method static self ColorBurn()
 * @method static self HardLight()
 * @method static self SoftLight()
 * @method static self Difference()
 * @method static self Exclusion()
 * @method static self Hue()
 * @method static self Saturation()
 * @method static self Color()
 * @method static self Luminosity()
 */
final class BlendMode extends StringEnum {

	protected const CASES = array(
		'Normal'     => 'normal',
		'Multiply'   => 'multiply',
		'Screen'     => 'screen',
		'Overlay'    => 'overlay',
		'Darken'     => 'darken',
		'Lighten'    => 'lighten',
		'ColorDodge' => 'color-dodge',
		'ColorBurn'  => 'color-burn',
		'HardLight'  => 'hard-light',
		'SoftLight'  => 'soft-light',
		'Difference' => 'difference',
		'Exclusion'  => 'exclusion',
		'Hue'        => 'hue',
		'Saturation' => 'saturation',
		'Color'      => 'color',
		'Luminosity' => 'luminosity',
	);

	/** PDF /BM name. */
	public function pdfName(): string {
		$names = array(
			'Normal'     => 'Normal',
			'Multiply'   => 'Multiply',
			'Screen'     => 'Screen',
			'Overlay'    => 'Overlay',
			'Darken'     => 'Darken',
			'Lighten'    => 'Lighten',
			'ColorDodge' => 'ColorDodge',
			'ColorBurn'  => 'ColorBurn',
			'HardLight'  => 'HardLight',
			'SoftLight'  => 'SoftLight',
			'Difference' => 'Difference',
			'Exclusion'  => 'Exclusion',
			'Hue'        => 'Hue',
			'Saturation' => 'Saturation',
			'Color'      => 'Color',
			'Luminosity' => 'Luminosity',
		);
		return $names[ $this->name ];
	}
}
