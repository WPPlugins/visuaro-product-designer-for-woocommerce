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

	/**
	 * Download the queue as CSV, filtered by the status shown on screen.
	 */
	public function handle(): void {
		if ( empty( $_POST['dsgn_action'] ) || ! isset( $_POST['_dsgn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dsgn_nonce'] ) ), 'visuaro_production_export' ) || ! current_user_can( $this->capability() ) ) {
			return;
		}
		if ( 'export_csv' !== sanitize_key( (string) wp_unslash( $_POST['dsgn_action'] ) ) ) {
			return;
		}
		$status = isset( $_POST['status'] ) ? sanitize_key( (string) wp_unslash( $_POST['status'] ) ) : '';
		if ( ! array_key_exists( $status, self::statusLabels() ) ) {
			$status = '';
		}
		$csv = $this->csv( $status );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="visuaro-production-' . ( '' !== $status ? $status . '-' : '' ) . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, every cell is escaped for CSV in csvLine().
		exit;
	}

	/**
	 * Production status labels, keyed by stored value. The empty key means all.
	 *
	 * @return array<string, string>
	 */
	public static function statusLabels(): array {
		return array(
			''              => __( 'All', 'visuaro-product-designer-for-woocommerce' ),
			'pending'       => __( 'Pending', 'visuaro-product-designer-for-woocommerce' ),
			'ready'         => __( 'Ready', 'visuaro-product-designer-for-woocommerce' ),
			'partial'       => __( 'Partial', 'visuaro-product-designer-for-woocommerce' ),
			'in_production' => __( 'In production', 'visuaro-product-designer-for-woocommerce' ),
			'completed'     => __( 'Completed', 'visuaro-product-designer-for-woocommerce' ),
			'on_hold'       => __( 'On hold', 'visuaro-product-designer-for-woocommerce' ),
			'failed'        => __( 'Failed', 'visuaro-product-designer-for-woocommerce' ),
			'cancelled'     => __( 'Cancelled', 'visuaro-product-designer-for-woocommerce' ),
		);
	}

	/**
	 * The queue as CSV text: one line per designed order item, newest first.
	 */
	private function csv( string $status ): string {
		/** @var OrderDesignRepository $repo */
		$repo = $this->container->get( OrderDesignRepository::class );
		/** @var DesignRepository $designs */
		$designs = $this->container->get( DesignRepository::class );
		/** @var PrintFileService $files */
		$files  = $this->container->get( PrintFileService::class );
		$labels = self::statusLabels();
		$out    = "\xEF\xBB\xBF" . $this->csvLine(
			array(
				__( 'Queue ID', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Order', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Order date', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Order status', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Customer', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Product', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Quantity', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Design', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Production status', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Print files', 'visuaro-product-designer-for-woocommerce' ),
				__( 'Notes', 'visuaro-product-designer-for-woocommerce' ),
			)
		);

		$batch = 200;
		/**
		 * Filter the maximum number of production queue rows in one CSV export.
		 *
		 * @since 1.0.0
		 * @param int $limit Rows (read in batches of 200). Default 5000.
		 */
		$limit = (int) apply_filters( 'visuaro/production/export_limit', 5000 );
		for ( $offset = 0; $offset < $limit; $offset += $batch ) {
			$rows = $repo->listQueue( $status, $batch, $offset );
			foreach ( $rows as $row ) {
				$order  = wc_get_order( (int) $row['order_id'] );
				$item   = $order ? $order->get_item( (int) $row['order_item_id'] ) : null;
				$design = $designs->find( (int) $row['design_id'] );
				$names  = array();
				foreach ( $files->files( $row ) as $file ) {
					$names[] = trim( (string) ( $file['area'] ?? '' ) . ' ' . strtoupper( (string) ( $file['format'] ?? '' ) ) );
				}
				$out .= $this->csvLine(
					array(
						(string) $row['id'],
						$order ? '#' . $order->get_order_number() : '#' . (string) $row['order_id'],
						$order && $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d H:i' ) : '',
						$order ? wc_get_order_status_name( $order->get_status() ) : '',
						$order ? $order->get_formatted_billing_full_name() : '',
						$item ? $item->get_name() : '',
						$item && is_callable( array( $item, 'get_quantity' ) ) ? (string) $item->get_quantity() : '',
						null !== $design ? (string) ( $design['name'] ?? '' ) : '',
						$labels[ (string) $row['production_status'] ] ?? (string) $row['production_status'],
						implode( ', ', $names ),
						(string) ( $row['notes'] ?? '' ),
					)
				);
			}
			if ( count( $rows ) < $batch ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * One CSV line. Cells that a spreadsheet would read as a formula are
	 * prefixed with an apostrophe.
	 *
	 * @param list<string> $cells Cells.
	 */
	private function csvLine( array $cells ): string {
		$escaped = array();
		foreach ( $cells as $cell ) {
			$cell = str_replace( array( "\r\n", "\r" ), "\n", $cell );
			if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t" ), true ) ) {
				$cell = "'" . $cell;
			}
			$escaped[] = '"' . str_replace( '"', '""', $cell ) . '"';
		}
		return implode( ',', $escaped ) . "\r\n";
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
