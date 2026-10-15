<?php
/**
 * Runtime requirement checks.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

use Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies the host can run the plugin. Hard failures stop boot with a notice;
 * soft failures are surfaced on the System Status screen only.
 */
final class Requirements {

	/** @var list<string> */
	private array $errors = array();

	/**
	 * @return list<string> Human readable blocking problems, empty when the site is ready.
	 */
	public function check(): array {
		$this->errors = array();

		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->errors[] = __( 'WooCommerce must be installed and active.', 'visuaro-product-designer-for-woocommerce' );
		} elseif ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, VISUARO_MIN_WC, '<' ) ) {
			$this->errors[] = sprintf(
				/* translators: 1: required version, 2: installed version */
				__( 'WooCommerce %1$s or newer is required, you have %2$s.', 'visuaro-product-designer-for-woocommerce' ),
				VISUARO_MIN_WC,
				WC_VERSION
			);
		}

		if ( version_compare( get_bloginfo( 'version' ), VISUARO_MIN_WP, '<' ) ) {
			$this->errors[] = sprintf(
				/* translators: %s: required WordPress version */
				__( 'WordPress %s or newer is required.', 'visuaro-product-designer-for-woocommerce' ),
				VISUARO_MIN_WP
			);
		}

		if ( ! extension_loaded( 'gd' ) && ! extension_loaded( 'imagick' ) ) {
			$this->errors[] = __( 'The GD or Imagick PHP extension is required for image processing.', 'visuaro-product-designer-for-woocommerce' );
		}

		foreach ( array( 'dom', 'json', 'mbstring', 'fileinfo' ) as $extension ) {
			if ( ! extension_loaded( $extension ) ) {
				$this->errors[] = sprintf(
					/* translators: %s: PHP extension name */
					__( 'The PHP extension "%s" is required.', 'visuaro-product-designer-for-woocommerce' ),
					$extension
				);
			}
		}

		return $this->errors;
	}

	/**
	 * Non blocking capability report used by the System Status screen and WP-CLI doctor.
	 *
	 * @return array<string, array{ok: bool, label: string, detail: string}>
	 */
	public function report(): array {
		$memory   = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$writable = self::storageWritable();
		return array(
			'php'       => array(
				'ok'     => version_compare( PHP_VERSION, VISUARO_MIN_PHP, '>=' ),
				'label'  => 'PHP',
				'detail' => PHP_VERSION,
			),
			'imagick'   => array(
				'ok'     => extension_loaded( 'imagick' ),
				'label'  => 'Imagick',
				'detail' => extension_loaded( 'imagick' ) ? __( 'Available (preferred renderer)', 'visuaro-product-designer-for-woocommerce' ) : __( 'Missing, GD fallback in use', 'visuaro-product-designer-for-woocommerce' ),
			),
			'gd'        => array(
				'ok'     => extension_loaded( 'gd' ),
				'label'  => 'GD',
				'detail' => extension_loaded( 'gd' ) ? ( gd_info()['GD Version'] ?? 'yes' ) : __( 'Missing', 'visuaro-product-designer-for-woocommerce' ),
			),
			'sodium'    => array(
				'ok'     => function_exists( 'sodium_crypto_secretbox' ),
				'label'  => 'libsodium',
				'detail' => function_exists( 'sodium_crypto_secretbox' ) ? __( 'Secrets encrypted at rest', 'visuaro-product-designer-for-woocommerce' ) : __( 'Missing, secrets fall back to obfuscation only', 'visuaro-product-designer-for-woocommerce' ),
			),
			'zip'       => array(
				'ok'     => class_exists( 'ZipArchive' ),
				'label'  => 'ZipArchive',
				'detail' => class_exists( 'ZipArchive' ) ? __( 'Template import enabled', 'visuaro-product-designer-for-woocommerce' ) : __( 'Missing, template ZIP import disabled', 'visuaro-product-designer-for-woocommerce' ),
			),
			'storage'   => array(
				'ok'     => $writable,
				'label'  => __( 'Storage folder', 'visuaro-product-designer-for-woocommerce' ),
				'detail' => $writable ? __( 'Writable', 'visuaro-product-designer-for-woocommerce' ) : __( 'Not writable by the web server: uploads, previews and print files cannot be saved. Fix the permissions of wp-content/uploads/visuaro-product-designer-for-woocommerce.', 'visuaro-product-designer-for-woocommerce' ),
			),
			'memory'    => array(
				'ok'     => $memory >= 256 * 1024 * 1024 || -1 === $memory,
				'label'  => __( 'Memory limit', 'visuaro-product-designer-for-woocommerce' ),
				'detail' => (string) ini_get( 'memory_limit' ),
			),
			'objcache'  => array(
				'ok'     => wp_using_ext_object_cache(),
				'label'  => __( 'Persistent object cache', 'visuaro-product-designer-for-woocommerce' ),
				'detail' => wp_using_ext_object_cache() ? __( 'Active', 'visuaro-product-designer-for-woocommerce' ) : __( 'Not detected, transients used', 'visuaro-product-designer-for-woocommerce' ),
			),
			'scheduler' => array(
				'ok'     => function_exists( 'as_enqueue_async_action' ),
				'label'  => 'Action Scheduler',
				'detail' => function_exists( 'as_enqueue_async_action' ) ? __( 'Background jobs enabled', 'visuaro-product-designer-for-woocommerce' ) : __( 'Missing, jobs run synchronously', 'visuaro-product-designer-for-woocommerce' ),
			),
		);
	}

	/** Whether the local storage folders (or the uploads folder they will be created in) can be written. */
	private static function storageWritable(): bool {
		$base = untrailingslashit( LocalDriver::baseDir() );
		if ( ! is_dir( $base ) ) {
			$upload = wp_get_upload_dir();
			return wp_is_writable( (string) $upload['basedir'] );
		}
		foreach ( array( $base . '/private', $base . '/public' ) as $dir ) {
			if ( is_dir( $dir ) && ! wp_is_writable( $dir ) ) {
				return false;
			}
		}
		return wp_is_writable( $base );
	}
}
