<?php
/**
 * Elementor widget.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\PageBuilders;

use Visuaro\ProductDesigner\Frontend\Shortcode\DesignerShortcode;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	return;
}

final class ElementorWidget extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'visuaro-designer';
	}

	public function get_title(): string {
		return 'Visuaro Product Designer';
	}

	public function get_icon(): string {
		return 'eicon-paint-brush';
	}

	/** @return list<string> */
	public function get_categories(): array {
		return array( 'visuaro', 'woocommerce-elements' );
	}

	protected function register_controls(): void {
		$this->start_controls_section( 'content', array( 'label' => __( 'Designer', 'visuaro-product-designer-for-woocommerce' ) ) );
		$this->add_control(
			'product_id',
			array(
				'label'   => __( 'Product ID', 'visuaro-product-designer-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::NUMBER,
				'default' => 0,
			)
		);
		$this->add_control(
			'label',
			array(
				'label'   => __( 'Button label', 'visuaro-product-designer-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => '',
			)
		);
		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		echo wp_kses( do_shortcode( sprintf( '[visuaro product="%d" label="%s"]', absint( $settings['product_id'] ?? 0 ), esc_attr( (string) ( $settings['label'] ?? '' ) ) ) ), DesignerShortcode::allowedHtml() );
	}
}
