<?php
/**
 * Privacy respecting analytics.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\EventRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

/**
 * Stores funnel events with a hashed session, never an IP or user id, and
 * only when the merchant enabled analytics.
 */
final class AnalyticsService {

	private EventRepository $events;
	private DesignRepository $designs;
	private OrderDesignRepository $orders;
	private Settings $settings;
	/** @var list<string> */
	public const EVENTS = array( 'editor_open', 'first_interaction', 'design_saved', 'add_to_cart', 'preflight_blocked', 'ordered' );

	public function __construct( EventRepository $events, DesignRepository $designs, OrderDesignRepository $orders, Settings $settings ) {
		$this->events   = $events;
		$this->designs  = $designs;
		$this->orders   = $orders;
		$this->settings = $settings;
	}

	/**
	 * @param array<string, mixed> $meta Small, non personal metadata.
	 */
	public function record( string $event, int $product_id = 0, int $design_id = 0, array $meta = array() ): void {
		if ( ! $this->settings->bool( 'analytics_enabled' ) || ! in_array( $event, self::EVENTS, true ) ) {
			return;
		}
		$session = hash( 'sha256', wp_salt( 'nonce' ) . '|' . gmdate( 'Y-m-d' ) . '|' . ( get_current_user_id() ?: ( isset( $_COOKIE['visuaro_guest'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['visuaro_guest'] ) ) : '' ) ) );
		$this->events->insert(
			array(
				'event'        => $event,
				'product_id'   => $product_id,
				'design_id'    => $design_id,
				'session_hash' => $session,
				'meta'         => Json::encode( array_slice( $meta, 0, 10 ) ),
				'created_at'   => $this->events->now(),
			)
		);
	}

	/**
	 * @return array<string, int|float>
	 */
	public function dashboard( int $days = 30 ): array {
		$opens = $this->events->countSince( 'editor_open', $days );
		$carts = $this->events->countSince( 'add_to_cart', $days );
		return array(
			'days'             => $days,
			'editor_opens'     => $opens,
			'designs_saved'    => $this->events->countSince( 'design_saved', $days ),
			'add_to_cart'      => $carts,
			'preflight_blocks' => $this->events->countSince( 'preflight_blocked', $days ),
			'conversion'       => $opens > 0 ? round( $carts / $opens * 100, 1 ) : 0.0,
			'designs_total'    => $this->designs->countByStatus( 'saved' ) + $this->designs->countByStatus( 'draft' ) + $this->designs->countByStatus( 'ordered' ),
			'orders_pending'   => $this->orders->countQueue( 'pending' ),
			'orders_ready'     => $this->orders->countQueue( 'ready' ),
		);
	}
}
