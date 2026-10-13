<?php
/**
 * Gutenberg block.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Frontend\Block;

use Visuaro\ProductDesigner\Frontend\EditorMount;

defined( 'ABSPATH' ) || exit;

final class DesignerBlock {

	private EditorMount $mount;
	public function __construct( EditorMount $mount ) {
		$this->mount = $mount;
	}

	public function register(): void {
		add_action( 'init', array( $this, 'registerBlock' ) );
	}

	public function registerBlock(): void {
		register_block_type( VISUARO_PATH . 'src/Frontend/Block', array( 'render_callback' => array( $this, 'render' ) ) );
	}

	/**
	 * @param array<string, mixed> $attributes Attributes.
	 */
	public function render( array $attributes ): string {
		return $this->mount->renderInline( absint( $attributes['productId'] ?? 0 ), sanitize_text_field( (string) ( $attributes['label'] ?? '' ) ) );
	}
}
