<?php
/**
 * Built asset resolver.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the Vite manifest so PHP enqueues the hashed bundle names. Scripts
 * are registered as modules with long cache lifetimes; nothing is enqueued
 * until a mount point asks for it.
 */
final class AssetLoader {

	/** @var array<string, array<string, mixed>>|null */
	private ?array $manifest = null;

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private function manifest(): array {
		if ( null !== $this->manifest ) {
			return $this->manifest;
		}
		$path = VISUARO_PATH . 'assets/dist/.vite/manifest.json';
		if ( ! is_file( $path ) ) {
			$path = VISUARO_PATH . 'assets/dist/manifest.json';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$decoded        = is_file( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null;
		$this->manifest = is_array( $decoded ) ? $decoded : array();
		return $this->manifest;
	}

	/**
	 * @return array{js: string|null, css: list<string>}
	 */
	public function entry( string $name ): array {
		$entry = null;
		foreach ( $this->manifest() as $chunk ) {
			if ( ! empty( $chunk['isEntry'] ) && ( $chunk['name'] ?? '' ) === $name ) {
				$entry = $chunk;
				break;
			}
		}
		if ( null === $entry ) {
			return array(
				'js'  => null,
				'css' => array(),
			);
		}
		$css = array();
		foreach ( (array) ( $entry['css'] ?? array() ) as $file ) {
			$css[] = VISUARO_ASSETS_URL . 'dist/' . $file;
		}
		return array(
			'js'  => VISUARO_ASSETS_URL . 'dist/' . $entry['file'],
			'css' => $css,
		);
	}

	/**
	 * Register and enqueue an entry. Returns the script handle or null when the build is missing.
	 */
	public function enqueue( string $name ): ?string {
		$entry = $this->entry( $name );
		if ( null === $entry['js'] ) {
			return null;
		}
		$handle = 'visuaro-' . $name;
		foreach ( $entry['css'] as $index => $css ) {
			wp_enqueue_style( $handle . ( $index > 0 ? '-' . $index : '' ), $css, array(), VISUARO_VERSION );
		}
		wp_register_script(
			$handle,
			$entry['js'],
			array(),
			VISUARO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_enqueue_script( $handle );
		add_filter( 'script_loader_tag', array( $this, 'moduleTag' ), 10, 2 );
		return $handle;
	}

	public function moduleTag( string $tag, string $handle ): string {
		if ( strncmp( $handle, 'visuaro-', strlen( 'visuaro-' ) ) === 0 && strpos( $tag, 'type="module"' ) === false ) {
			$tag = str_replace( '<script ', '<script type="module" ', $tag );
		}
		return $tag;
	}

	public function isBuilt(): bool {
		return null !== $this->entry( 'editor' )['js'];
	}
}
