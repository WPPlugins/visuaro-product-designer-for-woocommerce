<?php
/**
 * System status and tools.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Application\Service\TemplateService;
use Visuaro\ProductDesigner\Boot\Requirements;
use Visuaro\ProductDesigner\Database\Migrations\MigrationRunner;
use Visuaro\ProductDesigner\Database\Repositories\AuditLogRepository;
use Visuaro\ProductDesigner\Database\Repositories\JobRepository;
use Visuaro\ProductDesigner\Frontend\AssetLoader;
use Visuaro\ProductDesigner\Infrastructure\Cache\CacheStore;
use Visuaro\ProductDesigner\Infrastructure\Queue\Queue;
use Visuaro\ProductDesigner\Security\Token\SecretStore;

defined( 'ABSPATH' ) || exit;

final class SystemStatusScreen extends AbstractScreen {

	public function slug(): string {
		return 'visuaro-status';
	}

	public function title(): string {
		return __( 'System status and tools', 'visuaro-product-designer-for-woocommerce' );
	}

	public function menuLabel(): string {
		return __( 'Status and tools', 'visuaro-product-designer-for-woocommerce' );
	}

	public function handle(): void {
		if ( empty( $_POST['dsgn_action'] ) || ! isset( $_POST['_dsgn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dsgn_nonce'] ) ), 'visuaro_tools' ) || ! current_user_can( $this->capability() ) ) {
			return;
		}
		$action = sanitize_key( (string) wp_unslash( $_POST['dsgn_action'] ) );
		switch ( $action ) {
			case 'flush_cache':
				$this->container->get( CacheStore::class )->flush();
				$this->redirect( __( 'Cache flushed.', 'visuaro-product-designer-for-woocommerce' ) );
			case 'migrate':
				( new MigrationRunner() )->migrate();
				$this->redirect( __( 'Database is up to date.', 'visuaro-product-designer-for-woocommerce' ) );
			case 'rotate_secret':
				SecretStore::rotate();
				$this->redirect( __( 'Signing secret rotated. Links issued before now stay valid for 48 hours. Saved API keys and credentials are not affected.', 'visuaro-product-designer-for-woocommerce' ) );
			case 'install_library':
				$count = $this->container->get( TemplateService::class )->installBundled();
				/* translators: %d: count */
				$this->redirect( sprintf( __( '%d bundled templates installed.', 'visuaro-product-designer-for-woocommerce' ), $count ) );
			case 'retry_failed':
				/** @var JobRepository $jobs */
				$jobs  = $this->container->get( JobRepository::class );
				$queue = $this->container->get( Queue::class );
				$count = 0;
				foreach ( $jobs->listRecent( 100, 'failed' ) as $job ) {
					$jobs->update(
						(int) $job['id'],
						array(
							'status'   => 'queued',
							'attempts' => 0,
						)
					);
					if ( function_exists( 'as_enqueue_async_action' ) ) {
						as_enqueue_async_action( 'visuaro_run_job', array( (int) $job['id'] ), 'visuaro' );
					} else {
						do_action( 'visuaro_run_job', (int) $job['id'] );
					}
					++$count;
				}
				unset( $queue );
				/* translators: %d: count */
				$this->redirect( sprintf( __( '%d jobs re-queued.', 'visuaro-product-designer-for-woocommerce' ), $count ) );
		}
	}

	public function render(): void {
		/** @var JobRepository $jobs */
		$jobs = $this->container->get( JobRepository::class );
		/** @var AuditLogRepository $audit */
		$audit = $this->container->get( AuditLogRepository::class );
		$this->header();
		$this->view(
			'status.php',
			array(
				'report'     => ( new Requirements() )->report(),
				'db_version' => ( new MigrationRunner() )->currentVersion(),
				'db_latest'  => ( new MigrationRunner() )->latestVersion(),
				'built'      => $this->container->get( AssetLoader::class )->isBuilt(),
				'queue'      => $this->container->get( Queue::class )->name(),
				'jobs'       => $jobs->listRecent( 20 ),
				'failed'     => $jobs->countByStatus( 'failed' ),
				'audit'      => $audit->listRecent( 30 ),
				'nonce'      => wp_create_nonce( 'visuaro_tools' ),
			)
		);
		$this->footer();
	}
}
