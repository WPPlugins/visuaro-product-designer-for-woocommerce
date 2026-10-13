<?php
/**
 * Print method enum.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\PrintMethod;

use Visuaro\ProductDesigner\Support\StringEnum;

defined( 'ABSPATH' ) || exit;

/**
 * Backed by strings; see StringEnum.
 *
 * @method static self Dtg()
 * @method static self Dtf()
 * @method static self Sublimation()
 * @method static self ScreenPrint()
 * @method static self Vinyl()
 * @method static self Embroidery()
 * @method static self UvPrint()
 * @method static self Laser()
 * @method static self Cnc()
 * @method static self Offset()
 * @method static self WideFormat()
 * @method static self Digital()
 */
final class PrintMethod extends StringEnum {

	protected const CASES = array(
		'Dtg'         => 'dtg',
		'Dtf'         => 'dtf',
		'Sublimation' => 'sublimation',
		'ScreenPrint' => 'screen',
		'Vinyl'       => 'vinyl',
		'Embroidery'  => 'embroidery',
		'UvPrint'     => 'uv',
		'Laser'       => 'laser',
		'Cnc'         => 'cnc',
		'Offset'      => 'offset',
		'WideFormat'  => 'wide_format',
		'Digital'     => 'digital',
	);

	/** Human readable name. */
	public function label(): string {
		$names = array(
			'Dtg'         => 'Direct to Garment (DTG)',
			'Dtf'         => 'Direct to Film (DTF)',
			'Sublimation' => 'Sublimation',
			'ScreenPrint' => 'Screen Printing',
			'Vinyl'       => 'Vinyl / HTV',
			'Embroidery'  => 'Embroidery',
			'UvPrint'     => 'UV Printing',
			'Laser'       => 'Laser Engraving',
			'Cnc'         => 'CNC / Routing',
			'Offset'      => 'Offset / Litho',
			'WideFormat'  => 'Wide Format',
			'Digital'     => 'Digital Print',
		);
		return $names[ $this->name ];
	}
}
