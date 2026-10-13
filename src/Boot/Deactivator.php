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
 * site is left with zero orphaned cron entries.
 */
final class Deactivator {

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'visuaro/cron/daily' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'visuaro' );
		}
		flush_rewrite_rules();
	}
}
