<?php
/**
 * Typed settings accessor.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * All merchant settings live in one non autoloaded option and are read once
 * per request. Defaults are declared here so every consumer sees the same value.
 */
final class Settings {

	public const OPTION = 'visuaro_settings';

	/** @var array<string, mixed>|null */
	private ?array $values = null;

	/** @return array<string, mixed> */
	public static function defaults(): array {
		$defaults = array(
			'button_text'                   => 'Customize',
			'button_position'               => 'before_add_to_cart',
			'shop_button'                   => 'customize',
			'editor_mode'                   => 'modal',
			'theme'                         => 'dark',
			'measurement_unit'              => 'mm',
			'editor_start'                  => 'start',
			'editor_layout'                 => 'studio',
			'starter_layouts'               => true,
			'realistic_print'               => true,
			'primary_color'                 => '#2563eb',
			'show_branding'                 => false,
			'default_dpi'                   => 300,
			'default_print_method'          => 'dtg',
			'allow_guest_designs'           => true,
			'require_preflight_pass'        => true,
			'max_upload_mb'                 => 20,
			'max_uploads_per_hour'          => 60,
			'allowed_upload_types'          => array( 'jpeg', 'png', 'webp', 'svg', 'gif' ),
			'strip_metadata'                => true,
			'keep_icc'                      => true,
			'autosave_seconds'              => 10,
			'versions_to_keep'              => 25,
			'abandoned_days'                => 30,
			'audit_retention_days'          => 180,
			'print_file_formats'            => array( 'pdf', 'png', 'svg' ),
			'generate_on_status'            => array( 'processing', 'completed' ),
			'attach_print_files_email'      => false,
			'google_fonts'                  => '',
			'system_fonts'                  => array( 'Arial', 'Georgia', 'Helvetica', 'Times New Roman', 'Verdana', 'Courier New', 'Impact', 'Trebuchet MS' ),
			'pricing_base'                  => 0,
			'pricing_per_print_area'        => 0,
			'pricing_per_print_area_free'   => 1,
			'pricing_per_text'              => 0,
			'pricing_per_text_free'         => 0,
			'pricing_per_image'             => 0,
			'pricing_per_image_free'        => 0,
			'pricing_per_upload'            => 0,
			'pricing_per_upload_free'       => 0,
			'pricing_per_cm2'               => 0,
			'analytics_enabled'             => true,
			'storage_driver'                => 'local',
			'remove_data_on_uninstall'      => false,
			'renderer_backend'              => 'auto',
			'cache_exclusions'              => true,
			'admin_ip_allowlist'            => '',
		);
		/**
		 * Filter the default settings, so add-ons can register their own keys.
		 *
		 * @since 1.0.0
		 * @param array<string, mixed> $defaults Defaults.
		 */
		return (array) apply_filters( 'visuaro/settings/defaults', $defaults );
	}

	/**
	 * The store's default print resolution (Print output, Default DPI), for new
	 * print areas and products that do not set their own.
	 */
	public static function defaultDpi(): int {
		$stored = get_option( self::OPTION, array() );
		$dpi    = is_array( $stored ) && isset( $stored['default_dpi'] ) ? (int) $stored['default_dpi'] : (int) self::defaults()['default_dpi'];
		return max( 36, min( 2400, $dpi ) );
	}

	/** @return array<string, mixed> */
	public function all(): array {
		if ( null === $this->values ) {
			$stored       = get_option( self::OPTION, array() );
			$this->values = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return $this->values;
	}

	/**
	 * @param mixed $default
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		$all = $this->all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : ( $default ?? self::defaults()[ $key ] ?? null );
	}

	public function bool( string $key ): bool {
		return (bool) $this->get( $key );
	}

	public function int( string $key ): int {
		return (int) $this->get( $key );
	}

	public function float( string $key ): float {
		return (float) $this->get( $key );
	}

	/** The measurement unit sizes are shown and entered in: mm, cm or in. */
	public function unit(): string {
		return \Visuaro\ProductDesigner\Support\Units::displayUnit( $this->string( 'measurement_unit' ) );
	}

	/** Short label of the measurement unit, translated (mm, cm, in). */
	public function unitLabel(): string {
		switch ( $this->unit() ) {
			case 'cm':
				return _x( 'cm', 'centimetres, unit abbreviation', 'visuaro-product-designer-for-woocommerce' );
			case 'in':
				return _x( 'in', 'inches, unit abbreviation', 'visuaro-product-designer-for-woocommerce' );
			default:
				return _x( 'mm', 'millimetres, unit abbreviation', 'visuaro-product-designer-for-woocommerce' );
		}
	}

	public function string( string $key ): string {
		$value = $this->get( $key );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/** @return list<string> */
	public function list( string $key ): array {
		$value = $this->get( $key );
		return is_array( $value ) ? array_values( array_map( 'strval', $value ) ) : array();
	}

	/**
	 * @param array<string, mixed> $values Sanitized values to merge and persist.
	 */
	public function save( array $values ): void {
		$merged = array_merge( $this->all(), $values );
		update_option( self::OPTION, $merged, false );
		$this->values = $merged;
		wp_cache_delete( 'alloptions', 'options' );
	}
}
