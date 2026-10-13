<?php
/**
 * Layer type enum.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Design;

use Visuaro\ProductDesigner\Support\StringEnum;

defined( 'ABSPATH' ) || exit;

/**
 * Every layer type the document format understands. The editor, the
 * validator and the renderers switch exhaustively over these values.
 */

/**
 * Backed by strings; see StringEnum.
 *
 * @method static self Text()
 * @method static self Image()
 * @method static self Shape()
 * @method static self Path()
 * @method static self Group()
 * @method static self QrCode()
 * @method static self Barcode()
 * @method static self Placeholder()
 * @method static self Field()
 */
final class LayerType extends StringEnum {

	protected const CASES = array(
		'Text'        => 'text',
		'Image'       => 'image',
		'Shape'       => 'shape',
		'Path'        => 'path',
		'Group'       => 'group',
		'QrCode'      => 'qrcode',
		'Barcode'     => 'barcode',
		'Placeholder' => 'placeholder',
		'Field'       => 'field',
	);
}
