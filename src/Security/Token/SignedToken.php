<?php
/**
 * Signed, expiring, URL safe tokens.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Token;

use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Str;

defined( 'ABSPATH' ) || exit;

/**
 * Format: base64url(json payload) . "." . hex hmac. The payload always carries
 * a purpose and an expiry, so a token minted for one endpoint can never be
 * replayed against another.
 */
final class SignedToken {

	private HmacSigner $signer;
	public function __construct( HmacSigner $signer ) {
		$this->signer = $signer;
	}

	/**
	 * @param array<string, mixed> $claims Claims.
	 */
	public function create( string $purpose, array $claims, int $ttl_seconds ): string {
		$payload = Json::encode(
			array_merge(
				$claims,
				array(
					'p'   => $purpose,
					'exp' => time() + max( 1, $ttl_seconds ),
				)
			)
		);
		$encoded = Str::base64UrlEncode( $payload );
		return $encoded . '.' . $this->signer->sign( $encoded );
	}

	/**
	 * @return array<string, mixed>|null Claims when valid and unexpired.
	 */
	public function verify( string $token, string $purpose ): ?array {
		if ( strlen( $token ) > 4096 || 1 !== substr_count( $token, '.' ) ) {
			return null;
		}
		list( $encoded, $signature ) = explode( '.', $token, 2 );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $signature ) || ! $this->signer->verify( $encoded, $signature ) ) {
			return null;
		}
		$raw = Str::base64UrlDecode( $encoded );
		if ( false === $raw ) {
			return null;
		}
		$claims = Json::decode( $raw );
		if ( null === $claims || ( $claims['p'] ?? '' ) !== $purpose || (int) ( $claims['exp'] ?? 0 ) < time() ) {
			return null;
		}
		return $claims;
	}
}
