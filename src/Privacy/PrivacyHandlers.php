<?php
/**
 * GDPR exporter and eraser.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Privacy;

use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Database\Repositories\AuditLogRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignVersionRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Database\Schema\SchemaDefinition;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Exports and erases a customer's designs (drafts, saved, abandoned and
 * deleted ones), their versions, uploaded and generated images, and the
 * IP address and browser recorded in the audit log. Designs attached to an
 * order are kept for fulfilment, with the images they use.
 *
 * Both callbacks honour WordPress paging: each call handles one batch and
 * reports done only when nothing is left.
 */
final class PrivacyHandlers {

	/** Items per page. */
	public const BATCH = 50;

	/** Asset kinds that belong to a customer (never the shared clipart library). */
	private const PERSONAL_KINDS = array( 'upload', 'ai' );

	private DesignRepository $designs;
	private AssetRepository $assets;
	private OrderDesignRepository $orders;
	private StorageManager $storage;
	private DesignVersionRepository $versions;
	private AuditLogRepository $audit;

	public function __construct( DesignRepository $designs, AssetRepository $assets, OrderDesignRepository $orders, StorageManager $storage, ?DesignVersionRepository $versions = null, ?AuditLogRepository $audit = null ) {
		$this->designs  = $designs;
		$this->assets   = $assets;
		$this->orders   = $orders;
		$this->storage  = $storage;
		$this->versions = $versions ?? new DesignVersionRepository();
		$this->audit    = $audit ?? new AuditLogRepository();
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
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$user_id = (int) $user->ID;
		$offset  = ( max( 1, $page ) - 1 ) * self::BATCH;
		$data    = array();

		$designs = $this->designs->query()->where( 'user_id', '=', $user_id )->orderBy( 'id' )->limit( self::BATCH, $offset )->get();
		foreach ( $designs as $row ) {
			$data[] = array(
				'group_id'    => 'visuaro_designs',
				'group_label' => __( 'Saved designs', 'visuaro-product-designer-for-woocommerce' ),
				'item_id'     => 'design-' . $row['uuid'],
				'data'        => array(
					$this->pair( __( 'Design ID', 'visuaro-product-designer-for-woocommerce' ), $row['uuid'] ),
					$this->pair( __( 'Name', 'visuaro-product-designer-for-woocommerce' ), $row['name'] ),
					$this->pair( __( 'Product', 'visuaro-product-designer-for-woocommerce' ), get_the_title( (int) $row['product_id'] ) ),
					$this->pair( __( 'Status', 'visuaro-product-designer-for-woocommerce' ), empty( $row['deleted_at'] ) ? $row['status'] : __( 'deleted', 'visuaro-product-designer-for-woocommerce' ) ),
					$this->pair( __( 'Created', 'visuaro-product-designer-for-woocommerce' ), $row['created_at'] ),
					$this->pair( __( 'Last updated', 'visuaro-product-designer-for-woocommerce' ), $row['updated_at'] ),
				),
			);
		}

		$assets = $this->assets->query()->where( 'owner_id', '=', $user_id )->where( 'kind', 'IN', self::PERSONAL_KINDS )->orderBy( 'id' )->limit( self::BATCH, $offset )->get();
		foreach ( $assets as $row ) {
			$meta   = json_decode( (string) ( $row['meta'] ?? '' ), true );
			$data[] = array(
				'group_id'    => 'visuaro_images',
				'group_label' => __( 'Uploaded and generated images', 'visuaro-product-designer-for-woocommerce' ),
				'item_id'     => 'asset-' . $row['uuid'],
				'data'        => array(
					$this->pair( __( 'Image ID', 'visuaro-product-designer-for-woocommerce' ), $row['uuid'] ),
					$this->pair( __( 'File name', 'visuaro-product-designer-for-woocommerce' ), is_array( $meta ) ? (string) ( $meta['name'] ?? '' ) : '' ),
					$this->pair( __( 'Source', 'visuaro-product-designer-for-woocommerce' ), 'ai' === $row['kind'] ? __( 'AI tool', 'visuaro-product-designer-for-woocommerce' ) : __( 'Upload', 'visuaro-product-designer-for-woocommerce' ) ),
					$this->pair( __( 'Size', 'visuaro-product-designer-for-woocommerce' ), (int) $row['width'] . ' x ' . (int) $row['height'] ),
					$this->pair( __( 'Uploaded', 'visuaro-product-designer-for-woocommerce' ), $row['created_at'] ),
				),
			);
		}

		$entries = $this->audit->query()->where( 'actor_id', '=', $user_id )->orderBy( 'id' )->limit( self::BATCH, $offset )->get();
		foreach ( $entries as $row ) {
			$data[] = array(
				'group_id'    => 'visuaro_audit',
				'group_label' => __( 'Designer activity log', 'visuaro-product-designer-for-woocommerce' ),
				'item_id'     => 'audit-' . $row['id'],
				'data'        => array(
					$this->pair( __( 'Action', 'visuaro-product-designer-for-woocommerce' ), $row['action'] ),
					$this->pair( __( 'IP address', 'visuaro-product-designer-for-woocommerce' ), $row['ip'] ),
					$this->pair( __( 'Browser', 'visuaro-product-designer-for-woocommerce' ), $row['user_agent'] ),
					$this->pair( __( 'Date', 'visuaro-product-designer-for-woocommerce' ), $row['created_at'] ),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $designs ) < self::BATCH && count( $assets ) < self::BATCH && count( $entries ) < self::BATCH,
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
		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
		$user_id = (int) $user->ID;
		$wpdb    = $this->db();

		// Designs on orders are kept; everything else of this customer goes, deleted or not.
		$first   = 1 === max( 1, $page );
		$ordered = $this->orderedDesigns( $user_id );
		if ( array() !== $ordered && $first ) {
			$retained   = true;
			$messages[] = __( 'Designs attached to orders were kept for order fulfilment records.', 'visuaro-product-designer-for-woocommerce' );
		}
		$designs = $this->erasableDesigns( $user_id );
		foreach ( $designs as $row ) {
			$id = (int) $row['id'];
			foreach ( \Visuaro\ProductDesigner\Support\SidePictures::paths( $row ) as $picture ) {
				$this->storage->driver()->delete( $picture );
			}
			/**
			 * Fires before a design is erased for a personal data erasure request,
			 * so add-ons remove their own rows (comments, share links, edits).
			 *
			 * @since 1.2.0
			 * @param int                  $id  Design id.
			 * @param array<string, mixed> $row Design row.
			 */
			do_action( 'visuaro/privacy/erase_design', $id, $row );
			if ( null !== $wpdb ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE design_id = %d', $this->versions->table(), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Erasure of the plugin's own rows.
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE design_id = %d', SchemaDefinition::table( 'design_assets' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Erasure of the plugin's own rows.
			}
			if ( $this->designs->delete( $id ) ) {
				$removed = true;
			}
		}

		// Images: uploads and AI results, except those an ordered design still prints.
		$keep   = $this->assetsUsedBy( $ordered );
		$assets = $this->erasableAssets( $user_id, $keep );
		foreach ( $assets as $asset ) {
			$driver = $this->storage->driver( (string) ( $asset['storage_driver'] ?? '' ) );
			$driver->delete( (string) $asset['path'] );
			if ( ! empty( $asset['preview_path'] ) ) {
				$driver->delete( (string) $asset['preview_path'] );
			}
			if ( $this->assets->delete( (int) $asset['id'] ) ) {
				$removed = true;
			}
		}
		if ( array() !== $keep && $first ) {
			$retained   = true;
			$messages[] = __( 'Images used by ordered designs were kept for order fulfilment records.', 'visuaro-product-designer-for-woocommerce' );
		}

		$audited = 0;
		if ( null !== $wpdb && $first ) {
			// The log keeps what happened, without the address and browser of the person.
			$audited = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET ip = '', user_agent = '' WHERE actor_id = %d AND ( ip <> '' OR user_agent <> '' )", $this->audit->table(), $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Erasure of the plugin's own rows.
			// Versions this person saved on designs of others keep their content, not the author.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET author_id = 0 WHERE author_id = %d', $this->versions->table(), $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Erasure of the plugin's own rows.
		}
		$removed = $removed || $audited > 0;

		// Done when this batch was not full, or nothing could be removed (so a failing delete cannot loop).
		$full = count( $designs ) >= self::BATCH || count( $assets ) >= self::BATCH;
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => array_values( array_unique( $messages ) ),
			'done'           => ! $full || ! $removed,
		);
	}

	/**
	 * @param mixed $value Value.
	 * @return array{name: string, value: string}
	 */
	private function pair( string $name, $value ): array {
		return array(
			'name'  => $name,
			'value' => is_scalar( $value ) ? (string) $value : '',
		);
	}

	/**
	 * Designs of the user that an order item points to.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function orderedDesigns( int $user_id ): array {
		$wpdb = $this->db();
		if ( null === $wpdb ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read at erasure time, must be current.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT d.id, d.current_version_id FROM %i d WHERE d.user_id = %d AND EXISTS ( SELECT 1 FROM %i o WHERE o.design_id = d.id ) LIMIT 500', $this->designs->table(), $user_id, $this->orders->table() ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Next batch of the user's designs with no order, including soft deleted and abandoned ones.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function erasableDesigns( int $user_id ): array {
		$wpdb = $this->db();
		if ( null === $wpdb ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read at erasure time, must be current.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT d.* FROM %i d WHERE d.user_id = %d AND NOT EXISTS ( SELECT 1 FROM %i o WHERE o.design_id = d.id ) ORDER BY d.id LIMIT %d', $this->designs->table(), $user_id, $this->orders->table(), self::BATCH ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Next batch of the user's images, deleted or not, minus those kept.
	 *
	 * @param list<string> $keep Asset uuids to keep.
	 * @return list<array<string, mixed>>
	 */
	private function erasableAssets( int $user_id, array $keep ): array {
		$query = $this->assets->query()->where( 'owner_id', '=', $user_id )->where( 'kind', 'IN', self::PERSONAL_KINDS )->orderBy( 'id' )->limit( self::BATCH );
		if ( array() !== $keep ) {
			$query->where( 'uuid', 'NOT IN', array_values( $keep ) );
		}
		return $query->get();
	}

	/**
	 * Asset uuids referenced by the versions orders point to (and the current version) of the given designs.
	 *
	 * @param list<array<string, mixed>> $designs Ordered designs.
	 * @return list<string>
	 */
	private function assetsUsedBy( array $designs ): array {
		$wpdb = $this->db();
		if ( array() === $designs || null === $wpdb ) {
			return array();
		}
		$uuids = array();
		foreach ( $designs as $design ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read at erasure time, must be current.
			$ids   = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT version_id FROM %i WHERE design_id = %d', $this->orders->table(), (int) $design['id'] ) );
			$ids   = array_map( 'intval', is_array( $ids ) ? $ids : array() );
			$ids[] = (int) ( $design['current_version_id'] ?? 0 );
			foreach ( array_unique( array_filter( $ids ) ) as $version_id ) {
				$document = $this->versions->document( $version_id );
				if ( is_array( $document ) ) {
					$uuids = array_merge( $uuids, ( new DesignDocument( $document ) )->assetIds() );
				}
			}
		}
		return array_values( array_unique( array_map( 'strval', $uuids ) ) );
	}

	/**
	 * @return \wpdb|null
	 */
	private function db() {
		global $wpdb;
		return isset( $wpdb ) && $wpdb instanceof \wpdb ? $wpdb : null;
	}
}
