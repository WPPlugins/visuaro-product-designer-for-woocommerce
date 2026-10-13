<?php
/**
 * [visuaro] shortcode.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Frontend\Shortcode;

use Visuaro\ProductDesigner\Frontend\EditorMount;

defined( 'ABSPATH' ) || exit;

final class DesignerShortcode {

	private EditorMount $mount;
	public function __construct( EditorMount $mount ) {
		$this->mount = $mount;
	}

	public function register(): void {
		add_shortcode( 'visuaro', array( $this, 'render' ) );
	}

	/**
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'product' => '0',
				'label'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			'visuaro'
		);
		return $this->mount->renderInline( absint( $atts['product'] ), sanitize_text_field( (string) $atts['label'] ) );
	}

	/**
	 * Markup the designer button may contain, for escaping it with wp_kses()
	 * wherever it is printed (page builder elements).
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function allowedHtml(): array {
		$common = array(
			'class'  => true,
			'id'     => true,
			'style'  => true,
			'hidden' => true,
			'data-*' => true,
		);
		return array(
			'div'    => $common,
			'p'      => $common,
			'span'   => $common + array( 'aria-hidden' => true ),
			'button' => $common + array(
				'type'       => true,
				'aria-label' => true,
			),
			'input'  => $common + array(
				'type'  => true,
				'name'  => true,
				'value' => true,
			),
			'img'    => $common + array(
				'alt' => true,
				'src' => true,
			),
		);
	}
}
