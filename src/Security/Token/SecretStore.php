<?php
/**
 * Signing secret storage.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Token;

defined( 'ABSPATH' ) || exit;

/**
 * The HMAC secret is random per site and combined with the WordPress AUTH
 * salt, so neither a database dump nor wp-config.php alone reveals it.
 * Rotation keeps the previous secret for a grace period so in-flight links
 * stay valid, and keeps every retired secret for longer lived values such as
 * the 90 day guest cookie.
 *
 * Stored credentials (API keys, storage and vendor secrets, webhook secrets)
 * are encrypted with a separate encryption key that rotation never changes,
 * so rotating the signing secret cannot make them unreadable. Values sealed
 * before that key existed are still opened with any secret the site has used.
 *
 * The encryption key is combined with the SECURE_AUTH salt. Sites that rotate
 * their WordPress salts can define VISUARO_ENCRYPTION_KEY in wp-config.php
 * so stored credentials survive a salt change; without it, changing the salt
 * means re-entering the stored keys (sealedValuesReadable() detects this).
 */
final class SecretStore {

	private const OPTION = 'visuaro_signing_secret';

	/** Grace period for signed links after a rotation. */
	public const LINK_GRACE = 2 * DAY_IN_SECONDS;

	/** Retired secrets kept for verification and for opening legacy sealed values. */
	private const MAX_HISTORY = 50;

	/** Prefix of values sealed with the long lived encryption key. */
	private const V2 = 'sb:2.';

	/** Known plaintext sealed at setup, used to detect a changed salt or key. */
	private const CANARY = 'visuaro-canary';

	public static function ensureSecret(): void {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || empty( $stored['current'] ) ) {
			update_option(
				self::OPTION,
				array(
					'current'    => bin2hex( random_bytes( 32 ) ),
					'previous'   => '',
					'rotated_at' => time(),
					'enc'        => bin2hex( random_bytes( 32 ) ),
					'history'    => array(),
				),
				false
			);
			self::stored();
			return;
		}
		if ( empty( $stored['enc'] ) || ! isset( $stored['history'] ) || empty( $stored['canary'] ) ) {
			self::stored();
		}
	}

	/**
	 * The stored option, upgraded in place when an older install lacks the
	 * encryption key, the history or the canary.
	 *
	 * @return array{current: string, previous: string, rotated_at: int, enc: string, history: list<array{secret: string, retired_at: int}>, canary?: string}
	 */
	private static function stored(): array {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || empty( $stored['current'] ) ) {
			$stored = array(
				'current'    => bin2hex( random_bytes( 32 ) ),
				'previous'   => '',
				'rotated_at' => time(),
			);
			$dirty  = true;
		} else {
			$dirty = false;
		}
		if ( empty( $stored['enc'] ) || ! is_string( $stored['enc'] ) ) {
			$stored['enc'] = bin2hex( random_bytes( 32 ) );
			$dirty         = true;
		}
		if ( ! isset( $stored['history'] ) || ! is_array( $stored['history'] ) ) {
			$stored['history'] = array();
			if ( ! empty( $stored['previous'] ) ) {
				$stored['history'][] = array(
					'secret'     => (string) $stored['previous'],
					'retired_at' => (int) ( $stored['rotated_at'] ?? time() ),
				);
			}
			$dirty = true;
		}
		if ( empty( $stored['canary'] ) && function_exists( 'sodium_crypto_secretbox' ) ) {
			$stored['canary'] = self::sealWith( self::CANARY, self::encryptionKey( (string) $stored['enc'], self::saltMaterial() ) );
			$dirty            = true;
		}
		if ( $dirty ) {
			update_option( self::OPTION, $stored, false );
		}
		/** @var array{current: string, previous: string, rotated_at: int, enc: string, history: list<array{secret: string, retired_at: int}>, canary?: string} $stored */
		return $stored;
	}

	/**
	 * HMAC keys: current first, then retired secrets still inside the grace period.
	 *
	 * @param int $grace Seconds a retired secret keeps verifying. Signed links use 48 hours; the guest cookie uses its own lifetime.
	 * @return list<string>
	 */
	public static function keys( int $grace = self::LINK_GRACE ): array {
		$stored = self::stored();
		$salt   = wp_salt( 'auth' );
		$keys   = array( hash_hmac( 'sha256', (string) $stored['current'], $salt ) );
		$now    = time();
		foreach ( $stored['history'] as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['secret'] ) && ( $now - (int) ( $entry['retired_at'] ?? 0 ) ) < $grace ) {
				$keys[] = hash_hmac( 'sha256', (string) $entry['secret'], $salt );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Replace the signing secret. Signed links stay valid for 48 hours, guest
	 * cookies for their own lifetime, and stored credentials are not affected.
	 */
	public static function rotate(): void {
		$stored  = self::stored();
		$history = $stored['history'];
		array_unshift(
			$history,
			array(
				'secret'     => (string) $stored['current'],
				'retired_at' => time(),
			)
		);
		$stored['history']    = array_slice( $history, 0, self::MAX_HISTORY );
		$stored['previous']   = (string) $stored['current'];
		$stored['current']    = bin2hex( random_bytes( 32 ) );
		$stored['rotated_at'] = time();
		update_option( self::OPTION, $stored, false );
	}

	/**
	 * Encrypt a secret for storage (API keys, vendor credentials) with libsodium.
	 * The key does not depend on the signing secret, so rotation never breaks it.
	 */
	public static function seal( string $plaintext ): string {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return 'b64:' . base64_encode( $plaintext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes encrypted secrets for storage.
		}
		$stored = self::stored();
		return self::sealWith( $plaintext, self::encryptionKey( (string) $stored['enc'], self::saltMaterial() ) );
	}

	public static function open( string $sealed ): string {
		if ( strncmp( $sealed, 'b64:', strlen( 'b64:' ) ) === 0 ) {
			return (string) base64_decode( (string) substr( $sealed, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Encodes encrypted secrets for storage.
		}
		if ( strncmp( $sealed, 'sb:', strlen( 'sb:' ) ) !== 0 || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		$stored = self::stored();
		if ( strncmp( $sealed, self::V2, strlen( self::V2 ) ) === 0 ) {
			foreach ( self::saltCandidates() as $material ) {
				$plain = self::openWith( (string) substr( $sealed, strlen( self::V2 ) ), self::encryptionKey( (string) $stored['enc'], $material ) );
				if ( null !== $plain ) {
					return $plain;
				}
			}
			return '';
		}
		// Legacy format: keyed by whichever signing secret was current when it was sealed.
		$salt    = wp_salt( 'auth' );
		$secrets = array( (string) $stored['current'] );
		foreach ( $stored['history'] as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['secret'] ) ) {
				$secrets[] = (string) $entry['secret'];
			}
		}
		foreach ( array_unique( $secrets ) as $secret ) {
			$key   = substr( hash( 'sha256', hash_hmac( 'sha256', $secret, $salt ) . wp_salt( 'secure_auth' ), true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
			$plain = self::openWith( (string) substr( $sealed, 3 ), $key );
			if ( null !== $plain ) {
				return $plain;
			}
		}
		return '';
	}

	/**
	 * False when values sealed on this site can no longer be decrypted, which
	 * happens when the WordPress salts or VISUARO_ENCRYPTION_KEY changed.
	 * The stored keys then have to be entered again.
	 */
	public static function sealedValuesReadable(): bool {
		$stored = self::stored();
		if ( empty( $stored['canary'] ) ) {
			return true;
		}
		return self::CANARY === self::open( (string) $stored['canary'] );
	}

	private static function sealWith( string $plaintext, string $key ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::V2 . base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes encrypted secrets for storage.
	}

	private static function openWith( string $encoded, string $key ): ?string {
		$raw = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Encodes encrypted secrets for storage.
		if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open( (string) substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), (string) substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
		return false === $plain ? null : $plain;
	}

	private static function encryptionKey( string $enc, string $material ): string {
		return substr( hash_hmac( 'sha256', 'visuaro-seal-v2|' . $enc, $material, true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * The site secret combined with the encryption key: VISUARO_ENCRYPTION_KEY
	 * when defined (survives salt changes), otherwise the SECURE_AUTH salt.
	 */
	private static function saltMaterial(): string {
		if ( defined( 'VISUARO_ENCRYPTION_KEY' ) && is_string( constant( 'VISUARO_ENCRYPTION_KEY' ) ) && '' !== constant( 'VISUARO_ENCRYPTION_KEY' ) ) {
			return (string) constant( 'VISUARO_ENCRYPTION_KEY' );
		}
		return wp_salt( 'secure_auth' );
	}

	/**
	 * Key material to try when opening: the active one, then the salt, so
	 * values sealed before VISUARO_ENCRYPTION_KEY was added still open.
	 *
	 * @return list<string>
	 */
	private static function saltCandidates(): array {
		return array_values( array_unique( array( self::saltMaterial(), wp_salt( 'secure_auth' ) ) ) );
	}
}
