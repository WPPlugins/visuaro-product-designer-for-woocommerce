<?php
/**
 * Storefront bindings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Frontend\AssetLoader;
use Visuaro\ProductDesigner\Frontend\Block\DesignerBlock;
use Visuaro\ProductDesigner\Frontend\EditorMount;
use Visuaro\ProductDesigner\Frontend\ShopButton;
use Visuaro\ProductDesigner\Frontend\Shortcode\DesignerShortcode;

defined( 'ABSPATH' ) || exit;

final class FrontendServiceProvider extends ServiceProvider {

	public function register(): void {
		$c = $this->container;
		$c->singleton( AssetLoader::class, static fn(): AssetLoader => new AssetLoader() );
		$c->singleton( EditorMount::class, static fn( Container $c ): EditorMount => new EditorMount( $c->get( ProductConfigService::class ), $c->get( AssetLoader::class ), $c->get( Settings::class ) ) );
		$c->singleton( DesignerShortcode::class, static fn( Container $c ): DesignerShortcode => new DesignerShortcode( $c->get( EditorMount::class ) ) );
		$c->singleton( DesignerBlock::class, static fn( Container $c ): DesignerBlock => new DesignerBlock( $c->get( EditorMount::class ) ) );
	}

	public function boot(): void {
		$c = $this->container;
		$c->get( EditorMount::class )->register();
		( new ShopButton( $c->get( ProductConfigService::class ), $c->get( ProductConfigRepository::class ), $c->get( Settings::class ), $c->get( EditorMount::class ) ) )->register();
		$c->get( DesignerShortcode::class )->register();
		$c->get( DesignerBlock::class )->register();
	}
}
