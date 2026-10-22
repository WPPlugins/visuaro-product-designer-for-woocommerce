<?php
/**
 * Admin menu.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin;

use Visuaro\ProductDesigner\Admin\Screens\AbstractScreen;
use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Frontend\AssetLoader;
use Visuaro\ProductDesigner\Rest\AbstractController;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Visuaro top level menu and its screens; each screen owns
 * its capability, rendering and form handling.
 */
final class AdminMenu {

	private Container $container;
	private AssetLoader $assets;
	public const SLUG = 'visuaro';

	/** @var list<AbstractScreen> */
	private array $screens = array();

	public function __construct( Container $container, AssetLoader $assets ) {
		$this->container = $container;
		$this->assets    = $assets;
	}

	/**
	 * @param list<class-string<AbstractScreen>> $classes Screens.
	 */
	public function register( array $classes ): void {
		foreach ( $classes as $class ) {
			$this->screens[] = new $class( $this->container );
		}
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'handleActions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function menu(): void {
		add_menu_page( 'Visuaro', 'Visuaro', CapabilityMap::VIEW_ORDERS, self::SLUG, array( $this->screens[0], 'render' ), 'dashicons-art', 56 );
		foreach ( $this->screens as $screen ) {
			add_submenu_page( self::SLUG, $screen->title(), $screen->menuLabel(), $screen->capability(), $screen->slug(), array( $screen, 'render' ) );
		}
	}

	public function handleActions(): void {
		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$page = sanitize_key( (string) wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		foreach ( $this->screens as $screen ) {
			if ( $screen->slug() === $page && current_user_can( $screen->capability() ) ) {
				$screen->handle();
			}
		}
	}

	public function enqueue( string $hook ): void {
		if ( strpos( $hook, 'visuaro' ) === false && ! in_array( $hook, array( 'post.php', 'post-new.php', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = get_current_screen();
			if ( null === $screen || ! in_array( $screen->post_type, array( 'product', 'shop_order' ), true ) ) {
				return;
			}
		}
		$handle = $this->assets->enqueue( 'admin' );
		if ( null === $handle ) {
			return;
		}
		$data = array(
			'restUrl'   => esc_url_raw( rest_url( AbstractController::NAMESPACE . '/' ) ),
			'restNonce' => wp_create_nonce( 'wp_rest' ),
			'pluginUrl' => VISUARO_URL,
			'defaultDpi' => \Visuaro\ProductDesigner\Admin\Settings\Settings::defaultDpi(),
			'unit'      => $this->container->get( \Visuaro\ProductDesigner\Admin\Settings\Settings::class )->unit(),
			'i18n'      => TemplateEditorStrings::strings() + array(
				'error'      => __( 'Something went wrong.', 'visuaro-product-designer-for-woocommerce' ),
				'generating' => __( 'Generating...', 'visuaro-product-designer-for-woocommerce' ),
				'genFailed'  => __( 'Print files could not be generated.', 'visuaro-product-designer-for-woocommerce' ),
				'genSlow'    => __( 'Still generating in the background. Reload this page in a minute.', 'visuaro-product-designer-for-woocommerce' ),
				'selectRows' => __( 'Select at least one row.', 'visuaro-product-designer-for-woocommerce' ),
				/* translators: 1: rows done, 2: rows selected. */
				'bulkStatus' => __( 'Generated %1$d of %2$d.', 'visuaro-product-designer-for-woocommerce' ),
				/* translators: %d: number of rows that failed. */
				'bulkFailed' => __( '%d could not be generated. Open the row for details.', 'visuaro-product-designer-for-woocommerce' ),
				'noResults'  => __( 'No matching topics.', 'visuaro-product-designer-for-woocommerce' ),
				'confirm'    => __( 'Are you sure?', 'visuaro-product-designer-for-woocommerce' ),
				'addArea'    => __( 'Add print area', 'visuaro-product-designer-for-woocommerce' ),
				'remove'     => __( 'Remove', 'visuaro-product-designer-for-woocommerce' ),
			),
		);
		/**
		 * Filters the data handed to the admin script (window.VisuaroAdmin).
		 *
		 * @param array<string, mixed> $data Script data.
		 * @param string               $hook Current admin page hook.
		 */
		$data = (array) apply_filters( 'visuaro/admin/script_data', $data, $hook );
		wp_add_inline_script( $handle, 'window.VisuaroAdmin = ' . wp_json_encode( $data ) . ';', 'before' );
	}
}
