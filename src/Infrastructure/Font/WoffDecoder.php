<?php
/**
 * WOFF 1.0 to TrueType/OpenType conversion.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Font;

defined( 'ABSPATH' ) || exit;

/**
 * Unwraps a WOFF 1.0 file (zlib compressed sfnt tables) into the plain sfnt
 * the PDF embedder, GD and the outliner read. WOFF2 uses Brotli and a
 * transformed glyf table and is not decoded here (decode() returns null).
 */
final class WoffDecoder {

	public static function isWoff( string $data ): bool {
		return 'wOFF' === substr( $data, 0, 4 );
	}

	public static function isWoff2( string $data ): bool {
		return 'wOF2' === substr( $data, 0, 4 );
	}

	/** Largest unpacked font. */
	private const MAX_BYTES = 67108864;

	/** @return string|null sfnt bytes, or null for anything that is not a valid WOFF 1.0 file. */
	public static function decode( string $data ): ?string {
		if ( ! self::isWoff( $data ) || strlen( $data ) < 44 || ! function_exists( 'gzuncompress' ) ) {
			return null;
		}
		$header = unpack( 'Nsignature/Nflavor/Nlength/nnumTables/nreserved', substr( $data, 0, 16 ) );
		if ( false === $header ) {
			return null;
		}
		$count = (int) $header['numTables'];
		if ( $count < 1 || $count > 100 || 44 + 20 * $count > strlen( $data ) ) {
			return null;
		}
		$tables = array();
		$total  = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			$entry = unpack( 'a4tag/Noffset/NcompLength/NorigLength/NorigChecksum', substr( $data, 44 + 20 * $i, 20 ) );
			if ( false === $entry || (int) $entry['offset'] + (int) $entry['compLength'] > strlen( $data ) ) {
				return null;
			}
			$total += max( (int) $entry['origLength'], (int) $entry['compLength'] );
			if ( $total > self::MAX_BYTES ) {
				return null;
			}
			$raw = substr( $data, (int) $entry['offset'], (int) $entry['compLength'] );
			if ( (int) $entry['compLength'] < (int) $entry['origLength'] ) {
				$raw = @gzuncompress( $raw, (int) $entry['origLength'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A corrupt table simply fails the decode.
				if ( false === $raw ) {
					return null;
				}
			}
			if ( strlen( $raw ) !== (int) $entry['origLength'] ) {
				return null;
			}
			$tables[] = array(
				'tag'      => (string) $entry['tag'],
				'checksum' => (int) $entry['origChecksum'],
				'data'     => $raw,
			);
		}
		$entry_selector = (int) floor( log( $count, 2 ) );
		$search_range   = ( 2 ** $entry_selector ) * 16;
		$out            = pack( 'Nnnnn', (int) $header['flavor'], $count, $search_range, $entry_selector, $count * 16 - $search_range );
		$offset         = 12 + 16 * $count;
		$directory      = '';
		$body           = '';
		foreach ( $tables as $table ) {
			$length     = strlen( $table['data'] );
			$directory .= $table['tag'] . pack( 'NNN', $table['checksum'], $offset + strlen( $body ), $length );
			$body      .= $table['data'] . str_repeat( "\0", ( 4 - $length % 4 ) % 4 );
		}
		return $out . $directory . $body;
	}
}
