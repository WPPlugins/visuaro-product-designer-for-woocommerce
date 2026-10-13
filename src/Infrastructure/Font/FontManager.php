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
		}
		/**
		 * Filter the fallback font file used when a family has no uploaded TTF.
		 *
		 * @since 1.0.0
		 * @param string|null $path   Absolute path to a TTF or OTF.
		 * @param string      $family Requested family.
		 */
		$fallback = apply_filters( 'visuaro/fonts/fallback_path', $this->bundledFallback(), $family );
		return is_string( $fallback ) && is_file( $fallback ) ? $fallback : null;
	}

	/**
	 * The plugin ships no proprietary fonts. Any TTF placed in assets/fonts is used as the last resort.
	 */
	private function bundledFallback(): ?string {
		$dir = VISUARO_PATH . 'assets/fonts';
		if ( ! is_dir( $dir ) ) {
			return null;
		}
		foreach ( array( 'DejaVuSans.ttf', 'LiberationSans-Regular.ttf', 'NotoSans-Regular.ttf' ) as $candidate ) {
			if ( is_file( $dir . '/' . $candidate ) ) {
				return $dir . '/' . $candidate;
			}
		}
		$any = glob( $dir . '/*.ttf' );
		return ! empty( $any ) ? $any[0] : null;
	}
}
