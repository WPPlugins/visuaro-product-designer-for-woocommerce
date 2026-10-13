<?php
/**
 * Object level authorization for designs and assets.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Prevents IDOR: every design or asset access verifies the current actor
 * (user id, or guest token for anonymous shoppers) owns the record, unless
 * the actor holds a merchant capability.
 */
final class DesignPolicy {

	private GuestIdentity $guest;
	public function __construct( GuestIdentity $guest ) {
		$this->guest = $guest;
	}

	/**
	 * @param array<string, mixed> $record Design or asset row.
	 */
	public function canView( array $record ): bool {
		return $this->owns( $record ) || current_user_can( CapabilityMap::VIEW_ORDERS ) || current_user_can( CapabilityMap::MANAGE_TEMPLATES );
	}

	/**
	 * @param array<string, mixed> $record Design or asset row.
	 */
	public function canEdit( array $record ): bool {
		return $this->owns( $record ) || current_user_can( CapabilityMap::MANAGE_PRODUCTION );
	}

	/**
	 * @param array<string, mixed> $record Design or asset row.
	 */
	public function canDelete( array $record ): bool {
		return $this->canEdit( $record );
	}

	/**
	 * @param array<string, mixed> $record Row with user_id / owner_id and guest_token.
	 */
	public function owns( array $record ): bool {
		$owner   = (int) ( $record['user_id'] ?? $record['owner_id'] ?? 0 );
		$user_id = get_current_user_id();
		if ( $owner > 0 ) {
			return $owner === $user_id;
		}
		$guest = $this->guest->current();
		return null !== $guest && '' !== (string) ( $record['guest_token'] ?? '' ) && hash_equals( (string) $record['guest_token'], $guest );
	}

	/**
	 * @return array{user_id: int, guest_token: string|null}
	 */
	public function actor( bool $issue_guest = false ): array {
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			return array(
				'user_id'     => $user_id,
				'guest_token' => null,
			);
		}
		return array(
			'user_id'     => 0,
			'guest_token' => $issue_guest ? $this->guest->ensure() : $this->guest->current(),
		);
	}
}
