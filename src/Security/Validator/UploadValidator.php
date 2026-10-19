<?php
/**
 * Upload validator.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Validator;

use Visuaro\ProductDesigner\Support\LocalFile;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Validates a customer or merchant upload end to end: PHP upload status,
 * size limit, real content type, allowlisted purpose and image dimensions.
 */
final class UploadValidator {

	private MagicByteValidator $magic;
	private DimensionValidator $dimensions;
	private int $max_bytes;
	/** @var array<string, list<string>> Mime types allowed per purpose. */
	private const PURPOSES = array(
		'image'    => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml', 'image/avif', 'image/tiff', 'image/heic' ),
		'font'     => array( 'font/ttf', 'font/otf', 'font/woff', 'font/woff2' ),
		'template' => array( 'application/zip' ),
		'mockup'   => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/svg+xml', 'image/avif', 'image/tiff', 'image/heic' ),
		'profile'  => array( 'application/octet-stream' ),
		'pdf'      => array( 'application/pdf' ),
		'clipart'  => array( 'image/jpeg', 'image/png', 'image/webp', 'image/svg+xml' ),
	);
	/**
	 * File name extensions accepted per purpose. The stored file always gets a
	 * random name and the extension of its detected content; this only refuses
	 * names that claim a type the purpose never accepts (for example .php).
	 *
	 * @var array<string, list<string>>
	 */
	private const EXTENSIONS = array(
		'image'    => array( 'jpg', 'jpeg', 'jpe', 'jfif', 'png', 'gif', 'webp', 'svg', 'avif', 'tif', 'tiff', 'heic', 'heif' ),
		'font'     => array( 'ttf', 'otf', 'woff', 'woff2' ),
		'template' => array( 'zip' ),
		'mockup'   => array( 'jpg', 'jpeg', 'jpe', 'jfif', 'png', 'gif', 'webp', 'svg', 'avif', 'tif', 'tiff', 'heic', 'heif' ),
		'profile'  => array( 'icc', 'icm' ),
		'pdf'      => array( 'pdf' ),
		'clipart'  => array( 'jpg', 'jpeg', 'jpe', 'png', 'webp', 'svg' ),
	);

	public function __construct( MagicByteValidator $magic, DimensionValidator $dimensions, int $max_bytes ) {
		$this->magic      = $magic;
		$this->dimensions = $dimensions;
		$this->max_bytes  = $max_bytes;
	}

	/**
	 * @param array<string, mixed> $file One entry of $_FILES.
	 * @return Result<array{path: string, mime: string, size: int, width: int, height: int, name: string}>
	 */
	public function validate( array $file, string $purpose ): Result {
		if ( ! isset( self::PURPOSES[ $purpose ] ) ) {
			return Result::fail( 'bad_purpose', 'Unknown upload purpose.' );
		}
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error ) {
			switch ( $error ) {
				case UPLOAD_ERR_INI_SIZE:
				case UPLOAD_ERR_FORM_SIZE:
					$message = __( 'The file is larger than the server allows (upload_max_filesize and post_max_size in PHP settings).', 'visuaro-product-designer-for-woocommerce' );
					break;
				case UPLOAD_ERR_NO_FILE:
					$message = __( 'No file was chosen.', 'visuaro-product-designer-for-woocommerce' );
					break;
				case UPLOAD_ERR_PARTIAL:
					$message = __( 'The upload was interrupted. Please try again.', 'visuaro-product-designer-for-woocommerce' );
					break;
				case UPLOAD_ERR_NO_TMP_DIR:
				case UPLOAD_ERR_CANT_WRITE:
					$message = __( 'The server could not store the upload (missing or read only temporary folder).', 'visuaro-product-designer-for-woocommerce' );
					break;
				default:
					$message = __( 'The upload failed. Please try again.', 'visuaro-product-designer-for-woocommerce' );
					break;
			}
			return Result::fail( 'upload_error', $message );
		}
		$path = (string) ( $file['tmp_name'] ?? '' );
		if ( '' === $path || ! is_uploaded_file( $path ) ) {
			return Result::fail( 'upload_error', 'Invalid upload.' );
		}
		if ( ! self::allowedName( (string) ( $file['name'] ?? '' ), $purpose ) ) {
			return Result::fail( 'file_type_not_allowed', 'This file type is not allowed.' );
		}
		$size = (int) filesize( $path );
		if ( $size <= 0 || $size > $this->max_bytes ) {
			return Result::fail( 'file_too_large', sprintf( 'Files may be at most %s MB.', number_format( $this->max_bytes / 1048576, 1 ) ) );
		}
		$mime = $this->magic->detect( $path );
		if ( 'profile' === $purpose ) {
			$mime = $this->looksLikeIcc( $path ) ? 'application/octet-stream' : null;
		}
		if ( null === $mime || ! in_array( $mime, self::PURPOSES[ $purpose ], true ) ) {
			return Result::fail( 'file_type_not_allowed', 'This file type is not allowed.' );
		}
		$width  = 0;
		$height = 0;
		if ( in_array( $purpose, array( 'image', 'mockup', 'clipart' ), true ) && 'image/svg+xml' !== $mime ) {
			$dims = $this->dimensions->check( $path );
			if ( $dims->isFail() ) {
				return $dims;
			}
			$width  = (int) $dims->value()['width'];
			$height = (int) $dims->value()['height'];
		}
		return Result::ok(
			array(
				'path'   => $path,
				'mime'   => $mime,
				'size'   => $size,
				'width'  => $width,
				'height' => $height,
				'name'   => (string) ( $file['name'] ?? '' ),
			)
		);
	}

	/**
	 * Validate a file already on disk (server generated), same checks minus the upload status.
	 *
	 * @return Result<array{path: string, mime: string, size: int, width: int, height: int, name: string}>
	 */
	public function validateLocal( string $path, string $name ): Result {
		$size = is_file( $path ) ? (int) filesize( $path ) : 0;
		if ( $size <= 0 || $size > max( $this->max_bytes, 40 * 1024 * 1024 ) ) {
			return Result::fail( 'file_too_large', 'The file is empty or too large.' );
		}
		$mime = $this->magic->detect( $path );
		if ( null === $mime || ! in_array( $mime, self::PURPOSES['image'], true ) ) {
			return Result::fail( 'file_type_not_allowed', 'This file type is not allowed.' );
		}
		$width  = 0;
		$height = 0;
		if ( 'image/svg+xml' !== $mime ) {
			$dims = $this->dimensions->check( $path );
			if ( $dims->isFail() ) {
				return $dims;
			}
			$width  = (int) $dims->value()['width'];
			$height = (int) $dims->value()['height'];
		}
		return Result::ok(
			array(
				'path'   => $path,
				'mime'   => $mime,
				'size'   => $size,
				'width'  => $width,
				'height' => $height,
				'name'   => $name,
			)
		);
	}

	/**
	 * Whether a client supplied file name is acceptable for the purpose: every
	 * extension in the name (so "photo.php.png" is refused) must be on the
	 * purpose's allow list. A name without an extension (a browser blob) passes;
	 * the content check decides.
	 */
	public static function allowedName( string $name, string $purpose ): bool {
		$allowed = self::EXTENSIONS[ $purpose ] ?? array();
		$base    = strtolower( basename( str_replace( '\\', '/', $name ) ) );
		$parts   = explode( '.', trim( $base, '.' ) );
		array_shift( $parts );
		foreach ( $parts as $extension ) {
			if ( '' !== $extension && ! in_array( $extension, $allowed, true ) && preg_match( '/^(php\d*|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp|exe|js|html?|htaccess|svgz)$/', $extension ) ) {
				return false;
			}
		}
		$last = end( $parts );
		return false === $last || '' === $last || in_array( $last, $allowed, true );
	}

	private function looksLikeIcc( string $path ): bool {
		$head = LocalFile::head( $path, 40 );
		if ( null === $head ) {
			return false;
		}
		return strlen( $head ) >= 40 && 'acsp' === (string) substr( $head, 36, 4 );
	}
}
