<?php
/**
 * Guest identity cookie.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Policy;

use Visuaro\ProductDesigner\Security\Token\HmacSigner;

defined( 'ABSPATH' ) || exit;

/**
 * Guests get a random token in a signed, HttpOnly cookie. Designs and uploads
 * are tied to the token, and claimed by the account on login or registration.
 * The cookie is only set when a guest first saves something, so cached pages
 * are never split by it.
 */
final class GuestIdentity {

	private HmacSigner $signer;
	public const COOKIE = 'visuaro_guest';

	/** Cookie lifetime; a signing secret rotation keeps verifying cookies issued before it for this long. */
	public const LIFETIME = 90 * DAY_IN_SECONDS;

	private ?string $token = null;

	public function __construct( HmacSigner $signer ) {
		$this->signer = $signer;
	}

	/**
	 * Current guest token, or null when none has been issued or it is tampered.
	 */
	public function current(): ?string {
		if ( null !== $this->token ) {
			return $this->token;
		}
		$raw = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( ! preg_match( '/^([a-f0-9]{32})\.([a-f0-9]{64})$/', $raw, $m ) ) {
			return null;
		}
		if ( ! $this->signer->verify( 'guest:' . $m[1], $m[2], self::LIFETIME ) ) {
			return null;
		}
		$this->token = hash( 'sha256', $m[1] );
		return $this->token;
	}

	/**
	 * Return the existing token or mint a new one and send the cookie.
	 */
	public function ensure(): string {
		$existing = $this->current();
		if ( null !== $existing ) {
			return $existing;
		}
		$random = bin2hex( random_bytes( 16 ) );
		$value  = $random . '.' . $this->signer->sign( 'guest:' . $random );
		if ( ! headers_sent() ) {
			setcookie(
				self::COOKIE,
				$value,
				array(
					'expires'  => time() + self::LIFETIME,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		$_COOKIE[ self::COOKIE ] = $value;
		$this->token             = hash( 'sha256', $random );
		return $this->token;
	}
}
