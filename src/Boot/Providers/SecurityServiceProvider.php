<?php
/**
 * Security bindings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot\Providers;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Boot\ServiceProvider;
use Visuaro\ProductDesigner\Rest\AbstractController;
use Visuaro\ProductDesigner\Security\Policy\IpMatcher;
use Visuaro\ProductDesigner\Security\RateLimiter\RateLimiter;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class SecurityServiceProvider extends ServiceProvider {

	public function register(): void {
		$this->container->singleton( RateLimiter::class, static fn(): RateLimiter => new RateLimiter() );
	}

	public function boot(): void {
		add_action( 'admin_init', array( $this, 'enforceAdminAllowlist' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'enforceRestAllowlist' ), 5, 3 );
	}

	/**
	 * Optional IP allowlist for Visuaro admin screens.
	 */
	public function enforceAdminAllowlist(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( strncmp( $page, 'visuaro', strlen( 'visuaro' ) ) !== 0 || $this->allowed() ) {
			return;
		}
		wp_die( esc_html__( 'Visuaro admin is restricted to allowlisted IP addresses.', 'visuaro-product-designer-for-woocommerce' ), 403 );
	}

	/**
	 * The same allowlist for the Visuaro REST routes that need a staff
	 * capability (production queue, templates, clipart, products, analytics).
	 * Storefront editor routes stay open to shoppers.
	 *
	 * @param mixed                $response Response so far.
	 * @param array<string, mixed> $handler  Route handler.
	 * @param \WP_REST_Request     $request  Request.
	 * @return mixed
	 */
	public function enforceRestAllowlist( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return $response;
		}
		$route = (string) $request->get_route();
		if ( strncmp( $route, '/' . AbstractController::NAMESPACE . '/', strlen( '/' . AbstractController::NAMESPACE . '/' ) ) !== 0 ) {
			return $response;
		}
		$permission = is_array( $handler ) ? ( $handler['permission_callback'] ?? null ) : null;
		if ( ! is_array( $permission ) || ! isset( $permission[0], $permission[1] ) || ! $permission[0] instanceof AbstractController || strncmp( (string) $permission[1], 'can', 3 ) !== 0 ) {
			return $response;
		}
		if ( $this->allowed() ) {
			return $response;
		}
		return new WP_Error( 'visuaro_ip_restricted', __( 'Visuaro admin is restricted to allowlisted IP addresses.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 403 ) );
	}

	private function allowed(): bool {
		$list = trim( $this->container->get( Settings::class )->string( 'admin_ip_allowlist' ) );
		if ( '' === $list ) {
			return true;
		}
		return IpMatcher::inList( RateLimiter::clientIp(), $list );
	}
}
