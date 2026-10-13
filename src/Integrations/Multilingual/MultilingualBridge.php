<?php
/**
 * WPML, Polylang and TranslatePress bridge.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\Multilingual;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Registers merchant entered strings (button text, template names, print
 * area names) with whichever string translation system is active, and maps
 * product configuration across translated products so a translated product
 * reuses the original's designer setup.
 */
final class MultilingualBridge {

	private Settings $settings;
	private TemplateRepository $templates;
	public function __construct( Settings $settings, TemplateRepository $templates ) {
		$this->settings  = $settings;
		$this->templates = $templates;
	}

	public function register(): void {
		add_action( 'init', array( $this, 'registerStrings' ), 30 );
		add_filter( 'visuaro/product/config', array( $this, 'translateConfig' ), 5, 3 );
		add_filter( 'visuaro/editor/bootstrap', array( $this, 'translateBootstrap' ) );
	}

	private function active(): string {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		if ( function_exists( 'pll_register_string' ) ) {
			return 'polylang';
		}
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			return 'translatepress';
		}
		return '';
	}

	public function registerStrings(): void {
		$system = $this->active();
		if ( '' === $system ) {
			return;
		}
		$strings = array( 'button_text' => $this->settings->string( 'button_text' ) );
		foreach ( $this->templates->listByType( 'mockup', null, 500 ) as $row ) {
			$strings[ 'template_' . $row['slug'] ] = (string) $row['name'];
		}
		foreach ( $strings as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			if ( 'wpml' === $system ) {
				do_action( 'wpml_register_single_string', 'visuaro', $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
			} elseif ( 'polylang' === $system ) {
				pll_register_string( $name, $value, 'visuaro' );
			}
		}
	}

	public function translate( string $name, string $value ): string {
		$system = $this->active();
		if ( 'wpml' === $system ) {
			return (string) apply_filters( 'wpml_translate_single_string', $value, 'visuaro', $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hook.
		}
		if ( 'polylang' === $system && function_exists( 'pll__' ) ) {
			return (string) pll__( $value );
		}
		return $value;
	}

	/**
	 * Translated products fall back to the original product's designer configuration.
	 *
	 * @param array<string, mixed> $config Config.
	 * @return array<string, mixed>
	 */
	public function translateConfig( array $config, int $product_id, int $variation_id ): array {
		if ( null !== $config['template'] ) {
			$config['template']['name'] = $this->translate( 'template_' . sanitize_title( (string) $config['template']['name'] ), (string) $config['template']['name'] );
		}
		foreach ( $config['print_areas'] as &$area ) {
			$area['name'] = $this->translate( 'area_' . sanitize_title( (string) $area['name'] ), (string) $area['name'] );
		}
		unset( $area );
		return $config;
	}

	/**
	 * @param array<string, mixed> $data Bootstrap.
	 * @return array<string, mixed>
	 */
	public function translateBootstrap( array $data ): array {
		if ( isset( $data['i18n']['customize'] ) ) {
			$data['i18n']['customize'] = $this->translate( 'button_text', (string) $data['i18n']['customize'] );
		}
		return $data;
	}

	/**
	 * Original product id for a translation (WPML and Polylang), or the id itself.
	 */
	public static function originalProductId( int $product_id ): int {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$original = apply_filters( 'wpml_object_id', $product_id, 'product', true, apply_filters( 'wpml_default_language', null ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API hooks.
			return is_numeric( $original ) ? (int) $original : $product_id;
		}
		if ( function_exists( 'pll_get_post' ) && function_exists( 'pll_default_language' ) ) {
			$original = pll_get_post( $product_id, pll_default_language() );
			return is_numeric( $original ) && (int) $original > 0 ? (int) $original : $product_id;
		}
		return $product_id;
	}
}
