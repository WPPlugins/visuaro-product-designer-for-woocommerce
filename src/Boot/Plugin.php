<?php
/**
 * Plugin entry point.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

use Visuaro\ProductDesigner\Boot\Providers\AdminServiceProvider;
use Visuaro\ProductDesigner\Boot\Providers\CliServiceProvider;
use Visuaro\ProductDesigner\Boot\Providers\CoreServiceProvider;
use Visuaro\ProductDesigner\Boot\Providers\FrontendServiceProvider;
use Visuaro\ProductDesigner\Boot\Providers\IntegrationServiceProvider;
use Visuaro\ProductDesigner\Boot\Providers\RenderServiceProvider;
use Visuaro\ProductDesigner\Boot\Providers\RestServiceProvider;
use Visuaro\ProductDesigner\Boot\Providers\SecurityServiceProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the service providers and owns the container.
 *
 * Boot is deferred to `plugins_loaded` so WooCommerce is guaranteed to be
 * present before any provider touches it.
 */
final class Plugin {

	private string $file;
	private static ?Plugin $instance = null;

	private Container $container;

	/** @var list<ServiceProvider> */
	private array $providers = array();

	private bool $booted = false;

	/** @var list<class-string<ServiceProvider>> */
	private const PROVIDERS = array(
		CoreServiceProvider::class,
		SecurityServiceProvider::class,
		RenderServiceProvider::class,
		RestServiceProvider::class,
		IntegrationServiceProvider::class,
		FrontendServiceProvider::class,
		AdminServiceProvider::class,
		CliServiceProvider::class,
	);

	private function __construct( string $file ) {
		$this->file      = $file;
		$this->container = new Container();
		$this->container->instance( self::class, $this );
		$this->container->instance( Container::class, $this->container );
	}

	/**
	 * Called once from the bootstrap file.
	 */
	public static function boot( string $file ): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self( $file );
			self::$instance->registerLifecycleHooks();
		}
		return self::$instance;
	}

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			throw new \RuntimeException( 'Visuaro has not been booted.' );
		}
		return self::$instance;
	}

	public function container(): Container {
		return $this->container;
	}

	public function file(): string {
		return $this->file;
	}

	private function registerLifecycleHooks(): void {
		register_activation_hook( $this->file, array( Activator::class, 'activate' ) );
		register_deactivation_hook( $this->file, array( Deactivator::class, 'deactivate' ) );

		add_action( 'before_woocommerce_init', array( $this, 'declareWooCommerceCompatibility' ) );
		add_action( 'plugins_loaded', array( $this, 'load' ), 20 );
	}

	/**
	 * Declares HPOS and cart/checkout blocks compatibility with WooCommerce.
	 */
	public function declareWooCommerceCompatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $this->file, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $this->file, true );
		}
	}


	/**
	 * Runs requirement checks, then registers and boots every provider.
	 */
	public function load(): void {
		if ( $this->booted ) {
			return;
		}
		$errors = ( new Requirements() )->check();
		if ( array() !== $errors ) {
			add_action(
				'admin_notices',
				static function () use ( $errors ): void {
					echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Visuaro Product Designer is inactive:', 'visuaro-product-designer-for-woocommerce' ) . '</strong></p><ul>';
					foreach ( $errors as $error ) {
						echo '<li>' . esc_html( $error ) . '</li>';
					}
					echo '</ul></div>';
				}
			);
			return;
		}

		/**
		 * Filter the service providers, so an add-on can register its own.
		 *
		 * @since 1.0.0
		 * @param list<class-string<ServiceProvider>> $providers Provider classes, in load order.
		 */
		$classes = (array) apply_filters( 'visuaro/boot/providers', self::PROVIDERS );
		foreach ( $classes as $class ) {
			if ( ! is_string( $class ) || ! is_subclass_of( $class, ServiceProvider::class ) ) {
				continue;
			}
			$provider = new $class( $this->container );
			if ( ! $provider->shouldLoad() ) {
				continue;
			}
			$provider->register();
			$this->providers[] = $provider;
		}

		/**
		 * Fires after all services are registered but before hooks are attached.
		 * Use it to swap infrastructure bindings (storage, queue, renderer, AI provider).
		 *
		 * @since 1.0.0
		 * @param Container $container The plugin container.
		 */
		do_action( 'visuaro/boot/register', $this->container );

		foreach ( $this->providers as $provider ) {
			$provider->boot();
		}
		$this->booted = true;

		/**
		 * Fires once the plugin is fully booted.
		 *
		 * @since 1.0.0
		 * @param Plugin $plugin The plugin instance.
		 */
		do_action( 'visuaro/boot/ready', $this );
	}
}
