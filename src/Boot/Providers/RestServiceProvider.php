<?php
/**
 * REST bindings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Rest\RouteRegistrar;

defined( 'ABSPATH' ) || exit;

final class RestServiceProvider extends ServiceProvider {

	public function boot(): void {
		$container = $this->container;
		add_action( 'rest_api_init', static fn() => ( new RouteRegistrar( $container ) )->register() );
	}
}
