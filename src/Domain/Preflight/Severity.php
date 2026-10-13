<?php
/**
 * Preflight severity.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Preflight;

use Visuaro\ProductDesigner\Support\StringEnum;

defined( 'ABSPATH' ) || exit;

/**
 * Backed by strings; see StringEnum.
 *
 * @method static self Blocker()
 * @method static self Warning()
 * @method static self Info()
 */
final class Severity extends StringEnum {

	protected const CASES = array(
		'Blocker' => 'blocker',
		'Warning' => 'warning',
		'Info'    => 'info',
	);
}
