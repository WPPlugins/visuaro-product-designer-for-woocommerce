<?php
/**
 * Preflight service.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\Preflight\PreflightEngine;
use Visuaro\ProductDesigner\Domain\Preflight\ProductRules;
use Visuaro\ProductDesigner\Domain\Preflight\PreflightReport;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod;

defined( 'ABSPATH' ) || exit;

final class PreflightService {

	private ProductConfigService $configs;
	private AssetRepository $assets;

	public function __construct( ProductConfigService $configs, AssetRepository $assets ) {
		$this->configs = $configs;
		$this->assets  = $assets;
	}

	public function run( DesignDocument $document, int $product_id, int $variation_id ): PreflightReport {
		$areas   = $this->configs->designAreas( $document, $product_id, $variation_id );
		$config  = $this->configs->resolve( $product_id, $variation_id );
		$method  = PrintMethod::tryFrom( (string) ( $config['print_method'] ?? 'dtg' ) ) ?? PrintMethod::Dtg();
		$profile = $this->configs->profile( $method );
		$sizes   = array();
		foreach ( $this->assets->findManyByUuid( $document->assetIds() ) as $uuid => $row ) {
			$sizes[ $uuid ] = array(
				'width'  => (int) $row['width'],
				'height' => (int) $row['height'],
			);
		}
		$report = ( new PreflightEngine() )->run( $document, $areas, $sizes, $profile );
		foreach ( ProductRules::findings( $document, is_array( $config['settings'] ?? null ) ? $config['settings'] : array() ) as $finding ) {
			$report->add( $finding );
		}
		/**
		 * Fires after preflight, letting extensions add findings.
		 *
		 * @since 1.0.0
		 * @param PreflightReport $report     Report (mutable).
		 * @param DesignDocument  $document   Document.
		 * @param int             $product_id   Product.
		 * @param int             $variation_id Variation.
		 * @param PrintMethod     $method       Print method.
		 */
		do_action( 'visuaro/preflight/report', $report, $document, $product_id, $variation_id, $method );
		return $report;
	}
}
