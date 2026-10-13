<?php
/**
 * Security response headers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Headers;

defined( 'ABSPATH' ) || exit;

/**
 * Applied to the standalone editor page and to every file the plugin serves.
 * Themes control the product page, so headers there are the site's business.
 */
final class SecurityHeaders {

	public function sendForEditorPage( string $nonce ): void {
		if ( headers_sent() ) {
			return;
		}
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()' );
		header( 'Cross-Origin-Opener-Policy: same-origin' );
		header( 'Content-Security-Policy: ' . ( new ContentSecurityPolicy() )->forEditor( $nonce ) );
	}

	public function sendForFile( string $mime, string $filename, int $bytes, bool $inline ): void {
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Length: ' . $bytes );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cross-Origin-Resource-Policy: same-origin' );
		header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox" );
		$disposition = $inline && 'image/svg+xml' !== $mime ? 'inline' : 'attachment';
		header( 'Content-Disposition: ' . $disposition . '; filename="' . rawurlencode( $filename ) . '"' );
	}
}
