<?php
/**
 * Checkout and order integration.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce\Order;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Application\Service\AnalyticsService;
use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Infrastructure\Queue\Jobs\GeneratePrintFilesJob;
use Visuaro\ProductDesigner\Infrastructure\Queue\Queue;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use WC_Order;
use WC_Order_Item_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the design reference to the order item, records the immutable
 * order design row, queues print file generation and renders the admin panel.
 */
final class OrderIntegration {

	private OrderDesignRepository $order_designs;
	private DesignRepository $designs;
	private PrintFileService $print_files;
	private Queue $queue;
	private Settings $settings;
	private AnalyticsService $analytics;
	public const META_UUID    = '_visuaro_design';
	public const META_VERSION = '_visuaro_version';

	public function __construct( OrderDesignRepository $order_designs, DesignRepository $designs, PrintFileService $print_files, Queue $queue, Settings $settings, AnalyticsService $analytics ) {
		$this->order_designs = $order_designs;
		$this->designs       = $designs;
		$this->print_files   = $print_files;
		$this->queue         = $queue;
		$this->settings      = $settings;
		$this->analytics     = $analytics;
	}

	public function register(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'writeItemMeta' ), 10, 4 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'orderProcessed' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'orderProcessed' ) );
		add_action( 'woocommerce_order_status_changed', array( $this, 'statusChanged' ), 10, 3 );
		add_filter( 'woocommerce_order_item_display_meta_key', array( $this, 'metaLabel' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hideMeta' ) );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'breakdownMeta' ), 10, 2 );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'adminItemPanel' ), 10, 2 );
		add_action( 'woocommerce_order_item_meta_end', array( $this, 'customerItemPreview' ), 10, 3 );
		add_filter( 'woocommerce_email_classes', array( $this, 'emailClasses' ) );
		add_action( 'visuaro/render/print_files_generated', array( $this, 'sendPrintFilesEmail' ), 10, 4 );
	}

	/**
	 * @param array<string, mixed> $values Cart item.
	 */
	public function writeItemMeta( WC_Order_Item_Product $item, string $cart_item_key, array $values, WC_Order $order ): void {
		if ( empty( $values['visuaro']['uuid'] ) ) {
			return;
		}
		$item->add_meta_data( self::META_UUID, (string) $values['visuaro']['uuid'], true );
		$item->add_meta_data( self::META_VERSION, (int) $values['visuaro']['version_id'], true );
		if ( ! empty( $values['visuaro']['breakdown']['lines'] ) ) {
			$item->add_meta_data( '_visuaro_breakdown', wp_json_encode( $values['visuaro']['breakdown'] ), true );
		}
	}

	/**
	 * Create the order design rows once the order exists (classic and block checkout).
	 * @param int|\WC_Order $order
	 */
	public function orderProcessed( $order ): void {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$uuid = (string) $item->get_meta( self::META_UUID, true );
			if ( '' === $uuid || null !== $this->order_designs->findByOrderItem( (int) $item_id ) ) {
				continue;
			}
			$design = $this->designs->findByUuidIncludingDeleted( $uuid );
			if ( null === $design ) {
				continue;
			}
			$now = $this->order_designs->now();
			$id  = $this->order_designs->insert(
				array(
					'order_id'          => $order->get_id(),
					'order_item_id'     => (int) $item_id,
					'design_id'         => (int) $design['id'],
					'version_id'        => (int) $item->get_meta( self::META_VERSION, true ) ?: (int) $design['current_version_id'],
					'production_status' => 'pending',
					'created_at'        => $now,
					'updated_at'        => $now,
				)
			);
			$this->designs->update(
				(int) $design['id'],
				array(
					'status'     => 'ordered',
					'updated_at' => $now,
					// An ordered design is kept, even if it was deleted while in the cart.
					'deleted_at' => null,
				)
			);
			$this->analytics->record( 'ordered', (int) $design['product_id'], (int) $design['id'] );
			/**
			 * Fires after a design has been attached to an order item.
			 *
			 * @since 1.0.0
			 * @param int      $order_design_id Row id.
			 * @param WC_Order $order           Order.
			 * @param int      $item_id         Order item id.
			 */
			do_action( 'visuaro/order/design/attached', $id, $order, (int) $item_id );
		}
	}

	public function statusChanged( int $order_id, string $from, string $to ): void {
		$triggers = $this->settings->list( 'generate_on_status' );
		if ( ! in_array( $to, $triggers, true ) ) {
			if ( in_array( $to, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
				foreach ( $this->order_designs->listForOrder( $order_id ) as $row ) {
					$this->order_designs->update(
						(int) $row['id'],
						array(
							'production_status' => 'cancelled',
							'updated_at'        => $this->order_designs->now(),
						)
					);
				}
			}
			return;
		}
		$this->orderProcessed( $order_id );
		foreach ( $this->order_designs->listForOrder( $order_id ) as $row ) {
			if ( ! in_array( $row['production_status'], array( 'pending', 'failed' ), true ) ) {
				continue;
			}
			/**
			 * Filter whether print files are made now for an ordered design when
			 * the order reaches a "Generate print files" status. Return false to
			 * hold them (for example until the customer approves a proof) and
			 * queue the job yourself later.
			 *
			 * @since 1.2.0
			 * @param bool                 $allowed  Whether to generate now.
			 * @param array<string, mixed> $row      Order design row.
			 * @param int                  $order_id Order id.
			 */
			if ( ! apply_filters( 'visuaro/order/generate_allowed', true, $row, $order_id ) ) {
				continue;
			}
			$this->queue->push( GeneratePrintFilesJob::TYPE, array( 'order_design_id' => (int) $row['id'] ) );
		}
	}

	public function metaLabel( string $key, \WC_Meta_Data $meta ): string {
		return self::META_UUID === $meta->key ? __( 'Design ID', 'visuaro-product-designer-for-woocommerce' ) : $key;
	}

	/**
	 * @param list<string> $hidden Hidden keys.
	 * @return list<string>
	 */
	public function hideMeta( array $hidden ): array {
		$hidden[] = self::META_VERSION;
		$hidden[] = '_visuaro_breakdown';
		return $hidden;
	}

	/**
	 * Show each design charge (print areas, text, images, rules) as its own
	 * line under the item: on the order screen, the customer's order pages and
	 * in order emails. The stored breakdown is in the store's tax basis, as
	 * the cart showed it.
	 *
	 * @param array<int|string, object> $formatted Formatted meta.
	 * @param mixed                     $item      Order item.
	 * @return array<int|string, object>
	 */
	public function breakdownMeta( $formatted, $item ) {
		if ( ! is_array( $formatted ) || ! $item instanceof WC_Order_Item_Product ) {
			return $formatted;
		}
		$stored = json_decode( (string) $item->get_meta( '_visuaro_breakdown', true ), true );
		if ( ! is_array( $stored ) || empty( $stored['lines'] ) || ! is_array( $stored['lines'] ) ) {
			return $formatted;
		}
		$order    = $item->get_order();
		$currency = $order instanceof WC_Order ? $order->get_currency() : '';
		foreach ( $stored['lines'] as $index => $line ) {
			if ( ! is_array( $line ) || ! isset( $line['label'], $line['amount'] ) ) {
				continue;
			}
			$value = wp_strip_all_tags( wc_price( (float) $line['amount'], array( 'currency' => $currency ) ) ) . ( empty( $line['per_unit'] ) ? ' ' . __( '(one time)', 'visuaro-product-designer-for-woocommerce' ) : '' );
			$formatted[ 'visuaro_charge_' . $index ] = (object) array(
				'key'           => 'visuaro_charge_' . $index,
				'value'         => $value,
				'display_key'   => esc_html( (string) $line['label'] ),
				'display_value' => wpautop( esc_html( $value ) ),
			);
		}
		return $formatted;
	}

	/**
	 * Render the design panel under an order item on the admin order screen.
	 *
	 * Parameters are untyped because other code can fire this hook with
	 * non-numeric item ids; see findItemDesign().
	 *
	 * @param int|string $item_id Order item id.
	 * @param mixed      $item    Order item (WC_Order_Item expected).
	 */
	public function adminItemPanel( $item_id, $item ): void {
		if ( ! current_user_can( CapabilityMap::VIEW_ORDERS ) ) {
			return;
		}
		$row = $this->findItemDesign( $item_id, $item );
		if ( null === $row ) {
			return;
		}
		$design = $this->designs->find( (int) $row['design_id'] );
		$files  = $this->print_files->files( $row );
		$thumb  = null !== $design && ! empty( $design['thumbnail_path'] ) ? \Visuaro\ProductDesigner\visuaro()->container()->get( \Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager::class )->driver()->publicUrl( (string) $design['thumbnail_path'] ) : null;
		$links  = array();
		foreach ( $files as $file ) {
			$links[] = array(
				'label' => sprintf( '%s (%s)', $file['area'], strtoupper( (string) $file['format'] ) ),
				'url'   => $this->print_files->downloadUrl( $file ),
				'bytes' => (int) $file['bytes'],
			);
		}
		$order_design = $row;
		$view         = VISUARO_PATH . 'templates/admin/order-item-panel.php';
		if ( is_file( $view ) ) {
			include $view;
		}
	}

	/**
	 * Show the design thumbnail under an order item in customer order views and emails.
	 *
	 * WooCommerce's admin email preview fires this hook with unsaved items whose
	 * ids are strings such as 'new:line_items0', so parameters are untyped and
	 * validated in findItemDesign().
	 *
	 * @param int|string $item_id Order item id.
	 * @param mixed      $item    Order item (WC_Order_Item expected).
	 * @param mixed      $order   Order (unused).
	 */
	public function customerItemPreview( $item_id, $item, $order = null ): void {
		$row = $this->findItemDesign( $item_id, $item );
		if ( null === $row ) {
			return;
		}
		$design = $this->designs->find( (int) $row['design_id'] );
		$url    = null !== $design && ! empty( $design['thumbnail_path'] ) ? (string) \Visuaro\ProductDesigner\visuaro()->container()->get( \Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager::class )->driver()->publicUrl( (string) $design['thumbnail_path'] ) : '';
		if ( '' !== $url ) {
			printf( '<p class="dsgn-order-preview"><img src="%s" alt="%s" width="120" height="120" style="object-fit:contain;background:#fff;border:1px solid #eee"/></p>', esc_url( $url ), esc_attr__( 'Your design', 'visuaro-product-designer-for-woocommerce' ) );
		}
		// Customer order pages only, never emails.
		$order = $item instanceof WC_Order_Item_Product ? $item->get_order() : null;
		if ( ! $order instanceof WC_Order || did_action( 'woocommerce_email_header' ) || ! ( is_wc_endpoint_url( 'view-order' ) || is_wc_endpoint_url( 'order-received' ) ) ) {
			return;
		}
		/**
		 * Fires below a designed item on the customer's order pages (not in emails).
		 *
		 * @since 1.0.0
		 * @param array<string, mixed>  $row   Order design row.
		 * @param WC_Order_Item_Product $item  Order item.
		 * @param WC_Order              $order Order.
		 */
		do_action( 'visuaro/order/customer_item_after', $row, $item, $order );
	}

	/**
	 * Find the order design row for an item passed to an order item hook.
	 *
	 * Returns null without querying when the id is not a positive integer
	 * (e.g. unsaved preview items) or the item carries no Visuaro meta.
	 *
	 * @param mixed $item_id Order item id as passed by the hook.
	 * @param mixed $item    Order item as passed by the hook.
	 * @return array<string, mixed>|null
	 */
	private function findItemDesign( $item_id, $item ): ?array {
		if ( ! is_int( $item_id ) && ! is_string( $item_id ) ) {
			return null;
		}
		$item_id = filter_var( $item_id, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $item_id || ! $item instanceof \WC_Order_Item || '' === (string) $item->get_meta( self::META_UUID, true ) ) {
			return null;
		}
		return $this->order_designs->findByOrderItem( $item_id );
	}

	/**
	 * @param array<string, \WC_Email> $emails Email classes.
	 * @return array<string, \WC_Email>
	 */
	public function emailClasses( array $emails ): array {
		$emails['visuaro_print_files_ready'] = new \Visuaro\ProductDesigner\Integrations\WooCommerce\Emails\PrintFilesReadyEmail();
		return $emails;
	}

	/**
	 * Notify the store when print files are ready (or partly ready).
	 *
	 * @param list<array<string, mixed>> $files Files.
	 */
	public function sendPrintFilesEmail( int $order_design_id, array $files, int $order_id, string $status = 'ready' ): void {
		if ( array() === $files || ! in_array( $status, array( 'ready', 'partial' ), true ) || ! function_exists( 'WC' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		// One email per order: wait until every design of the order has its files, then list them all.
		foreach ( $this->order_designs->listForOrder( $order_id ) as $row ) {
			if ( (int) $row['id'] === $order_design_id ) {
				continue;
			}
			$row_status = (string) $row['production_status'];
			if ( in_array( $row_status, array( 'pending', 'processing' ), true ) ) {
				return;
			}
			if ( in_array( $row_status, array( 'ready', 'partial' ), true ) ) {
				$files = array_merge( $files, $this->print_files->files( $row ) );
			}
		}
		$emails = WC()->mailer()->get_emails();
		$email  = $emails['visuaro_print_files_ready'] ?? null;
		if ( ! $email instanceof \Visuaro\ProductDesigner\Integrations\WooCommerce\Emails\PrintFilesReadyEmail ) {
			return;
		}
		$links = array();
		$paths = array();
		$local = \Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver::class;
		foreach ( $files as $file ) {
			$role    = (string) ( $file['role'] ?? 'artwork' );
			$links[] = array(
				'label' => trim( sprintf( '%s %s %s', (string) ( $file['area'] ?? '' ), strtoupper( (string) ( $file['format'] ?? '' ) ), 'artwork' === $role ? '' : '(' . $role . ')' ) ),
				'url'   => $this->print_files->downloadUrl( $file, 7 * DAY_IN_SECONDS ),
			);
			if ( $this->settings->bool( 'attach_print_files_email' ) && ! empty( $file['path'] ) ) {
				$path = $local::baseDir() . '/' . ltrim( (string) $file['path'], '/' );
				if ( is_readable( $path ) ) {
					$paths[] = $path;
				}
			}
		}
		$email->trigger( $order, $links, $paths );
	}
}
