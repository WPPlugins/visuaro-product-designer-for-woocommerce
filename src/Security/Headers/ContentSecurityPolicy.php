<?php
/**
 * Content Security Policy builder.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Headers;

defined( 'ABSPATH' ) || exit;

final class ContentSecurityPolicy {

	public function forEditor( string $nonce ): string {
		$site      = wp_parse_url( home_url(), PHP_URL_HOST ) ?: '';
		$connect   = array( "'self'" );
		$img       = array( "'self'", 'data:', 'blob:' );
		$font      = array( "'self'", 'data:' );
		$style     = array( "'self'", "'unsafe-inline'" );
		$directive = array(
			'default-src'     => array( "'self'" ),
			'script-src'      => array( "'self'", "'nonce-{$nonce}'" ),
			'style-src'       => $style,
			'img-src'         => $img,
			'font-src'        => $font,
			'connect-src'     => $connect,
			'worker-src'      => array( "'self'", 'blob:' ),
			'object-src'      => array( "'none'" ),
			'base-uri'        => array( "'self'" ),
			'form-action'     => array( "'self'" ),
			'frame-ancestors' => array( "'self'" ),
		);
		/**
		 * Filter CSP directives for the standalone editor page.
		 *
		 * @since 1.0.0
		 * @param array<string, list<string>> $directive Directives.
		 * @param string                      $site      Site host.
		 */
		$directive = (array) apply_filters( 'visuaro/security/csp', $directive, $site );
		$parts     = array();
		foreach ( $directive as $name => $sources ) {
			$parts[] = $name . ' ' . implode( ' ', array_map( 'strval', (array) $sources ) );
		}
		return implode( '; ', $parts );
	}
}
