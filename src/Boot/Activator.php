<?php
/**
 * Activation routine.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

use Visuaro\ProductDesigner\Database\Migrations\MigrationRunner;
use Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver;
use Visuaro\ProductDesigner\Security\Policy\RoleInstaller;
use Visuaro\ProductDesigner\Security\Token\SecretStore;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables, roles, the protected upload directory and the signing secret.
 * Safe to run repeatedly: every step is idempotent. Multisite network
 * activation loops over every site.
 */
final class Activator {

	public static function activate( bool $network_wide = false ): void {
		if ( version_compare( PHP_VERSION, VISUARO_MIN_PHP, '<' ) ) {
			return;
		}
		if ( $network_wide && is_multisite() ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activateSite();
				restore_current_blog();
			}
			return;
		}
		self::activateSite();
	}

	/**
	 * Runs when a new site is added to a network where the plugin is network active.
	 */
	public static function activateNewSite( int $site_id ): void {
		if ( ! is_plugin_active_for_network( VISUARO_BASENAME ) ) {
			return;
		}
		switch_to_blog( $site_id );
		self::activateSite();
		restore_current_blog();
	}

	private static function activateSite(): void {
		( new MigrationRunner() )->migrate();
		( new RoleInstaller() )->install();
		LocalDriver::ensureDirectories();
		SecretStore::ensureSecret();

		if ( false === get_option( 'visuaro_settings', false ) ) {
			add_option( 'visuaro_settings', array(), '', false );
		}
		add_option( 'visuaro_installed_at', time(), '', false );
		update_option( 'visuaro_version', VISUARO_VERSION, false );

		if ( ! wp_next_scheduled( 'visuaro/cron/daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'visuaro/cron/daily' );
		}

		set_transient( 'visuaro_t_activation_notice', 1, HOUR_IN_SECONDS );
		// The My Account endpoint is registered on init, which has already run during
		// activation. Flush on the next request, once it is registered.
		update_option( 'visuaro_flush_rewrite_rules', 1, false );
	}
}
