<?php
/**
 * Low level PDF object serializer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Pdf;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the object table, the xref and streams. Higher level classes only
 * add objects and never deal with byte offsets.
 */
final class PdfObjectWriter {

	/** @var array<int, string> */
	private array $objects = array();

	private int $next = 1;

	/**
	 * Reserve an object number without content, to reference before creation.
	 */
	public function reserve(): int {
		return $this->next++;
	}

	/**
	 * @param string $body Dictionary or value body, without the "N 0 obj" wrapper.
	 */
	public function set( int $id, string $body ): void {
		$this->objects[ $id ] = $body;
	}

	public function add( string $body ): int {
		$id = $this->reserve();
		$this->set( $id, $body );
		return $id;
	}

	/**
	 * @param array<string, string> $dict Extra dictionary entries (values already serialised).
	 */
	public function addStream( string $data, array $dict = array(), bool $compress = true ): int {
		if ( $compress && function_exists( 'gzcompress' ) ) {
			$data           = (string) gzcompress( $data, 6 );
			$dict['Filter'] = '/FlateDecode';
		}
		$dict['Length'] = (string) strlen( $data );
		return $this->add( $this->dict( $dict ) . "\nstream\n" . $data . "\nendstream" );
	}

	/**
	 * @param array<string, string> $entries Entries.
	 */
	public function dict( array $entries ): string {
		$parts = array();
		foreach ( $entries as $key => $value ) {
			$parts[] = '/' . $key . ' ' . $value;
		}
		return '<< ' . implode( ' ', $parts ) . ' >>';
	}

	public static function string( string $value ): string {
		return '(' . strtr(
			$value,
			array(
				'\\' => '\\\\',
				'('  => '\\(',
				')'  => '\\)',
				"\r" => '\\r',
				"\n" => '\\n',
			)
		) . ')';
	}

	public static function hex( string $bytes ): string {
		return '<' . strtoupper( bin2hex( $bytes ) ) . '>';
	}

	public static function number( float $value ): string {
		return rtrim( rtrim( number_format( $value, 4, '.', '' ), '0' ), '.' ) ?: '0';
	}

	public function render( int $root_id, int $info_id ): string {
		$out     = "%PDF-1.6\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		ksort( $this->objects );
		foreach ( $this->objects as $id => $body ) {
			$offsets[ $id ] = strlen( $out );
			$out           .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref  = strlen( $out );
		$count = $this->next;
		$out  .= "xref\n0 " . $count . "\n0000000000 65535 f \n";
		for ( $id = 1; $id < $count; $id++ ) {
			$out .= sprintf( "%010d 00000 n \n", $offsets[ $id ] ?? 0 );
		}
		$file_id = strtoupper( md5( $out . microtime() ) );
		$out    .= "trailer\n" . $this->dict(
			array(
				'Size' => (string) $count,
				'Root' => $root_id . ' 0 R',
				'Info' => $info_id . ' 0 R',
				'ID'   => "[<{$file_id}> <{$file_id}>]",
			)
		) . "\nstartxref\n" . $xref . "\n%%EOF\n";
		return $out;
	}
}
