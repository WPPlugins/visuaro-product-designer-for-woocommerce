<?php
/**
 * Minimal TrueType parser for PDF embedding.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Font;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the tables needed to embed a TrueType font in a PDF: unitsPerEm,
 * glyph advance widths, the cmap (format 4 and 12) and the bounding box.
 * OpenType CFF fonts are detected and reported as not embeddable by this writer.
 */
final class TtfParser {

	/** @var array<string, array{offset: int, length: int}> */
	private array $tables = array();

	private string $data = '';

	public int $unitsPerEm = 1000;

	/** @var array<int, int> code point => glyph id */
	public array $cmap = array();

	/** @var array<int, int> glyph id => advance in font units */
	public array $advances = array();

	/** @var array{0:int,1:int,2:int,3:int} */
	public array $bbox = array( 0, 0, 0, 0 );

	public int $ascent = 800;

	public int $descent = -200;

	public int $capHeight = 700;

	public float $italicAngle = 0.0;

	public bool $isCff = false;

	public string $postscriptName = 'Font';

	public static function parse( string $data ): ?self {
		$font       = new self();
		$font->data = $data;
		if ( strlen( $data ) < 12 ) {
			return null;
		}
		$tag = substr( $data, 0, 4 );
		if ( 'OTTO' === $tag ) {
			$font->isCff = true;
		} elseif ( "\x00\x01\x00\x00" !== $tag && 'true' !== $tag ) {
			return null;
		}
		$numTables = $font->u16( 4 );
		for ( $i = 0; $i < $numTables; $i++ ) {
			$record = 12 + $i * 16;
			if ( $record + 16 > strlen( $data ) ) {
				return null;
			}
			$font->tables[ substr( $data, $record, 4 ) ] = array(
				'offset' => $font->u32( $record + 8 ),
				'length' => $font->u32( $record + 12 ),
			);
		}
		if ( ! isset( $font->tables['head'], $font->tables['hhea'], $font->tables['hmtx'], $font->tables['cmap'] ) ) {
			return null;
		}
		$font->readHead();
		$font->readHmtx();
		$font->readCmap();
		$font->readOs2();
		$font->readPost();
		$font->readName();
		return $font;
	}

	private function readHead(): void {
		$o                = $this->tables['head']['offset'];
		$this->unitsPerEm = max( 16, $this->u16( $o + 18 ) );
		$this->bbox       = array( $this->s16( $o + 36 ), $this->s16( $o + 38 ), $this->s16( $o + 40 ), $this->s16( $o + 42 ) );
	}

	private function readHmtx(): void {
		$hhea          = $this->tables['hhea']['offset'];
		$this->ascent  = $this->s16( $hhea + 4 );
		$this->descent = $this->s16( $hhea + 6 );
		$count         = $this->u16( $hhea + 34 );
		$o             = $this->tables['hmtx']['offset'];
		$last          = 0;
		for ( $i = 0; $i < $count; $i++ ) {
			$last                 = $this->u16( $o + $i * 4 );
			$this->advances[ $i ] = $last;
		}
		$maxp   = $this->tables['maxp']['offset'] ?? null;
		$glyphs = null !== $maxp ? $this->u16( $maxp + 4 ) : $count;
		for ( $i = $count; $i < $glyphs; $i++ ) {
			$this->advances[ $i ] = $last;
		}
	}

	private function readCmap(): void {
		$o    = $this->tables['cmap']['offset'];
		$n    = $this->u16( $o + 2 );
		$best = null;
		for ( $i = 0; $i < $n; $i++ ) {
			$platform = $this->u16( $o + 4 + $i * 8 );
			$encoding = $this->u16( $o + 6 + $i * 8 );
			$offset   = $this->u32( $o + 8 + $i * 8 );
			$format   = $this->u16( $o + $offset );
			if ( ( 3 === $platform && ( 1 === $encoding || 10 === $encoding ) ) || 0 === $platform ) {
				if ( 12 === $format ) {
					$best = $o + $offset;
					break;
				}
				if ( 4 === $format && null === $best ) {
					$best = $o + $offset;
				}
			}
		}
		if ( null === $best ) {
			return;
		}
		if ( 12 === $this->u16( $best ) ) {
			$groups = $this->u32( $best + 12 );
			for ( $g = 0; $g < $groups && $g < 20000; $g++ ) {
				$start = $this->u32( $best + 16 + $g * 12 );
				$end   = $this->u32( $best + 20 + $g * 12 );
				$glyph = $this->u32( $best + 24 + $g * 12 );
				for ( $c = $start; $c <= $end && $c - $start < 65536; $c++ ) {
					$this->cmap[ $c ] = $glyph + ( $c - $start );
				}
			}
			return;
		}
		$segCount = $this->u16( $best + 6 ) / 2;
		$ends     = $best + 14;
		$starts   = $ends + $segCount * 2 + 2;
		$deltas   = $starts + $segCount * 2;
		$ranges   = $deltas + $segCount * 2;
		for ( $s = 0; $s < $segCount; $s++ ) {
			$end   = $this->u16( $ends + $s * 2 );
			$start = $this->u16( $starts + $s * 2 );
			$delta = $this->u16( $deltas + $s * 2 );
			$range = $this->u16( $ranges + $s * 2 );
			for ( $c = $start; $c <= $end && 0xFFFF !== $c; $c++ ) {
				if ( 0 === $range ) {
					$glyph = ( $c + $delta ) & 0xFFFF;
				} else {
					$addr  = $ranges + $s * 2 + $range + ( $c - $start ) * 2;
					$glyph = $this->u16( $addr );
					if ( 0 !== $glyph ) {
						$glyph = ( $glyph + $delta ) & 0xFFFF;
					}
				}
				if ( 0 !== $glyph ) {
					$this->cmap[ $c ] = $glyph;
				}
			}
		}
	}

	private function readOs2(): void {
		if ( ! isset( $this->tables['OS/2'] ) ) {
			return;
		}
		$o = $this->tables['OS/2']['offset'];
		if ( $this->tables['OS/2']['length'] >= 90 ) {
			$this->capHeight = $this->s16( $o + 88 ) ?: $this->capHeight;
		}
	}

	private function readPost(): void {
		if ( isset( $this->tables['post'] ) ) {
			$o                 = $this->tables['post']['offset'];
			$this->italicAngle = $this->s16( $o + 4 ) + $this->u16( $o + 6 ) / 65536;
		}
	}

	private function readName(): void {
		if ( ! isset( $this->tables['name'] ) ) {
			return;
		}
		$o       = $this->tables['name']['offset'];
		$count   = $this->u16( $o + 2 );
		$strings = $o + $this->u16( $o + 4 );
		for ( $i = 0; $i < $count; $i++ ) {
			$r = $o + 6 + $i * 12;
			if ( 6 !== $this->u16( $r + 6 ) ) {
				continue;
			}
			$platform = $this->u16( $r );
			$length   = $this->u16( $r + 8 );
			$offset   = $this->u16( $r + 10 );
			$raw      = (string) substr( $this->data, $strings + $offset, $length );
			$name     = 3 === $platform ? (string) @iconv( 'UTF-16BE', 'UTF-8//IGNORE', $raw ) : $raw;
			$name     = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $name );
			if ( '' !== $name ) {
				$this->postscriptName = substr( $name, 0, 60 );
				return;
			}
		}
	}

	/** @return array<string, array{offset: int, length: int}> */
	public function tables(): array {
		return $this->tables;
	}

	public function raw(): string {
		return $this->data;
	}

	public function numGlyphs(): int {
		return count( $this->advances );
	}

	public function readU16( int $offset ): int {
		return $this->u16( $offset );
	}

	public function readS16( int $offset ): int {
		return $this->s16( $offset );
	}

	public function readU32( int $offset ): int {
		return $this->u32( $offset );
	}

	public function glyphId( int $code_point ): int {
		return $this->cmap[ $code_point ] ?? 0;
	}

	/** Advance width in 1/1000 em units for the PDF /Widths array. */
	public function width( int $glyph ): int {
		return (int) round( ( $this->advances[ $glyph ] ?? 0 ) * 1000 / $this->unitsPerEm );
	}

	public function scaled( int $font_units ): int {
		return (int) round( $font_units * 1000 / $this->unitsPerEm );
	}

	private function u16( int $offset ): int {
		if ( $offset + 2 > strlen( $this->data ) ) {
			return 0;
		}
		return unpack( 'n', (string) substr( $this->data, $offset, 2 ) )[1];
	}

	private function s16( int $offset ): int {
		$v = $this->u16( $offset );
		return $v >= 0x8000 ? $v - 0x10000 : $v;
	}

	private function u32( int $offset ): int {
		if ( $offset + 4 > strlen( $this->data ) ) {
			return 0;
		}
		return unpack( 'N', (string) substr( $this->data, $offset, 4 ) )[1];
	}
}
