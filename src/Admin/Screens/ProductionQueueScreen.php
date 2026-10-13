<?php
/**
 * Production queue.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Database\Query\Paginator;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;

defined( 'ABSPATH' ) || exit;

final class ProductionQueueScreen extends AbstractScreen {

	public function slug(): string {
		return 'visuaro-production';
	}

	public function title(): string {
		return __( 'Production queue', 'visuaro-product-designer-for-woocommerce' );
	}

	public function capability(): string {
		return CapabilityMap::VIEW_ORDERS;
	}

	public function render(): void {
		/** @var OrderDesignRepository $repo */
		$repo = $this->container->get( OrderDesignRepository::class );
		/** @var DesignRepository $designs */
		$designs = $this->container->get( DesignRepository::class );
		/** @var PrintFileService $files */
		$files     = $this->container->get( PrintFileService::class );
		$status    = isset( $_GET['status'] ) ? sanitize_key( (string) wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page      = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paginator = Paginator::fromRequest( $page, 25, $repo->countQueue( $status ) );
		$rows      = array();
		foreach ( $repo->listQueue( $status, $paginator->per_page, $paginator->offset() ) as $row ) {
			$design = $designs->find( (int) $row['design_id'] );
			$order  = wc_get_order( (int) $row['order_id'] );
			$rows[] = array(
				'row'    => $row,
				'design' => $design,
				'order'  => $order,
				'thumb'  => null !== $design && ! empty( $design['thumbnail_path'] ) ? \Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver::baseUrl() . '/' . $design['thumbnail_path'] : null,
				'files'  => array_map( static fn( array $f ): array => array_merge( $f, array( 'url' => $files->downloadUrl( $f ) ) ), $files->files( $row ) ),
			);
		}
		$this->header();
		$this->view(
			'production-queue.php',
			array(
				'rows'       => $rows,
				'status'     => $status,
				'paginator'  => $paginator,
				'can_manage' => current_user_can( CapabilityMap::MANAGE_PRODUCTION ),
			)
		);
		$this->footer();
	}
}
