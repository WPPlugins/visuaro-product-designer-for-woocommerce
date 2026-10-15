<?php
/**
 * ZIP archive inspector.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Sanitizer;

use Visuaro\ProductDesigner\Support\Result;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a template archive before extraction: entry count, uncompressed
 * size, compression ratio (zip bombs), path traversal and allowed extensions.
 */
final class ZipInspector {

	public const MAX_ENTRIES      = 500;
	public const MAX_UNCOMPRESSED = 200 * 1024 * 1024;
	public const MAX_RATIO        = 200;

	/** @var list<string> */
	private const ALLOWED_EXTENSIONS = array( 'json', 'png', 'jpg', 'jpeg', 'webp', 'svg', 'txt', 'md' );

	/**
	 * @return Result<list<string>> Entry names that are safe to extract.
	 */
	public function inspect( string $path ): Result {
		if ( ! class_exists( ZipArchive::class ) ) {
			return Result::fail( 'zip_unsupported', 'ZipArchive is not available on this server.' );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::RDONLY ) ) {
			return Result::fail( 'zip_invalid', 'The archive could not be opened.' );
		}
		if ( $zip->numFiles > self::MAX_ENTRIES ) {
			$zip->close();
			return Result::fail( 'zip_too_many_entries', 'The archive has too many files.' );
		}
		$total      = 0;
		$compressed = 0;
		$entries    = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$stat = $zip->statIndex( $i );
			if ( false === $stat ) {
				continue;
			}
			$name = (string) $stat['name'];
			if ( substr_compare( $name, '/', -strlen( '/' ) ) === 0 ) {
				continue;
			}
			if ( strpos( $name, '..' ) !== false || strncmp( $name, '/', strlen( '/' ) ) === 0 || strpos( $name, "\0" ) !== false || strpos( $name, '\\' ) !== false ) {
				$zip->close();
				return Result::fail( 'zip_path_traversal', 'The archive contains an unsafe path.' );
			}
			$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( ! in_array( $extension, self::ALLOWED_EXTENSIONS, true ) ) {
				continue;
			}
			$total      += (int) $stat['size'];
			$compressed += max( 1, (int) $stat['comp_size'] );
			$entries[]   = $name;
		}
		$zip->close();
		if ( $total > self::MAX_UNCOMPRESSED || ( $compressed > 0 && $total / $compressed > self::MAX_RATIO ) ) {
			return Result::fail( 'zip_bomb', 'The archive expands to an unsafe size.' );
		}
		return Result::ok( $entries );
	}
}
