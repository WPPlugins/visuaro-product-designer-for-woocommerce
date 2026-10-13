<?php
/**
 * Design lifecycle status.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Design;

use Visuaro\ProductDesigner\Support\StringEnum;

defined( 'ABSPATH' ) || exit;

/**
 * Backed by strings; see StringEnum.
 *
 * @method static self Draft()
 * @method static self Saved()
 * @method static self InCart()
 * @method static self Ordered()
 * @method static self Abandoned()
 */
final class DesignStatus extends StringEnum {

	protected const CASES = array(
		'Draft'     => 'draft',
		'Saved'     => 'saved',
		'InCart'    => 'in_cart',
		'Ordered'   => 'ordered',
		'Abandoned' => 'abandoned',
	);
}
