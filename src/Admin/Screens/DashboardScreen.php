<?php
/**
 * Dashboard.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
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
			)
		);
		$this->footer();
	}
}
