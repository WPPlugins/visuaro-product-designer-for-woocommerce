<?php
/**
 * Signed URL generator and file server.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Storage;

use Visuaro\ProductDesigner\Security\Headers\SecurityHeaders;
use Visuaro\ProductDesigner\Security\Token\SignedToken;

defined( 'ABSPATH' ) || exit;

/**
 * Private files are served through a query endpoint carrying a signed,
 * expiring token that names the exact storage key and the required capability.
 */
final class SignedUrlGenerator {

	private SignedToken $tokens;
	private StorageManager $storage;
	public const QUERY_VAR = 'visuaro_file';

	public function __construct( SignedToken $tokens, StorageManager $storage ) {
		$this->tokens  = $tokens;
		$this->storage = $storage;
	}

	/**
	 * @param string $key        Storage key.
	 * @param string $filename   Download name shown to the user.
	 * @param int    $ttl        Seconds the link stays valid.
	 * @param string $capability Capability the requester must hold, empty for the owner check to be skipped (token is the secret).
	 */
	public function url( string $key, string $filename, int $ttl = HOUR_IN_SECONDS, string $capability = '', bool $inline = false ): string {
		$token = $this->tokens->create(
			'file',
			array(
				'k' => $key,
				'n' => $filename,
				'c' => $capability,
				'i' => $inline ? 1 : 0,
			),
			$ttl
		);
		return add_query_arg( self::QUERY_VAR, rawurlencode( $token ), home_url( '/' ) );
	}

	/**
	 * Handles the download request. Called on `init` when the query var is present.
	 */
	public function serve( string $token ): void {
		$claims = $this->tokens->verify( $token, 'file' );
		if ( null === $claims ) {
			status_header( 403 );
			nocache_headers();
			exit( 'Link expired or invalid.' );
		}
		$capability = (string) ( $claims['c'] ?? '' );
		if ( '' !== $capability && ! current_user_can( $capability ) ) {
			status_header( 403 );
			nocache_headers();
			exit( 'Insufficient permissions.' );
		}
		$key    = (string) ( $claims['k'] ?? '' );
		$driver = $this->storage->locate( $key );
		$path   = null;
		if ( null !== $driver ) {
			$name = (string) ( $claims['n'] ?? basename( $key ) );
			/**
			 * Filter whether downloads from cloud storage redirect to a short
			 * lived presigned bucket link instead of streaming through PHP.
			 *
			 * @since 1.2.0
			 * @param bool          $redirect Redirect.
			 * @param string        $key      Storage key.
			 * @param StorageDriver $driver   Driver holding the file.
			 */
			if ( $driver instanceof PresignedUrlDriver && apply_filters( 'visuaro/storage/redirect_downloads', true, $key, $driver ) ) {
				$direct = $driver->presignedUrl( $key, 5 * MINUTE_IN_SECONDS, $name, self::mimeFromExtension( pathinfo( $key, PATHINFO_EXTENSION ) ), (bool) ( $claims['i'] ?? false ) );
				if ( null !== $direct ) {
					nocache_headers();
					header( 'Referrer-Policy: no-referrer' );
					// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The store's own bucket, chosen in Settings, Cloud storage.
					wp_redirect( $direct, 302, 'Visuaro' );
					exit;
				}
			}
			$path = $driver->localPath( $key );
		}
		if ( null === $path ) {
			status_header( 404 );
			nocache_headers();
			exit( 'File not found.' );
		}
		$mime = self::mimeFromExtension( pathinfo( $path, PATHINFO_EXTENSION ) );
		( new SecurityHeaders() )->sendForFile( $mime, (string) ( $claims['n'] ?? basename( $path ) ), (int) filesize( $path ), (bool) ( $claims['i'] ?? false ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
	}

	public static function mimeFromExtension( string $extension ): string {
		switch ( strtolower( $extension ) ) {
			case 'png':
				return 'image/png';
			case 'jpg':
			case 'jpeg':
				return 'image/jpeg';
			case 'webp':
				return 'image/webp';
			case 'gif':
				return 'image/gif';
			case 'svg':
				return 'image/svg+xml';
			case 'pdf':
				return 'application/pdf';
			case 'zip':
				return 'application/zip';
			case 'ttf':
				return 'font/ttf';
			case 'otf':
				return 'font/otf';
			case 'woff':
				return 'font/woff';
			case 'woff2':
				return 'font/woff2';
			case 'json':
				return 'application/json';
			case 'tif':
			case 'tiff':
				return 'image/tiff';
			default:
				return 'application/octet-stream';
		}
	}
}
