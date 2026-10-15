<?php
/**
 * Lossless metadata stripping.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Image;

defined( 'ABSPATH' ) || exit;

/**
 * Removes EXIF, XMP, IPTC, GPS and text chunks by rewriting the container
 * (JPEG segments, PNG chunks) without touching the compressed pixel data,
 * so quality is preserved exactly. The ICC profile is kept when requested.
 *
 * Because the file is walked structurally, trailing data after the image
 * (polyglot payloads) is discarded as a side effect.
 */
final class MetadataStripper {

	/**
	 * @return string|null Rewritten bytes, or null when the structure is invalid.
	 */
	public function strip( string $bytes, string $mime, bool $keep_icc = true ): ?string {
		switch ( $mime ) {
			case 'image/jpeg':
				return $this->jpeg( $bytes, $keep_icc );
			case 'image/png':
				return $this->png( $bytes, $keep_icc );
			default:
				return $bytes;
		}
	}

	private function jpeg( string $bytes, bool $keep_icc ): ?string {
		$length = strlen( $bytes );
		if ( $length < 4 || "\xFF\xD8" !== substr( $bytes, 0, 2 ) ) {
			return null;
		}
		$out    = "\xFF\xD8";
		$offset = 2;
		while ( $offset < $length ) {
			if ( "\xFF" !== $bytes[ $offset ] ) {
				return null;
			}
			$marker = ord( $bytes[ $offset + 1 ] ?? "\x00" );
			if ( 0xD8 === $marker || ( $marker >= 0xD0 && $marker <= 0xD7 ) || 0x01 === $marker ) {
				$out    .= substr( $bytes, $offset, 2 );
				$offset += 2;
				continue;
			}
			if ( 0xD9 === $marker ) {
				return $out . "\xFF\xD9";
			}
			if ( $offset + 4 > $length ) {
				return null;
			}
			$segment_length = unpack( 'n', (string) substr( $bytes, $offset + 2, 2 ) )[1];
			$segment        = (string) substr( $bytes, $offset, 2 + $segment_length );
			if ( strlen( $segment ) !== 2 + $segment_length ) {
				return null;
			}
			$is_app   = $marker >= 0xE0 && $marker <= 0xEF;
			$is_com   = 0xFE === $marker;
			$is_jfif  = 0xE0 === $marker && strncmp( (string) substr( $segment, 4 ), "JFIF\x00", strlen( "JFIF\x00" ) ) === 0;
			$is_icc   = 0xE2 === $marker && strncmp( (string) substr( $segment, 4 ), "ICC_PROFILE\x00", strlen( "ICC_PROFILE\x00" ) ) === 0;
			$is_adobe = 0xEE === $marker && strncmp( (string) substr( $segment, 4 ), 'Adobe', strlen( 'Adobe' ) ) === 0;
			if ( ( $is_app && ! $is_jfif && ! $is_adobe && ! ( $is_icc && $keep_icc ) ) || $is_com ) {
				$offset += 2 + $segment_length;
				continue;
			}
			$out    .= $segment;
			$offset += 2 + $segment_length;
			if ( 0xDA === $marker ) {
				$end = strrpos( $bytes, "\xFF\xD9" );
				if ( false === $end || $end < $offset ) {
					return null;
				}
				return $out . substr( $bytes, $offset, $end - $offset ) . "\xFF\xD9";
			}
		}
		return null;
	}

	private function png( string $bytes, bool $keep_icc ): ?string {
		$signature = "\x89PNG\r\n\x1A\n";
		if ( strncmp( $bytes, $signature, strlen( $signature ) ) !== 0 ) {
			return null;
		}
		$drop = array( 'tEXt', 'zTXt', 'iTXt', 'eXIf', 'tIME', 'dSIG' );
		if ( ! $keep_icc ) {
			$drop[] = 'iCCP';
		}
		$out    = $signature;
		$offset = 8;
		$length = strlen( $bytes );
		while ( $offset + 12 <= $length ) {
			$chunk_length = unpack( 'N', (string) substr( $bytes, $offset, 4 ) )[1];
			$type         = (string) substr( $bytes, $offset + 4, 4 );
			$total        = 12 + $chunk_length;
			if ( $offset + $total > $length || ! preg_match( '/^[A-Za-z]{4}$/', $type ) ) {
				return null;
			}
			$chunk = (string) substr( $bytes, $offset, $total );
			if ( ! in_array( $type, $drop, true ) ) {
				$crc = unpack( 'N', (string) substr( $chunk, 8 + $chunk_length, 4 ) )[1];
				if ( $crc !== crc32( (string) substr( $chunk, 4, 4 + $chunk_length ) ) ) {
					return null;
				}
				$out .= $chunk;
			}
			$offset += $total;
			if ( 'IEND' === $type ) {
				return $out;
			}
		}
		return null;
	}
}
