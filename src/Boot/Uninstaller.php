<?php
/**
 * Uninstall routine.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

use Visuaro\ProductDesigner\Database\Schema\SchemaDefinition;
use Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver;
use Visuaro\ProductDesigner\Security\Policy\RoleInstaller;

defined( 'ABSPATH' ) || exit;

/**
 * Removes every trace of the plugin when the merchant opted in to data removal.
 * When "keep data on uninstall" is enabled nothing is touched, which is the default.
 */
final class Uninstaller {

	/**
	 * @param list<string> $extra_tables Unprefixed table names an edition adds on top of the core schema.
	 */
	public static function uninstall( array $extra_tables = array() ): void {
		if ( is_multisite() ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstallSite( $extra_tables );
				restore_current_blog();
			}
			return;
		}
		self::uninstallSite( $extra_tables );
	}

	/**
	 * @param list<string> $extra_tables Unprefixed extra table names.
	 */
	private static function uninstallSite( array $extra_tables ): void {
		$settings = get_option( 'visuaro_settings', array() );
		$remove   = is_array( $settings ) && ! empty( $settings['remove_data_on_uninstall'] );
		if ( ! $remove ) {
			return;
		}

		global $wpdb;
		$tables = SchemaDefinition::tableNames();
		foreach ( $extra_tables as $name ) {
			$tables[] = $wpdb->prefix . 'visuaro_' . sanitize_key( $name );
		}
		// Tables the other edition added (Pro's pricing rules, vendors, share links...) go too, whichever edition is removed last.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing the plugin's own tables on uninstall.
		$found = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'visuaro_' ) . '%' ) );
		$tables = array_values( array_unique( array_merge( $tables, array_map( 'strval', is_array( $found ) ? $found : array() ) ) ) );
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables on uninstall.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own options on uninstall; the cache is flushed below.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'visuaro_' ) . '%', $wpdb->esc_like( '_transient_visuaro_t_' ) . '%', $wpdb->esc_like( '_transient_timeout_visuaro_t_' ) . '%' ) );

		delete_metadata( 'user', 0, 'visuaro_upgrade_banner_dismissed', '', true );
		// Product options stored as post meta (vendor mapping, team orders, palette, fonts). Order data is kept.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removing the plugin's own product meta on uninstall.
		$wpdb->query( $wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key LIKE %s AND p.post_type IN ( 'product', 'product_variation' )", $wpdb->esc_like( '_visuaro_' ) . '%' ) );
		( new RoleInstaller() )->remove();

		// The uploads folder named after the slug, and the folder used before 1.1.0.
		$upload = wp_get_upload_dir();
		foreach ( array( LocalDriver::FOLDER, LocalDriver::LEGACY_FOLDER ) as $folder ) {
			$dir = trailingslashit( $upload['basedir'] ) . $folder;
			if ( is_dir( $dir ) ) {
				self::deleteTree( $dir );
			}
		}
		wp_cache_flush();
	}

	private static function deleteTree( string $dir ): void {
		$items = scandir( $dir );
		if ( false === $items ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				self::deleteTree( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort removal of the plugin's own folder.
		@rmdir( $dir );
	}
}
