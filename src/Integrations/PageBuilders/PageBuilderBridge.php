<?php
/**
 * Elementor, Divi, Bricks and Oxygen integration.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\PageBuilders;

use Visuaro\ProductDesigner\Frontend\EditorMount;

defined( 'ABSPATH' ) || exit;

/**
 * Registers a native Elementor widget and exposes the designer to Divi,
 * Bricks and Oxygen through their shortcode and code element support with
 * documented snippets, so every builder can place the designer anywhere.
 */
final class PageBuilderBridge {

	private EditorMount $mount;
	public function __construct( EditorMount $mount ) {
		$this->mount = $mount;
	}

	public function register(): void {
		add_action( 'elementor/widgets/register', array( $this, 'registerElementor' ) );
		add_action( 'elementor/elements/categories_registered', array( $this, 'elementorCategory' ) );
		add_filter( 'bricks/builder/i18n', static fn( array $i18n ): array => $i18n + array( 'visuaro' => 'Visuaro' ) );
		add_action( 'init', array( $this, 'registerBricksElement' ), 11 );
		add_shortcode( 'visuaro_button', array( $this, 'buttonShortcode' ) );
	}

	/**
	 * @param object $manager Elementor widgets manager.
	 */
	public function registerElementor( object $manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once __DIR__ . '/ElementorWidget.php';
		$manager->register( new ElementorWidget() );
	}

	/**
	 * @param object $manager Elementor categories manager.
	 */
	public function elementorCategory( object $manager ): void {
		if ( method_exists( $manager, 'add_category' ) ) {
			$manager->add_category(
				'visuaro',
				array(
					'title' => 'Visuaro',
					'icon'  => 'fa fa-paint-brush',
				)
			);
		}
	}

	public function registerBricksElement(): void {
		if ( ! class_exists( '\Bricks\Elements' ) ) {
			return;
		}
		require_once __DIR__ . '/BricksElement.php';
		\Bricks\Elements::register_element( __DIR__ . '/BricksElement.php', 'visuaro-designer', 'Visuaro\ProductDesigner\Integrations\PageBuilders\BricksElement' );
	}

	/**
	 * [visuaro_button product="12" label="Design it"] for Divi, Oxygen and any shortcode module.
	 *
	 * @param array<string, string>|string $atts Attributes.
	 */
	public function buttonShortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'product' => '0',
				'label'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			'visuaro_button'
		);
		return $this->mount->renderInline( absint( $atts['product'] ), sanitize_text_field( (string) $atts['label'] ) );
	}
}
