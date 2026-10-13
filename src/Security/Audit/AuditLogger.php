<?php
/**
 * Audit logger.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Audit;

use Visuaro\ProductDesigner\Database\Repositories\AuditLogRepository;
use Visuaro\ProductDesigner\Security\RateLimiter\RateLimiter;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

/**
 * Records who changed what. Diffs are computed as before/after key sets so
 * the log stays small and never stores whole documents.
 */
final class AuditLogger {

	private AuditLogRepository $repository;
	public function __construct( AuditLogRepository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * @param array<string, mixed>|null $before Previous state.
	 * @param array<string, mixed>|null $after  New state.
	 * @param string|int $subject_id
	 */
	public function record( string $action, string $subject_type, $subject_id, ?array $before = null, ?array $after = null ): void {
		$diff = null;
		if ( null !== $before || null !== $after ) {
			$diff = DiffBuilder::diff( $before ?? array(), $after ?? array() );
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$this->repository->insert(
			array(
				'actor_id'     => get_current_user_id(),
				'action'       => substr( $action, 0, 64 ),
				'subject_type' => substr( $subject_type, 0, 40 ),
				'subject_id'   => substr( (string) $subject_id, 0, 64 ),
				'diff'         => null === $diff ? null : Json::encode( $diff ),
				'ip'           => RateLimiter::clientIp(),
				'user_agent'   => substr( $agent, 0, 255 ),
				'created_at'   => $this->repository->now(),
			)
		);

		/**
		 * Fires after an audit entry is written.
		 *
		 * @since 1.0.0
		 * @param string     $action       Action.
		 * @param string     $subject_type Subject type.
		 * @param string|int $subject_id   Subject id.
		 * @param array|null $diff         Diff.
		 */
		do_action( 'visuaro/audit/recorded', $action, $subject_type, $subject_id, $diff );
	}
}
