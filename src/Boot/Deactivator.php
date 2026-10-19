<?php
/**
 * Deactivation routine.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

defined( 'ABSPATH' ) || exit;

/**
 * Deactivation never deletes data. It only removes scheduled events so the
 * site is left with zero orphaned cron entries. While the other edition
 * (free or Pro) stays active it keeps using them, so nothing is removed.
 */
final class Deactivator {

	private const EDITIONS = array(
		'visuaro-product-designer-for-woocommerce/visuaro-product-designer-for-woocommerce.php',
		'visuaro-product-designer-for-woocommerce-pro/visuaro-product-designer-for-woocommerce-pro.php',
	);

	/**
	 * @param bool $network_wide Network deactivation: every site is cleaned up.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivateSite();
				restore_current_blog();
			}
			return;
		}
		self::deactivateSite();
	}

	private static function deactivateSite(): void {
		if ( ! self::otherEditionActive() ) {
			self::clearCron();
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( '', array(), 'visuaro' );
			}
		}
		flush_rewrite_rules();
	}

	private static function otherEditionActive(): bool {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$self = plugin_basename( defined( 'VISUARO_FILE' ) ? (string) VISUARO_FILE : '' );
		foreach ( self::EDITIONS as $edition ) {
			if ( $edition !== $self && in_array( $edition, $active, true ) ) {
				return true;
			}
		}
		return false;
	}

	/** Every Visuaro WP-Cron event (visuaro/cron/...), including the ones an edition adds. */
	private static function clearCron(): void {
		wp_clear_scheduled_hook( 'visuaro/cron/daily' );
		$cron = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		foreach ( is_array( $cron ) ? $cron : array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'visuaro/cron/' ) ) {
					wp_clear_scheduled_hook( (string) $hook );
				}
			}
		}
	}
}
