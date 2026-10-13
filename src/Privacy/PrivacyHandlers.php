<?php
/**
 * GDPR exporter and eraser.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Privacy;

use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;

defined( 'ABSPATH' ) || exit;

final class PrivacyHandlers {

	private DesignRepository $designs;
	private AssetRepository $assets;
	private OrderDesignRepository $orders;
	private StorageManager $storage;
	public function __construct( DesignRepository $designs, AssetRepository $assets, OrderDesignRepository $orders, StorageManager $storage ) {
		$this->designs = $designs;
		$this->assets  = $assets;
		$this->orders  = $orders;
		$this->storage = $storage;
	}

	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'registerExporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'registerEraser' ) );
	}

	/**
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public function registerExporter( array $exporters ): array {
		$exporters['visuaro'] = array(
			'exporter_friendly_name' => __( 'Visuaro saved designs', 'visuaro-product-designer-for-woocommerce' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public function registerEraser( array $erasers ): array {
		$erasers['visuaro'] = array(
			'eraser_friendly_name' => __( 'Visuaro saved designs', 'visuaro-product-designer-for-woocommerce' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public function export( string $email, int $page = 1 ): array {
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( $user ) {
			foreach ( $this->designs->listForUser( (int) $user->ID, 100, ( $page - 1 ) * 100 ) as $row ) {
				$data[] = array(
					'group_id'    => 'visuaro_designs',
					'group_label' => __( 'Saved designs', 'visuaro-product-designer-for-woocommerce' ),
					'item_id'     => 'design-' . $row['uuid'],
					'data'        => array(
						array(
							'name'  => __( 'Design ID', 'visuaro-product-designer-for-woocommerce' ),
							'value' => $row['uuid'],
						),
						array(
							'name'  => __( 'Name', 'visuaro-product-designer-for-woocommerce' ),
							'value' => $row['name'],
						),
						array(
							'name'  => __( 'Product', 'visuaro-product-designer-for-woocommerce' ),
							'value' => get_the_title( (int) $row['product_id'] ),
						),
						array(
							'name'  => __( 'Status', 'visuaro-product-designer-for-woocommerce' ),
							'value' => $row['status'],
						),
						array(
							'name'  => __( 'Last updated', 'visuaro-product-designer-for-woocommerce' ),
							'value' => $row['updated_at'],
						),
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => count( $data ) < 100,
		);
	}

	/**
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public function erase( string $email, int $page = 1 ): array {
		$user     = get_user_by( 'email', $email );
		$removed  = false;
		$retained = false;
		$messages = array();
		if ( $user ) {
			foreach ( $this->designs->listForUser( (int) $user->ID, 100, 0 ) as $row ) {
				if ( $this->orders->countForDesign( (int) $row['id'] ) > 0 ) {
					$retained   = true;
					$messages[] = __( 'Designs attached to orders were kept for order fulfilment records.', 'visuaro-product-designer-for-woocommerce' );
					continue;
				}
				if ( ! empty( $row['thumbnail_path'] ) ) {
					$this->storage->driver()->delete( (string) $row['thumbnail_path'] );
				}
				$this->designs->delete( (int) $row['id'] );
				$removed = true;
			}
			foreach ( $this->assets->listForOwner( (int) $user->ID, null, 'upload', 100 ) as $asset ) {
				$this->storage->driver()->delete( (string) $asset['path'] );
				if ( ! empty( $asset['preview_path'] ) ) {
					$this->storage->driver()->delete( (string) $asset['preview_path'] );
				}
				$this->assets->delete( (int) $asset['id'] );
				$removed = true;
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => array_unique( $messages ),
			'done'           => true,
		);
	}
}
