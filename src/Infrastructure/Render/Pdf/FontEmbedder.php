<?php
/**
 * TrueType font embedding.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Pdf;

use Visuaro\ProductDesigner\Infrastructure\Font\TtfParser;
use Visuaro\ProductDesigner\Infrastructure\Font\TtfSubsetter;

defined( 'ABSPATH' ) || exit;

/**
 * Embeds fonts as CIDFontType2 with Identity-H encoding, so any Unicode
 * text (Latin, Cyrillic, CJK, emoji outlines) stays live and searchable.
 * Falls back to the standard Helvetica when a family has no TTF on the server.
 */
final class FontEmbedder {

	private PdfObjectWriter $writer;
	/** @var array<string, array{id: int, parser: TtfParser|null, used: array<int, bool>, key: string}> */
	private array $fonts = array();

	private int $counter = 0;

	public function __construct( PdfObjectWriter $writer ) {
		$this->writer = $writer;
	}

	/**
	 * @return string Resource name such as "F1".
	 */
	public function register( string $family, ?string $ttf_path ): string {
		$cache = ( $ttf_path ?? 'std:helvetica' );
		if ( isset( $this->fonts[ $cache ] ) ) {
			return $this->fonts[ $cache ]['key'];
		}
		$parser = null;
		if ( null !== $ttf_path && is_readable( $ttf_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$data   = (string) file_get_contents( $ttf_path );
			$parser = TtfParser::parse( $data );
			if ( null !== $parser && ( $parser->isCff || array() === $parser->cmap ) ) {
				$parser = null;
			}
		}
		$key                   = 'F' . ( ++$this->counter );
		$this->fonts[ $cache ] = array(
			'id'     => $this->writer->reserve(),
			'parser' => $parser,
			'used'   => array(),
			'key'    => $key,
			'path'   => $ttf_path,
		);
		return $key;
	}

	/**
	 * Encode a string for a Tj operator with this font, recording used glyphs.
	 *
	 * @return array{text: string, width: float} PDF string literal and advance in text space units (1/1000 em).
	 */
	public function encode( string $key, string $text ): array {
		$entry = $this->findByKey( $key );
		if ( null === $entry ) {
			return array(
				'text'  => '()',
				'width' => 0.0,
			);
		}
		$parser = $entry['parser'];
		if ( null === $parser ) {
			$latin = (string) @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text );
			$width = strlen( $latin ) * 556.0;
			return array(
				'text'  => PdfObjectWriter::string( $latin ),
				'width' => $width,
			);
		}
		$bytes = '';
		$width = 0.0;
		foreach ( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array() as $char ) {
			$code  = (int) mb_ord( $char, 'UTF-8' );
			$glyph = $parser->glyphId( $code );
			if ( 0 === $glyph && ' ' !== $char ) {
				$glyph = $parser->glyphId( 0x3F );
			}
			$this->fonts[ $this->cacheKey( $key ) ]['used'][ $glyph ] = true;
			$bytes .= pack( 'n', $glyph );
			$width += $parser->width( $glyph );
		}
		return array(
			'text'  => PdfObjectWriter::hex( $bytes ),
			'width' => $width,
		);
	}

	/**
	 * Write all font objects. Returns the /Font resource dictionary body.
	 */
	public function finalise(): string {
		$resources = array();
		foreach ( $this->fonts as $entry ) {
			$resources[ $entry['key'] ] = $entry['id'] . ' 0 R';
			if ( null === $entry['parser'] ) {
				$this->writer->set(
					$entry['id'],
					$this->writer->dict(
						array(
							'Type'     => '/Font',
							'Subtype'  => '/Type1',
							'BaseFont' => '/Helvetica',
							'Encoding' => '/WinAnsiEncoding',
						)
					)
				);
				continue;
			}
			$this->writeCidFont( $entry );
		}
		return $this->writer->dict( $resources );
	}

	/**
	 * @param array{id: int, parser: TtfParser|null, used: array<int, bool>, key: string, path?: string|null} $entry Entry.
	 */
	private function writeCidFont( array $entry ): void {
		$parser = $entry['parser'];
		if ( null === $parser ) {
			return;
		}
		$subset  = ( new TtfSubsetter() )->subset( $parser, $entry['used'] );
		$data    = $subset ?? $parser->raw();
		$file_id = $this->writer->addStream( $data, array( 'Length1' => (string) strlen( $data ) ) );
		$tag     = strtoupper( substr( preg_replace( '/[^A-Z]/', 'A', strtoupper( md5( $parser->postscriptName ) ) ) ?? 'AAAAAA', 0, 6 ) );
		$name    = '/' . ( null !== $subset ? $tag . '+' : '' ) . $parser->postscriptName;
		$widths  = array();
		$glyphs  = array_keys( $entry['used'] );
		sort( $glyphs );
		foreach ( $glyphs as $glyph ) {
			$widths[] = $glyph . ' [' . $parser->width( $glyph ) . ']';
		}
		$descriptor = $this->writer->add(
			$this->writer->dict(
				array(
					'Type'        => '/FontDescriptor',
					'FontName'    => $name,
					'Flags'       => '32',
					'FontBBox'    => '[' . implode( ' ', array_map( fn( int $v ) => $parser->scaled( $v ), $parser->bbox ) ) . ']',
					'ItalicAngle' => PdfObjectWriter::number( $parser->italicAngle ),
					'Ascent'      => (string) $parser->scaled( $parser->ascent ),
					'Descent'     => (string) $parser->scaled( $parser->descent ),
					'CapHeight'   => (string) $parser->scaled( $parser->capHeight ),
					'StemV'       => '80',
					'FontFile2'   => $file_id . ' 0 R',
				)
			)
		);
		$cid        = $this->writer->add(
			$this->writer->dict(
				array(
					'Type'           => '/Font',
					'Subtype'        => '/CIDFontType2',
					'BaseFont'       => $name,
					'CIDSystemInfo'  => $this->writer->dict(
						array(
							'Registry'   => '(Adobe)',
							'Ordering'   => '(Identity)',
							'Supplement' => '0',
						)
					),
					'FontDescriptor' => $descriptor . ' 0 R',
					'DW'             => '1000',
					'W'              => '[' . implode( ' ', $widths ) . ']',
					'CIDToGIDMap'    => '/Identity',
				)
			)
		);
		$to_unicode = $this->writer->addStream( $this->toUnicode( $parser, $glyphs ) );
		$this->writer->set(
			$entry['id'],
			$this->writer->dict(
				array(
					'Type'            => '/Font',
					'Subtype'         => '/Type0',
					'BaseFont'        => $name,
					'Encoding'        => '/Identity-H',
					'DescendantFonts' => '[' . $cid . ' 0 R]',
					'ToUnicode'       => $to_unicode . ' 0 R',
				)
			)
		);
	}

	/**
	 * @param list<int> $glyphs Used glyph ids.
	 */
	private function toUnicode( TtfParser $parser, array $glyphs ): string {
		$reverse = array();
		foreach ( $parser->cmap as $code => $glyph ) {
			if ( ! isset( $reverse[ $glyph ] ) ) {
				$reverse[ $glyph ] = $code;
			}
		}
		$lines = array();
		foreach ( $glyphs as $glyph ) {
			$code    = $reverse[ $glyph ] ?? 0x3F;
			$utf16   = (string) mb_convert_encoding( mb_chr( $code, 'UTF-8' ) ?: '?', 'UTF-16BE', 'UTF-8' );
			$lines[] = sprintf( '<%04X> <%s>', $glyph, strtoupper( bin2hex( $utf16 ) ) );
		}
		$chunks = array_chunk( $lines, 100 );
		$body   = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
		foreach ( $chunks as $chunk ) {
			$body .= count( $chunk ) . " beginbfchar\n" . implode( "\n", $chunk ) . "\nendbfchar\n";
		}
		return $body . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
	}

	/** @return array{id: int, parser: TtfParser|null, used: array<int, bool>, key: string, path?: string|null}|null */
	private function findByKey( string $key ): ?array {
		foreach ( $this->fonts as $entry ) {
			if ( $entry['key'] === $key ) {
				return $entry;
			}
		}
		return null;
	}

	private function cacheKey( string $key ): string {
		foreach ( $this->fonts as $cache => $entry ) {
			if ( $entry['key'] === $key ) {
				return $cache;
			}
		}
		return '';
	}
}
