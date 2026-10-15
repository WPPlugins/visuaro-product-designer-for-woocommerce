<?php
/**
 * File type detection by content.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Validator;

use Visuaro\ProductDesigner\Support\LocalFile;

defined( 'ABSPATH' ) || exit;

/**
 * Detects the real file type from leading bytes (and a fileinfo cross check),
 * never from the extension or the client supplied Content-Type.
 */
final class MagicByteValidator {

	/**
	 * @return string|null Canonical mime type or null when unrecognised.
	 */
	public function detect( string $path ): ?string {
		$head = LocalFile::head( $path, 512 );
		if ( null === $head ) {
			return null;
		}
		$signature = $this->fromSignature( $head );
		if ( null === $signature ) {
			return null;
		}
		$finfo = function_exists( 'finfo_open' ) ? finfo_open( FILEINFO_MIME_TYPE ) : false;
		if ( false !== $finfo ) {
			$reported = (string) finfo_file( $finfo, $path );
			finfo_close( $finfo );
			if ( ! $this->agrees( $signature, $reported ) ) {
				return null;
			}
		}
		return $signature;
	}

	private function fromSignature( string $head ): ?string {
		$map = array(
			"\xFF\xD8\xFF"      => 'image/jpeg',
			"\x89PNG\r\n\x1A\n" => 'image/png',
			'GIF87a'            => 'image/gif',
			'GIF89a'            => 'image/gif',
			'%PDF-'             => 'application/pdf',
			"\x00\x01\x00\x00"  => 'font/ttf',
			'true'              => 'font/ttf',
			'OTTO'              => 'font/otf',
			'wOFF'              => 'font/woff',
			'wOF2'              => 'font/woff2',
			"PK\x03\x04"        => 'application/zip',
			"II*\x00"           => 'image/tiff',
			"MM\x00*"           => 'image/tiff',
		);
		foreach ( $map as $magic => $mime ) {
			if ( strncmp( $head, $magic, strlen( $magic ) ) === 0 ) {
				return $mime;
			}
		}
		if ( strncmp( $head, 'RIFF', strlen( 'RIFF' ) ) === 0 && 'WEBP' === (string) substr( $head, 8, 4 ) ) {
			return 'image/webp';
		}
		if ( 'ftyp' === (string) substr( $head, 4, 4 ) && in_array( substr( $head, 8, 4 ), array( 'avif', 'avis' ), true ) ) {
			return 'image/avif';
		}
		if ( 'ftyp' === (string) substr( $head, 4, 4 ) && in_array( substr( $head, 8, 4 ), array( 'heic', 'heix', 'mif1' ), true ) ) {
			return 'image/heic';
		}
		if ( preg_match( '/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*<svg[\s>]/is', $head ) ) {
			return 'image/svg+xml';
		}
		return null;
	}

	private function agrees( string $detected, string $reported ): bool {
		$compatible = array(
			'image/svg+xml'   => array( 'image/svg+xml', 'text/plain', 'text/xml', 'application/xml', 'text/html' ),
			'font/ttf'        => array( 'font/ttf', 'font/sfnt', 'application/font-sfnt', 'application/x-font-ttf', 'application/octet-stream', 'font/otf' ),
			'font/otf'        => array( 'font/otf', 'font/sfnt', 'application/font-sfnt', 'application/vnd.ms-opentype', 'application/octet-stream' ),
			'font/woff'       => array( 'font/woff', 'application/font-woff', 'application/octet-stream' ),
			'font/woff2'      => array( 'font/woff2', 'application/octet-stream' ),
			'application/zip' => array( 'application/zip', 'application/octet-stream', 'application/x-zip-compressed' ),
			'image/avif'      => array( 'image/avif', 'application/octet-stream', 'video/mp4' ),
			'image/heic'      => array( 'image/heic', 'image/heif', 'application/octet-stream' ),
		);
		if ( $detected === $reported ) {
			return true;
		}
		return in_array( $reported, $compatible[ $detected ] ?? array(), true );
	}
}
