<?php
/**
 * Font manager.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Font;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\FontRepository;
use Visuaro\ProductDesigner\Infrastructure\Storage\SignedUrlGenerator;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves font families for the editor (as @font-face descriptors) and for
 * the server renderers (as local TTF/OTF paths).
 */
final class FontManager {

	private FontRepository $fonts;
	private StorageManager $storage;
	private SignedUrlGenerator $urls;
	private Settings $settings;
	public function __construct( FontRepository $fonts, StorageManager $storage, SignedUrlGenerator $urls, Settings $settings ) {
		$this->fonts    = $fonts;
		$this->storage  = $storage;
		$this->urls     = $urls;
		$this->settings = $settings;
	}

	/**
	 * Descriptors consumed by the editor to register fonts and populate the font picker.
	 *
	 * @return list<array{family: string, weight: int, style: string, url: string|null, source: string}>
	 */
	public function editorFonts(): array {
		$out = array();
		foreach ( $this->settings->list( 'system_fonts' ) as $family ) {
			$out[] = array(
				'family' => $family,
				'weight' => 400,
				'style'  => 'normal',
				'url'    => null,
				'source' => 'system',
			);
		}
		foreach ( $this->fonts->listActive() as $row ) {
			$files = Json::decode( (string) $row['files'] ) ?? array();
			$key   = (string) ( $files['woff2'] ?? $files['ttf'] ?? $files['otf'] ?? $files['woff'] ?? '' );
			$url   = '' !== $key ? $this->urls->url( $key, basename( $key ), 7 * DAY_IN_SECONDS, '', true ) : null;
			$out[] = array(
				'family' => (string) $row['family'],
				'weight' => (int) $row['weight'],
				'style'  => (string) $row['style'],
				'url'    => $url,
				'source' => (string) $row['source'],
			);
		}
		// Google families are offered once their files are stored on this site, so
		// shoppers' browsers never contact Google.
		/**
		 * Filter the fonts offered in the editor.
		 *
		 * @since 1.0.0
		 * @param list<array<string, mixed>> $fonts Font descriptors.
		 */
		return (array) apply_filters( 'visuaro/fonts/editor_fonts', $out );
	}

	/**
	 * Absolute path to a TTF/OTF for server rendering, or null when the family
	 * has no server usable file (system and Google fonts are browser only).
	 * A family uploaded only as WOFF uses a TTF/OTF stored next to it, or the
	 * WOFF 1.0 file unwrapped to a cached TTF. WOFF2 cannot be decoded here and
	 * falls back like a family without a file.
	 */
	public function serverFontPath( string $family, int $weight = 400, string $style = 'normal' ): ?string {
		$row = $this->fonts->findByFamily( $family, $weight, $style );
		if ( null !== $row ) {
			$files = Json::decode( (string) $row['files'] ) ?? array();
			foreach ( array( 'ttf', 'otf' ) as $ext ) {
				if ( ! empty( $files[ $ext ] ) ) {
					$path = $this->storage->driver()->localPath( (string) $files[ $ext ] );
					if ( null !== $path ) {
						return $path;
					}
				}
			}
			foreach ( array( 'woff', 'woff2' ) as $ext ) {
				if ( empty( $files[ $ext ] ) ) {
					continue;
				}
				$path = $this->storage->driver()->localPath( (string) $files[ $ext ] );
				$sfnt = null !== $path ? self::sfntFor( $path, self::cacheDir() ) : null;
				if ( null !== $sfnt ) {
					return $sfnt;
				}
			}
		}
		/**
		 * Filter the fallback font file used when a family has no uploaded TTF.
		 *
		 * @since 1.0.0
		 * @param string|null $path   Absolute path to a TTF or OTF.
		 * @param string      $family Requested family.
		 */
		$fallback = apply_filters( 'visuaro/fonts/fallback_path', self::fallbackFile( VISUARO_PATH . 'assets/fonts', $weight ), $family );
		return is_string( $fallback ) && is_file( $fallback ) ? $fallback : null;
	}

	/**
	 * TrueType/OpenType file for a WOFF upload: a .ttf or .otf with the same
	 * name next to it, else the WOFF 1.0 unwrapped into $cache_dir. Null for
	 * WOFF2 without a sibling.
	 */
	public static function sfntFor( string $path, string $cache_dir ): ?string {
		$base = (string) preg_replace( '/\.(woff2?)$/i', '', $path );
		foreach ( array( '.ttf', '.otf', '.TTF', '.OTF' ) as $ext ) {
			if ( $base !== $path && is_file( $base . $ext ) ) {
				return $base . $ext;
			}
		}
		if ( ! is_readable( $path ) || '' === $cache_dir ) {
			return null;
		}
		$target = rtrim( $cache_dir, '/\\' ) . '/' . md5( $path . '|' . (string) filesize( $path ) . '|' . (string) filemtime( $path ) ) . '.ttf';
		if ( is_file( $target ) ) {
			return $target;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$sfnt = WoffDecoder::decode( (string) file_get_contents( $path ) );
		if ( null === $sfnt || ( ! is_dir( $cache_dir ) && ! @mkdir( $cache_dir, 0755, true ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Cache folder in the temp directory.
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Cache file in the temp directory.
		return false !== file_put_contents( $target, $sfnt ) ? $target : null;
	}

	private static function cacheDir(): string {
		$tmp = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		return rtrim( (string) $tmp, '/\\' ) . '/visuaro-fonts';
	}

	/**
	 * The plugin ships no proprietary fonts. A TTF placed in the fonts folder
	 * is the last resort; bold text (weight 600 and up) uses the bold DejaVu
	 * face when it is there. No italic face is bundled: the writers slant the
	 * regular face instead, as browsers do.
	 */
	public static function fallbackFile( string $dir, int $weight = 400 ): ?string {
		if ( ! is_dir( $dir ) ) {
			return null;
		}
		$candidates = array( 'DejaVuSans.ttf', 'LiberationSans-Regular.ttf', 'NotoSans-Regular.ttf' );
		if ( $weight >= 600 ) {
			$candidates = array_merge( array( 'DejaVuSans-Bold.ttf', 'LiberationSans-Bold.ttf', 'NotoSans-Bold.ttf' ), $candidates );
		}
		foreach ( $candidates as $candidate ) {
			if ( is_file( $dir . '/' . $candidate ) ) {
				return $dir . '/' . $candidate;
			}
		}
		$any = glob( $dir . '/*.ttf' );
		return ! empty( $any ) ? $any[0] : null;
	}
}
