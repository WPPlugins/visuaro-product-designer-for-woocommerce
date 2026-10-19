<?php
/**
 * Page cache and CDN bridges.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\Caching;

use Visuaro\ProductDesigner\Admin\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps dynamic designer URLs out of page caches (WP Rocket, LiteSpeed, W3
 * Total Cache, WP Super Cache, Cloudflare APO, Varnish, Nginx helper,
 * hosting caches) and asks installed cache plugins to purge when templates
 * or the plugin cache change.
 */
final class CacheBridges {

	private Settings $settings;
	/** @var list<string> */
	private const QUERY_VARS = array( 'visuaro_editor', 'visuaro_design', 'visuaro_file', 'visuaro_cart' );

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Query variables that mark a page as personal (never cached).
	 *
	 * @return list<string>
	 */
	public static function queryVars(): array {
		/**
		 * Filter the query variables that keep a page out of page caches.
		 *
		 * @since 1.0.0
		 * @param list<string> $vars Query variable names.
		 */
		return array_values( array_filter( (array) apply_filters( 'visuaro/cache/query_vars', self::QUERY_VARS ), 'is_string' ) );
	}

	public function register(): void {
		if ( ! $this->settings->bool( 'cache_exclusions' ) ) {
			return;
		}
		$vars     = self::queryVars();
		$patterns = array_map( static fn( string $v ): string => '/(.*)' . $v . '=(.*)', $vars );
		add_filter( 'rocket_cache_reject_uri', static fn( array $uris ): array => array_merge( $uris, $patterns ) );
		add_filter( 'rocket_cache_query_strings', static fn( array $vars_in ): array => array_merge( $vars_in, $vars ) );
		add_filter( 'w3tc_pgcache_reject_uri', static fn( array $uris ): array => array_merge( $uris, $patterns ) );
		add_filter( 'wp_super_cache_reject_uri', static fn( array $uris ): array => array_merge( $uris, $patterns ) );
		add_action( 'template_redirect', array( $this, 'markDynamic' ), 1 );
		add_action( 'visuaro/cache/flushed', array( $this, 'purge' ) );
		add_action( 'visuaro/template/saved', array( $this, 'purge' ) );
	}

	/**
	 * Every cache honours DONOTCACHEPAGE; LiteSpeed and Cloudflare get their own signals.
	 */
	public function markDynamic(): void {
		$dynamic = false;
		foreach ( self::queryVars() as $var ) {
			if ( isset( $_GET[ $var ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$dynamic = true;
			}
		}
		if ( ! $dynamic ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by page cache plugins.
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! defined( 'DONOTCDN' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by CDN plugins.
			define( 'DONOTCDN', true );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's documented action.
		do_action( 'litespeed_control_set_nocache', 'visuaro dynamic page' );
		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'Cache-Control: private, no-store, max-age=0' );
			header( 'X-Accel-Expires: 0' );
			header( 'Cache-Tag: visuaro-dynamic' );
		}
	}

	/**
	 * Purge caches that expose a purge API. Runs when templates or the plugin cache change.
	 */
	public function purge(): void {
		// Several templates can change in one request (bundled install, ZIP import): purge once.
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( class_exists( 'LiteSpeed\Purge' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's documented action.
			do_action( 'litespeed_purge_all' );
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( 'WpeCommon' ) && method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
			\WpeCommon::purge_varnish_cache();
		}
		do_action( 'kinsta_cache_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Host cache purge hook.
		do_action( 'rt_nginx_helper_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Host cache purge hook.
		/**
		 * Fires after external caches were asked to purge designer assets.
		 *
		 * @since 1.0.0
		 */
		do_action( 'visuaro/cache/purged' );
	}
}
