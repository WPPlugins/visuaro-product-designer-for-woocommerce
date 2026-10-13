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
use Visuaro\ProductDesigner\Security\RateLimiter\RateLimiter;

defined( 'ABSPATH' ) || exit;

final class SecurityServiceProvider extends ServiceProvider {

	public function register(): void {
		$this->container->singleton( RateLimiter::class, static fn(): RateLimiter => new RateLimiter() );
	}

	public function boot(): void {
		add_action( 'admin_init', array( $this, 'enforceAdminAllowlist' ) );
		add_filter(
			'upload_mimes',
			static function ( array $mimes ): array {
				unset( $mimes['svg'], $mimes['svgz'] );
				return $mimes;
			},
			5
		);
	}

	/**
	 * Optional IP allowlist for Visuaro admin screens.
	 */
	public function enforceAdminAllowlist(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( strncmp( $page, 'visuaro', strlen( 'visuaro' ) ) !== 0 ) {
			return;
		}
		$list = trim( $this->container->get( Settings::class )->string( 'admin_ip_allowlist' ) );
		if ( '' === $list ) {
			return;
		}
		$ip = RateLimiter::clientIp();
		foreach ( array_map( 'trim', explode( ',', $list ) ) as $entry ) {
			if ( '' === $entry ) {
				continue;
			}
			if ( strpos( $entry, '/' ) !== false ) {
				list( $network, $bits ) = explode( '/', $entry, 2 );
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && filter_var( $network, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
					$mask = -1 << ( 32 - (int) $bits );
					if ( ( ip2long( $ip ) & $mask ) === ( ip2long( $network ) & $mask ) ) {
						return;
					}
				}
			} elseif ( hash_equals( $entry, $ip ) ) {
				return;
			}
		}
		wp_die( esc_html__( 'Visuaro admin is restricted to allowlisted IP addresses.', 'visuaro-product-designer-for-woocommerce' ), 403 );
	}
}
