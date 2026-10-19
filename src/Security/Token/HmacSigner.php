<?php
/**
 * HMAC signing with key rotation.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Token;

defined( 'ABSPATH' ) || exit;

final class HmacSigner {

	public function sign( string $payload ): string {
		return hash_hmac( 'sha256', $payload, SecretStore::keys()[0] );
	}

	/**
	 * Constant time verification against the current key and the keys retired
	 * within the grace period (48 hours for links by default).
	 *
	 * @param int $grace Seconds a retired key keeps verifying.
	 */
	public function verify( string $payload, string $signature, int $grace = SecretStore::LINK_GRACE ): bool {
		foreach ( SecretStore::keys( $grace ) as $key ) {
			if ( hash_equals( hash_hmac( 'sha256', $payload, $key ), $signature ) ) {
				return true;
			}
		}
		return false;
	}
}
