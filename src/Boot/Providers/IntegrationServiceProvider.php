<?php
/**
 * WooCommerce and third party integrations.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\DesignService;
use Visuaro\ProductDesigner\Application\Service\PreflightService;
use Visuaro\ProductDesigner\Application\Service\PricingService;
use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Infrastructure\Queue\Queue;
use Visuaro\ProductDesigner\Integrations\WooCommerce\Cart\CartIntegration;
use Visuaro\ProductDesigner\Integrations\WooCommerce\GuestClaim;
use Visuaro\ProductDesigner\Integrations\WooCommerce\MyAccount\SavedDesignsEndpoint;
use Visuaro\ProductDesigner\Integrations\WooCommerce\Order\OrderIntegration;
use Visuaro\ProductDesigner\Security\Policy\DesignPolicy;
use Visuaro\ProductDesigner\Security\Policy\GuestIdentity;

defined( 'ABSPATH' ) || exit;

final class IntegrationServiceProvider extends ServiceProvider {

	public function register(): void {
		$c = $this->container;
		$c->singleton( CartIntegration::class, static fn( Container $c ): CartIntegration => new CartIntegration( $c->get( DesignRepository::class ), $c->get( DesignService::class ), $c->get( DesignPolicy::class ), $c->get( PricingService::class ), $c->get( PreflightService::class ), $c->get( ProductConfigService::class ), $c->get( AnalyticsService::class ), $c->get( Settings::class ) ) );
		$c->singleton( OrderIntegration::class, static fn( Container $c ): OrderIntegration => new OrderIntegration( $c->get( OrderDesignRepository::class ), $c->get( DesignRepository::class ), $c->get( PrintFileService::class ), $c->get( Queue::class ), $c->get( Settings::class ), $c->get( AnalyticsService::class ) ) );
		$c->singleton( SavedDesignsEndpoint::class, static fn( Container $c ): SavedDesignsEndpoint => new SavedDesignsEndpoint( $c->get( DesignService::class ) ) );
		$c->singleton( GuestClaim::class, static fn( Container $c ): GuestClaim => new GuestClaim( $c->get( DesignRepository::class ), $c->get( AssetRepository::class ), $c->get( GuestIdentity::class ) ) );
	}

	public function boot(): void {
		$c = $this->container;
		$c->get( CartIntegration::class )->register();
		( new \Visuaro\ProductDesigner\Integrations\WooCommerce\Cart\PriceBridges( $c->get( CartIntegration::class ) ) )->register();
		$c->get( OrderIntegration::class )->register();
		$c->get( SavedDesignsEndpoint::class )->register();
		$c->get( GuestClaim::class )->register();
		( new \Visuaro\ProductDesigner\Integrations\Caching\CacheBridges( $c->get( Settings::class ) ) )->register();
		( new \Visuaro\ProductDesigner\Integrations\Multilingual\MultilingualBridge( $c->get( Settings::class ), $c->get( \Visuaro\ProductDesigner\Database\Repositories\TemplateRepository::class ), $c->get( \Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository::class ) ) )->register();
		( new \Visuaro\ProductDesigner\Integrations\PageBuilders\PageBuilderBridge( $c->get( \Visuaro\ProductDesigner\Frontend\EditorMount::class ) ) )->register();
	}
}
