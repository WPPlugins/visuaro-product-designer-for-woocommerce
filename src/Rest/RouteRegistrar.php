<?php
/**
 * Registers REST controllers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest;

use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Rest\Controllers\AdminController;
use Visuaro\ProductDesigner\Rest\Controllers\TemplateController;
use Visuaro\ProductDesigner\Rest\Controllers\AssetController;
use Visuaro\ProductDesigner\Rest\Controllers\ConfigController;
use Visuaro\ProductDesigner\Rest\Controllers\DesignController;
use Visuaro\ProductDesigner\Rest\Controllers\QuoteController;

defined( 'ABSPATH' ) || exit;

final class RouteRegistrar {

	private Container $container;
	/** @var list<class-string<AbstractController>> */
	private const CONTROLLERS = array(
		ConfigController::class,
		DesignController::class,
		AssetController::class,
		QuoteController::class,
		AdminController::class,
		TemplateController::class,
	);

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	public function register(): void {
		$controllers = self::CONTROLLERS;
		/**
		 * Filter the REST controllers, so add-ons can register more routes under visuaro/v1.
		 *
		 * @since 1.0.0
		 * @param list<class-string<AbstractController>> $controllers Controller classes.
		 */
		$controllers = (array) apply_filters( 'visuaro/rest/controllers', $controllers );
		foreach ( $controllers as $class ) {
			if ( is_string( $class ) && is_subclass_of( $class, AbstractController::class ) ) {
				( new $class( $this->container ) )->registerRoutes();
			}
		}
	}
}
