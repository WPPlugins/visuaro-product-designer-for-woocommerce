<?php
/**
 * Dashboard.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Admin\SampleProducts;
use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\TemplateService;
use Visuaro\ProductDesigner\Database\Repositories\JobRepository;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;

defined( 'ABSPATH' ) || exit;

final class DashboardScreen extends AbstractScreen {

	public function slug(): string {
		return 'visuaro';
	}

	public function title(): string {
		return __( 'Visuaro Dashboard', 'visuaro-product-designer-for-woocommerce' );
	}

	public function menuLabel(): string {
		return __( 'Dashboard', 'visuaro-product-designer-for-woocommerce' );
	}

	public function capability(): string {
		return CapabilityMap::VIEW_ORDERS;
	}

	private function samples(): SampleProducts {
		return new SampleProducts( $this->container->get( TemplateService::class ), $this->container->get( TemplateRepository::class ), $this->container->get( ProductConfigRepository::class ) );
	}

	/** Creating products needs the right to publish them, on top of the plugin's own capability. */
	private function canUseSamples(): bool {
		return current_user_can( CapabilityMap::MANAGE_PRODUCTS ) && current_user_can( 'publish_products' ) && current_user_can( 'upload_files' );
	}

	public function handle(): void {
		if ( empty( $_POST['dsgn_action'] ) || ! isset( $_POST['_dsgn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dsgn_nonce'] ) ), 'visuaro_samples' ) || ! $this->canUseSamples() ) {
			return;
		}
		$action = sanitize_key( (string) wp_unslash( $_POST['dsgn_action'] ) );
		if ( 'create_samples' === $action ) {
			$count = $this->samples()->create();
			/* translators: %d: number of products */
			$this->redirect( $count > 0 ? sprintf( _n( '%d sample product created.', '%d sample products created.', $count, 'visuaro-product-designer-for-woocommerce' ), $count ) : __( 'No sample products were created. Install the bundled templates under Templates and try again.', 'visuaro-product-designer-for-woocommerce' ), $count > 0 ? 'success' : 'error' );
		}
		if ( 'remove_samples' === $action ) {
			$count = $this->samples()->remove();
			/* translators: %d: number of products */
			$this->redirect( sprintf( _n( '%d sample product moved to the trash.', '%d sample products moved to the trash.', $count, 'visuaro-product-designer-for-woocommerce' ), $count ) );
		}
	}

	public function render(): void {
		/** @var AnalyticsService $analytics */
		$analytics = $this->container->get( AnalyticsService::class );
		/** @var JobRepository $jobs */
		$jobs = $this->container->get( JobRepository::class );
		/** @var ProductConfigRepository $configs */
		$configs = $this->container->get( ProductConfigRepository::class );
		/** @var TemplateRepository $templates */
		$templates = $this->container->get( TemplateRepository::class );
		$this->header( __( 'Last 30 days', 'visuaro-product-designer-for-woocommerce' ) );
		$this->view(
			'dashboard.php',
			array(
				'stats'          => $analytics->dashboard( 30 ),
				'failed_jobs'    => $jobs->countByStatus( 'failed' ),
				'recent_jobs'    => $jobs->listRecent( 8 ),
				'products'       => $configs->countEnabled(),
				'template_count' => $templates->countByType( 'mockup' ),
				'can_samples'    => $this->canUseSamples(),
				'samples'        => $this->canUseSamples() ? $this->samples()->existing() : array(),
			)
		);
		$this->footer();
	}
}
