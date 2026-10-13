<?php
/**
 * The single global accessor for the plugin container.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner;

use Visuaro\ProductDesigner\Boot\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Resolve the running plugin instance.
 *
 * Third party code should use this to reach services instead of instantiating
 * classes directly, so swapped implementations (storage, queue, renderer) are honoured.
 */
function visuaro(): Plugin {
	return Plugin::instance();
}
