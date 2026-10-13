<?php
/**
 * Bricks element.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\PageBuilders;

use Visuaro\ProductDesigner\Frontend\Shortcode\DesignerShortcode;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Bricks\Element' ) ) {
	return;
}

final class BricksElement extends \Bricks\Element {

	public $category = 'woocommerce';
	public $name     = 'visuaro-designer';
	public $icon     = 'ti-brush';

	public function get_label(): string {
		return 'Visuaro Product Designer';
	}

	public function set_controls(): void {
		$this->controls['product_id'] = array(
			'tab'     => 'content',
			'label'   => __( 'Product ID', 'visuaro-product-designer-for-woocommerce' ),
			'type'    => 'number',
			'default' => 0,
		);
		$this->controls['label']      = array(
			'tab'     => 'content',
			'label'   => __( 'Button label', 'visuaro-product-designer-for-woocommerce' ),
			'type'    => 'text',
			'default' => '',
		);
	}

	public function render(): void {
		$html = '<div ' . $this->render_attributes( '_root' ) . '>' . do_shortcode( sprintf( '[visuaro product="%d" label="%s"]', absint( $this->settings['product_id'] ?? 0 ), esc_attr( (string) ( $this->settings['label'] ?? '' ) ) ) ) . '</div>';
		echo wp_kses( $html, DesignerShortcode::allowedHtml() );
	}
}
