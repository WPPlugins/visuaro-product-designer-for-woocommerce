<?php
/**
 * Admin bindings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

use Visuaro\ProductDesigner\Admin\AdminMenu;
use Visuaro\ProductDesigner\Admin\UpgradeBanner;
use Visuaro\ProductDesigner\Admin\Screens\ClipartScreen;
use Visuaro\ProductDesigner\Admin\Screens\DashboardScreen;
use Visuaro\ProductDesigner\Admin\Screens\DocsScreen;
use Visuaro\ProductDesigner\Admin\Screens\FontManagerScreen;
use Visuaro\ProductDesigner\Admin\Screens\ProductionQueueScreen;
use Visuaro\ProductDesigner\Admin\Screens\SettingsScreen;
use Visuaro\ProductDesigner\Admin\Screens\SystemStatusScreen;
use Visuaro\ProductDesigner\Admin\Screens\TemplateLibraryScreen;
use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Frontend\AssetLoader;
use Visuaro\ProductDesigner\Integrations\WooCommerce\ProductTab;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;

defined( 'ABSPATH' ) || exit;

final class AdminServiceProvider extends ServiceProvider {

	public function shouldLoad(): bool {
		return is_admin();
	}

	public function register(): void {
		$c = $this->container;
		$c->singleton( AdminMenu::class, static fn( Container $c ): AdminMenu => new AdminMenu( $c, $c->get( AssetLoader::class ) ) );
		$c->singleton( ProductTab::class, static fn( Container $c ): ProductTab => new ProductTab( $c->get( ProductConfigRepository::class ), $c->get( TemplateRepository::class ), $c->get( AuditLogger::class ), $c->get( \Visuaro\ProductDesigner\Admin\Settings\Settings::class ) ) );
	}

	public function boot(): void {
		$c = $this->container;
		$screens = array( DashboardScreen::class, TemplateLibraryScreen::class, ClipartScreen::class, FontManagerScreen::class, ProductionQueueScreen::class, SettingsScreen::class, SystemStatusScreen::class, DocsScreen::class );
		/**
		 * Filter the Visuaro admin screens, in menu order. The first entry is
		 * the top level page.
		 *
		 * @since 1.0.0
		 * @param list<class-string<\Visuaro\ProductDesigner\Admin\Screens\AbstractScreen>> $screens Screen classes.
		 */
		$screens = (array) apply_filters( 'visuaro/admin/screens', $screens );
		$c->get( AdminMenu::class )->register( array_values( array_filter( $screens, static fn( $class ): bool => is_string( $class ) && is_subclass_of( $class, \Visuaro\ProductDesigner\Admin\Screens\AbstractScreen::class ) ) ) );
		$c->get( ProductTab::class )->register();
		( new UpgradeBanner() )->register();
		add_filter(
			'plugin_action_links_' . VISUARO_BASENAME,
			static function ( array $links ): array {
				array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=visuaro-settings' ) ) . '">' . esc_html__( 'Settings', 'visuaro-product-designer-for-woocommerce' ) . '</a>' );
				return $links;
			}
		);
		add_action( 'admin_notices', array( $this, 'welcomeNotice' ) );
		// The starter clipart pack installs once, on the first admin page load by someone who manages clipart.
		add_action(
			'admin_init',
			static function () use ( $c ): void {
				if ( wp_doing_ajax() || ! current_user_can( \Visuaro\ProductDesigner\Security\Policy\CapabilityMap::MANAGE_ASSETS ) ) {
					return;
				}
				$c->get( \Visuaro\ProductDesigner\Application\Service\ClipartLibrary::class )->maybeInstallStarter();
			},
			20
		);
	}

	/**
	 * One notice after activation, on the Plugins screen only, pointing to the
	 * getting started guide (WordPress.org guideline 11: no activation redirect).
	 */
	public function welcomeNotice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_woocommerce' ) || ! get_transient( 'visuaro_t_activation_notice' ) ) {
			return;
		}
		delete_transient( 'visuaro_t_activation_notice' );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Visuaro is active. Create a template from your product photos, then switch the designer on in a product\'s Designer tab.', 'visuaro-product-designer-for-woocommerce' ),
			esc_url( admin_url( 'admin.php?page=visuaro-docs' ) ),
			esc_html__( 'Open the getting started guide', 'visuaro-product-designer-for-woocommerce' )
		);
	}
}
