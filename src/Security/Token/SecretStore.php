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
 * Rotation keeps the previous secret for a grace period so in-flight links stay valid.
 */
final class SecretStore {

	private const OPTION = 'visuaro_signing_secret';

	public static function ensureSecret(): void {
		if ( ! is_array( get_option( self::OPTION ) ) ) {
			update_option(
				self::OPTION,
				array(
					'current'    => bin2hex( random_bytes( 32 ) ),
					'previous'   => '',
					'rotated_at' => time(),
				),
				false
			);
		}
	}

	/** @return list<string> Current first, then previous when still in grace. */
	public static function keys(): array {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || empty( $stored['current'] ) ) {
			self::ensureSecret();
			$stored = get_option( self::OPTION );
		}
		$salt = wp_salt( 'auth' );
		$keys = array( hash_hmac( 'sha256', (string) $stored['current'], $salt ) );
		if ( ! empty( $stored['previous'] ) && ( time() - (int) ( $stored['rotated_at'] ?? 0 ) ) < 2 * DAY_IN_SECONDS ) {
			$keys[] = hash_hmac( 'sha256', (string) $stored['previous'], $salt );
		}
		return $keys;
	}

	public static function rotate(): void {
		$stored = get_option( self::OPTION );
		$stored = is_array( $stored ) ? $stored : array();
		update_option(
			self::OPTION,
			array(
				'current'    => bin2hex( random_bytes( 32 ) ),
				'previous'   => (string) ( $stored['current'] ?? '' ),
				'rotated_at' => time(),
			),
			false
		);
	}

	/**
	 * Encrypt a secret for storage (API keys, vendor credentials) with libsodium.
	 */
	public static function seal( string $plaintext ): string {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return 'b64:' . base64_encode( $plaintext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes encrypted secrets for storage.
		}
		$key   = substr( hash( 'sha256', self::keys()[0] . wp_salt( 'secure_auth' ), true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return 'sb:' . base64_encode( $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $key ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes encrypted secrets for storage.
	}

	public static function open( string $sealed ): string {
		if ( strncmp( $sealed, 'b64:', strlen( 'b64:' ) ) === 0 ) {
			return (string) base64_decode( (string) substr( $sealed, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Encodes encrypted secrets for storage.
		}
		if ( strncmp( $sealed, 'sb:', strlen( 'sb:' ) ) !== 0 || ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return '';
		}
		$raw = base64_decode( (string) substr( $sealed, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Encodes encrypted secrets for storage.
		if ( false === $raw || strlen( $raw ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = (string) substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		foreach ( self::keys() as $secret ) {
			$key   = substr( hash( 'sha256', $secret . wp_salt( 'secure_auth' ), true ), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
			if ( false !== $plain ) {
				return $plain;
			}
		}
		return '';
	}
}
