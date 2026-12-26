<?php
/**
 * WP-CLI commands.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Cli\Commands;

use Visuaro\ProductDesigner\Application\Service\DesignService;
use Visuaro\ProductDesigner\Application\Service\ProductConfigService;
use Visuaro\ProductDesigner\Application\Service\TemplateService;
use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Boot\Requirements;
use Visuaro\ProductDesigner\Database\Migrations\MigrationRunner;
use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Infrastructure\Cache\CacheStore;
use Visuaro\ProductDesigner\Infrastructure\Queue\Jobs\PurgeAbandonedDesignsJob;
use Visuaro\ProductDesigner\Infrastructure\Render\RenderManager;
use Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Visuaro Product Designer.
 */
final class VisuaroCommand {

	private Container $container;
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Checks the environment and reports problems.
	 *
	 * ## EXAMPLES
	 *
	 *     wp visuaro doctor
	 */
	public function doctor(): void {
		$rows = array();
		foreach ( ( new Requirements() )->report() as $item ) {
			$rows[] = array(
				'check'  => $item['label'],
				'ok'     => $item['ok'] ? 'yes' : 'no',
				'detail' => $item['detail'],
			);
		}
		$runner = new MigrationRunner();
		$rows[] = array(
			'check'  => 'Database schema',
			'ok'     => $runner->needsMigration() ? 'no' : 'yes',
			'detail' => sprintf( 'v%d of v%d', $runner->currentVersion(), $runner->latestVersion() ),
		);
		$rows[] = array(
			'check'  => 'Editor bundle',
			'ok'     => is_file( VISUARO_PATH . 'assets/dist/.vite/manifest.json' ) || is_file( VISUARO_PATH . 'assets/dist/manifest.json' ) ? 'yes' : 'no',
			'detail' => 'assets/dist',
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'check', 'ok', 'detail' ) );
	}

	/**
	 * Runs pending database migrations.
	 *
	 * ## EXAMPLES
	 *
	 *     wp visuaro migrate
	 */
	public function migrate(): void {
		$applied = ( new MigrationRunner() )->migrate();
		WP_CLI::success( array() === $applied ? 'Schema already up to date.' : 'Applied migrations: ' . implode( ', ', $applied ) );
	}

	/**
	 * Flushes the plugin cache.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : flush
	 *
	 * [--scope=<scope>]
	 * : all (default), pricing, fonts, config.
	 *
	 * ## EXAMPLES
	 *
	 *     wp visuaro cache flush
	 *
	 * @param list<string>          $args       Args.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function cache( array $args, array $assoc_args ): void {
		if ( ( $args[0] ?? '' ) !== 'flush' ) {
			WP_CLI::error( 'Usage: wp visuaro cache flush [--scope=all]' );
		}
		$this->container->get( CacheStore::class )->flush();
		WP_CLI::success( 'Visuaro cache flushed (scope: ' . ( $assoc_args['scope'] ?? 'all' ) . ').' );
	}

	/**
	 * Installs or lists templates.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : install (bundled library) or import.
	 *
	 * [<file>]
	 * : ZIP path for import.
	 *
	 * @param list<string> $args Args.
	 */
	public function template( array $args ): void {
		$service = $this->container->get( TemplateService::class );
		if ( 'install' === ( $args[0] ?? '' ) ) {
			WP_CLI::success( $service->installBundled() . ' bundled templates installed.' );
			return;
		}
		if ( 'import' === ( $args[0] ?? '' ) && ! empty( $args[1] ) ) {
			$result = $service->importZip( (string) $args[1] );
			$result->isOk() ? WP_CLI::success( 'Imported template #' . $result->value() ) : WP_CLI::error( $result->message() );
			return;
		}
		WP_CLI::error( 'Usage: wp visuaro template install | import <file.zip>' );
	}

	/**
	 * Renders a design to a print file in the Visuaro exports folder
	 * (uploads/visuaro-product-designer-for-woocommerce/private/exports, protected from direct access).
	 *
	 * ## OPTIONS
	 *
	 * <uuid>
	 * : Design UUID.
	 *
	 * [--format=<format>]
	 * : pdf (default), svg or png.
	 *
	 * [--view=<view>]
	 * : View id, defaults to the first used view.
	 *
	 * [--out=<file>]
	 * : File name inside the exports folder. Defaults to <uuid>-<view>.<format>.
	 *
	 * @param list<string>          $args       Args.
	 * @param array<string, string> $assoc_args Options.
	 */
	public function render( array $args, array $assoc_args ): void {
		$designs = $this->container->get( DesignRepository::class );
		$row     = $designs->findByUuid( (string) ( $args[0] ?? '' ) );
		if ( null === $row ) {
			WP_CLI::error( 'Design not found.' );
		}
		$document = $this->container->get( DesignService::class )->document( (int) $row['id'] );
		if ( null === $document ) {
			WP_CLI::error( 'Design version missing.' );
		}
		$configs = $this->container->get( ProductConfigService::class );
		$areas   = $configs->designAreas( $document, (int) $row['product_id'], (int) $row['variation_id'] );
		$view    = (string) ( $assoc_args['view'] ?? ( $document->usedViewIds()[0] ?? 'front' ) );
		if ( ! isset( $areas[ $view ] ) ) {
			WP_CLI::error( 'No print area for view ' . $view );
		}
		$format = (string) ( $assoc_args['format'] ?? 'pdf' );
		$assets = $this->container->get( AssetRepository::class )->findManyByUuid( $document->assetIds() );
		$result = $this->container->get( RenderManager::class )->render( $document, $view, $areas[ $view ], $format, $assets );
		if ( $result->isFail() ) {
			WP_CLI::error( $result->message() );
		}
		$key = LocalDriver::exportKey( (string) ( $assoc_args['out'] ?? $row['uuid'] . '-' . $view . '.' . $format ) );
		if ( ! $this->container->get( StorageManager::class )->driver( 'local' )->put( $key, (string) $result->value() ) ) {
			WP_CLI::error( 'The file could not be written to the uploads folder.' );
		}
		WP_CLI::success( 'Wrote ' . LocalDriver::baseDir() . '/' . $key . ' (' . size_format( strlen( (string) $result->value() ) ) . ')' );
	}

	/**
	 * Marks stale drafts abandoned and prunes logs per the retention settings.
	 */
	public function purge(): void {
		$this->container->get( PurgeAbandonedDesignsJob::class )->handle( array() );
		WP_CLI::success( 'Retention pass complete.' );
	}
}
