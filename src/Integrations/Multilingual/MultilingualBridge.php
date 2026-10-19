<?php
/**
 * WPML, Polylang and TranslatePress bridge.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\Multilingual;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository;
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
	private ?PrintAreaRepository $areas;
	public function __construct( Settings $settings, TemplateRepository $templates, ?PrintAreaRepository $areas = null ) {
		$this->settings  = $settings;
		$this->templates = $templates;
		$this->areas     = $areas;
	}

	public function register(): void {
		add_action( 'init', array( $this, 'registerStrings' ), 30 );
		add_filter( 'visuaro/product/config', array( $this, 'translateConfig' ), 5, 3 );
		add_filter( 'visuaro/editor/button_label', array( $this, 'translateButtonLabel' ) );
	}

	/** String name of a template: by id, so renaming a template keeps its translation slot. */
	public static function templateKey( int $template_id ): string {
		return 'template_' . $template_id;
	}

	/** String name of a print area: by its sanitised name, the same for registration and lookup. */
	public static function areaKey( string $name ): string {
		return 'area_' . sanitize_title( $name );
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

	/**
	 * Registration runs on admin requests only: WPML and Polylang list strings
	 * once they are registered, and the template and area queries stay off the
	 * storefront.
	 */
	public function registerStrings(): void {
		$system = $this->active();
		if ( '' === $system || ! is_admin() ) {
			return;
		}
		$strings = array( 'button_text' => $this->settings->string( 'button_text' ) );
		foreach ( $this->templates->listByType( 'mockup', null, 500 ) as $row ) {
			$strings[ self::templateKey( (int) $row['id'] ) ] = (string) $row['name'];
			// Templates without stored print area rows use the areas in their manifest.
			foreach ( $this->templates->manifest( $row )['print_areas'] ?? array() as $entry ) {
				if ( is_array( $entry ) && '' !== (string) ( $entry['name'] ?? '' ) ) {
					$strings[ self::areaKey( (string) $entry['name'] ) ] = (string) $entry['name'];
				}
			}
		}
		if ( null !== $this->areas ) {
			foreach ( $this->areas->query()->limit( 2000 )->get() as $row ) {
				if ( '' !== (string) ( $row['name'] ?? '' ) ) {
					$strings[ self::areaKey( (string) $row['name'] ) ] = (string) $row['name'];
				}
			}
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
		if ( '' === $this->active() ) {
			return $config;
		}
		if ( isset( $config['template'] ) && is_array( $config['template'] ) ) {
			$config['template']['name'] = $this->translate( self::templateKey( (int) ( $config['template']['id'] ?? 0 ) ), (string) ( $config['template']['name'] ?? '' ) );
		}
		if ( isset( $config['print_areas'] ) && is_array( $config['print_areas'] ) ) {
			foreach ( $config['print_areas'] as &$area ) {
				$area['name'] = $this->translate( self::areaKey( (string) $area['name'] ), (string) $area['name'] );
			}
			unset( $area );
		}
		return $config;
	}

	/**
	 * The customize button shows the translated store wide label. A label set
	 * on one product is kept as entered.
	 */
	public function translateButtonLabel( string $label ): string {
		$global = $this->settings->string( 'button_text' );
		return '' !== $global && $label === $global ? $this->translate( 'button_text', $label ) : $label;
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
