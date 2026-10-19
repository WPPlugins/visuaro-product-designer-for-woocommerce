<?php
/**
 * Reads one entry of $_FILES as a sanitized array.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Admin forms post files to admin.php. This turns the raw $_FILES entry into
 * the array UploadValidator expects, with every key sanitized and the
 * temporary path confirmed as a genuine PHP upload. The caller must have
 * verified the nonce and capability first.
 */
final class UploadedFile {

	/**
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int}|null Null when no file was posted.
	 */
	public static function read( string $field ): ?array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The calling screen verified the nonce before reading the upload.
		if ( ! isset( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
			return null;
		}
		$name     = isset( $_FILES[ $field ]['name'] ) && is_string( $_FILES[ $field ]['name'] ) ? sanitize_file_name( wp_unslash( $_FILES[ $field ]['name'] ) ) : '';
		$type     = isset( $_FILES[ $field ]['type'] ) && is_string( $_FILES[ $field ]['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES[ $field ]['type'] ) ) : '';
		$tmp_name = isset( $_FILES[ $field ]['tmp_name'] ) && is_string( $_FILES[ $field ]['tmp_name'] ) ? sanitize_text_field( $_FILES[ $field ]['tmp_name'] ) : '';
		$error    = isset( $_FILES[ $field ]['error'] ) ? absint( $_FILES[ $field ]['error'] ) : UPLOAD_ERR_NO_FILE;
		$size     = isset( $_FILES[ $field ]['size'] ) ? absint( $_FILES[ $field ]['size'] ) : 0;
		// phpcs:enable

		// Only a file PHP itself received in this request is accepted.
		if ( UPLOAD_ERR_OK === $error && ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) ) {
			$error = UPLOAD_ERR_NO_FILE;
		}
		return array(
			'name'     => $name,
			'type'     => $type,
			'tmp_name' => $tmp_name,
			'error'    => $error,
			'size'     => $size,
		);
	}

	/**
	 * Every file of a multiple file field (name="field[]"), each read like read().
	 *
	 * @return list<array{name: string, type: string, tmp_name: string, error: int, size: int}> Empty when no file was posted.
	 */
	public static function readMany( string $field ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The calling screen verified the nonce before reading the upload.
		if ( ! isset( $_FILES[ $field ]['name'] ) || ! is_array( $_FILES[ $field ]['name'] ) ) {
			$single = self::read( $field );
			return null === $single || UPLOAD_ERR_NO_FILE === $single['error'] ? array() : array( $single );
		}
		$out = array();
		foreach ( array_keys( $_FILES[ $field ]['name'] ) as $index ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the array keys are read here; each value is sanitized below.
			$name     = isset( $_FILES[ $field ]['name'][ $index ] ) && is_string( $_FILES[ $field ]['name'][ $index ] ) ? sanitize_file_name( wp_unslash( $_FILES[ $field ]['name'][ $index ] ) ) : '';
			$type     = isset( $_FILES[ $field ]['type'][ $index ] ) && is_string( $_FILES[ $field ]['type'][ $index ] ) ? sanitize_mime_type( wp_unslash( $_FILES[ $field ]['type'][ $index ] ) ) : '';
			$tmp_name = isset( $_FILES[ $field ]['tmp_name'][ $index ] ) && is_string( $_FILES[ $field ]['tmp_name'][ $index ] ) ? sanitize_text_field( $_FILES[ $field ]['tmp_name'][ $index ] ) : '';
			$error    = isset( $_FILES[ $field ]['error'][ $index ] ) ? absint( $_FILES[ $field ]['error'][ $index ] ) : UPLOAD_ERR_NO_FILE;
			$size     = isset( $_FILES[ $field ]['size'][ $index ] ) ? absint( $_FILES[ $field ]['size'][ $index ] ) : 0;
			if ( UPLOAD_ERR_NO_FILE === $error ) {
				continue;
			}
			if ( UPLOAD_ERR_OK === $error && ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) ) {
				$error = UPLOAD_ERR_NO_FILE;
			}
			$out[] = array(
				'name'     => $name,
				'type'     => $type,
				'tmp_name' => $tmp_name,
				'error'    => $error,
				'size'     => $size,
			);
		}
		// phpcs:enable
		return $out;
	}
}
