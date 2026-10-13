<?php
/**
 * WP-CLI bindings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Cli\Commands\VisuaroCommand;

defined( 'ABSPATH' ) || exit;

final class CliServiceProvider extends ServiceProvider {

	public function shouldLoad(): bool {
		return defined( 'WP_CLI' ) && WP_CLI;
	}

	public function boot(): void {
		\WP_CLI::add_command( 'visuaro', new VisuaroCommand( $this->container ) );
	}
}
