<?php
/**
 * TrueType subsetter for PDF embedding.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Font;

defined( 'ABSPATH' ) || exit;

/**
 * Produces a subset that keeps the original glyph ids (so Identity-H text
 * strings stay valid) but zeroes every unused glyph's outline. The glyf table
 * is usually 80 to 95 percent of a font, so this shrinks embedded fonts by
 * roughly that much while staying a valid TrueType file.
 */
final class TtfSubsetter {

	/** @var list<string> Tables copied verbatim when present. */
	private const KEEP = array( 'cmap', 'cvt ', 'fpgm', 'head', 'hhea', 'hmtx', 'maxp', 'name', 'OS/2', 'post', 'prep' );

	/**
	 * @param array<int, bool> $used Glyph ids to keep.
	 * @return string|null Subset font bytes, or null when the font is not glyf based.
	 */
	public function subset( TtfParser $font, array $used ): ?string {
		$tables = $font->tables();
		if ( ! isset( $tables['glyf'], $tables['loca'], $tables['head'], $tables['maxp'] ) ) {
			return null;
		}
		$data       = $font->raw();
		$head       = $tables['head']['offset'];
		$long       = 1 === $font->readS16( $head + 50 );
		$num_glyphs = $font->readU16( $tables['maxp']['offset'] + 4 );
		$loca       = $tables['loca']['offset'];
		$glyf       = $tables['glyf']['offset'];
		$used[0]    = true;

		$offsets = array();
		for ( $i = 0; $i <= $num_glyphs; $i++ ) {
			$offsets[ $i ] = $long ? $font->readU32( $loca + $i * 4 ) : $font->readU16( $loca + $i * 2 ) * 2;
		}
		$this->addComponents( $font, $used, $offsets, $glyf, $num_glyphs );

		$new_glyf = '';
		$new_loca = array();
		for ( $i = 0; $i < $num_glyphs; $i++ ) {
			$new_loca[ $i ] = strlen( $new_glyf );
			if ( ! empty( $used[ $i ] ) ) {
				$length = $offsets[ $i + 1 ] - $offsets[ $i ];
				if ( $length > 0 ) {
					$new_glyf .= substr( $data, $glyf + $offsets[ $i ], $length );
					if ( strlen( $new_glyf ) % 4 ) {
						$new_glyf .= str_repeat( "\0", 4 - strlen( $new_glyf ) % 4 );
					}
				}
			}
		}
		$new_loca[ $num_glyphs ] = strlen( $new_glyf );
		$loca_long               = strlen( $new_glyf ) > 0x1FFFE;
		$loca_data               = '';
		foreach ( $new_loca as $offset ) {
			$loca_data .= $loca_long ? pack( 'N', $offset ) : pack( 'n', intdiv( $offset, 2 ) );
		}
		$head_data = (string) substr( $data, $head, $tables['head']['length'] );
		$head_data = substr_replace( $head_data, pack( 'n', $loca_long ? 1 : 0 ), 50, 2 );
		$head_data = substr_replace( $head_data, pack( 'N', 0 ), 8, 4 );

		$out_tables = array(
			'glyf' => $new_glyf,
			'loca' => $loca_data,
			'head' => $head_data,
		);
		foreach ( self::KEEP as $tag ) {
			if ( 'head' !== $tag && isset( $tables[ $tag ] ) ) {
				$out_tables[ $tag ] = (string) substr( $data, $tables[ $tag ]['offset'], $tables[ $tag ]['length'] );
			}
		}
		return $this->assemble( $out_tables );
	}

	/**
	 * Composite glyphs reference other glyphs; those must be kept too.
	 *
	 * @param array<int, bool> $used    Used ids (by reference).
	 * @param list<int>        $offsets Loca offsets.
	 */
	private function addComponents( TtfParser $font, array &$used, array $offsets, int $glyf, int $num_glyphs ): void {
		$queue = array_keys( $used );
		while ( array() !== $queue ) {
			$gid = (int) array_pop( $queue );
			if ( $gid < 0 || $gid >= $num_glyphs || $offsets[ $gid + 1 ] - $offsets[ $gid ] < 10 ) {
				continue;
			}
			$start = $glyf + $offsets[ $gid ];
			if ( $font->readS16( $start ) >= 0 ) {
				continue;
			}
			$pos = $start + 10;
			do {
				$flags     = $font->readU16( $pos );
				$component = $font->readU16( $pos + 2 );
				if ( empty( $used[ $component ] ) ) {
					$used[ $component ] = true;
					$queue[]            = $component;
				}
				$pos += 4 + ( ( $flags & 0x0001 ) ? 4 : 2 );
				if ( $flags & 0x0008 ) {
					$pos += 2;
				} elseif ( $flags & 0x0040 ) {
					$pos += 4;
				} elseif ( $flags & 0x0080 ) {
					$pos += 8;
				}
			} while ( $flags & 0x0020 );
		}
	}

	/**
	 * @param array<string, string> $tables Tag to bytes.
	 */
	private function assemble( array $tables ): string {
		ksort( $tables );
		$count  = count( $tables );
		$search = 0;
		$entry  = 1;
		while ( $entry * 2 <= $count ) {
			$entry *= 2;
			++$search;
		}
		$header = pack( 'N', 0x00010000 ) . pack( 'nnnn', $count, $entry * 16, $search, $count * 16 - $entry * 16 );
		$offset = 12 + $count * 16;
		$dir    = '';
		$body   = '';
		foreach ( $tables as $tag => $bytes ) {
			$padded = $bytes . str_repeat( "\0", ( 4 - strlen( $bytes ) % 4 ) % 4 );
			$dir   .= str_pad( $tag, 4 ) . pack( 'N', $this->checksum( $padded ) ) . pack( 'N', $offset + strlen( $body ) ) . pack( 'N', strlen( $bytes ) );
			$body  .= $padded;
		}
		$font        = $header . $dir . $body;
		$head_offset = null;
		$pos         = 12;
		foreach ( array_keys( $tables ) as $tag ) {
			if ( 'head' === $tag ) {
				$head_offset = unpack( 'N', (string) substr( $font, $pos + 8, 4 ) )[1];
			}
			$pos += 16;
		}
		if ( null !== $head_offset ) {
			$adjust = ( 0xB1B0AFBA - $this->checksum( $font ) ) & 0xFFFFFFFF;
			$font   = substr_replace( $font, pack( 'N', $adjust ), $head_offset + 8, 4 );
		}
		return $font;
	}

	private function checksum( string $data ): int {
		$sum   = 0;
		$data .= str_repeat( "\0", ( 4 - strlen( $data ) % 4 ) % 4 );
		foreach ( unpack( 'N*', $data ) as $word ) {
			$sum = ( $sum + $word ) & 0xFFFFFFFF;
		}
		return $sum;
	}
}
