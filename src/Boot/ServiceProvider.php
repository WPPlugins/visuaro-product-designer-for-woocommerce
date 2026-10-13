<?php
/**
 * Base class for service providers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

defined( 'ABSPATH' ) || exit;

/**
 * A provider registers bindings first (no side effects), then boots hooks.
 * Splitting the two phases means any provider may depend on any other
 * provider's bindings regardless of registration order.
 */
abstract class ServiceProvider {

	protected Container $container;
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Bind services into the container. Must not call WordPress hooks.
	 */
	public function register(): void {}

	/**
	 * Attach hooks. Runs after every provider has registered.
	 */
	public function boot(): void {}

	/**
	 * Whether this provider should load in the current request context.
	 */
	public function shouldLoad(): bool {
		return true;
	}
}
