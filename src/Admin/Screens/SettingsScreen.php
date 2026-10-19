<?php
/**
 * Settings screen.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Admin\Settings\SettingsSchema;
use Visuaro\ProductDesigner\Database\Repositories\FontRepository;
use Visuaro\ProductDesigner\Infrastructure\Font\GoogleFontImporter;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Token\SecretStore;

defined( 'ABSPATH' ) || exit;

/**
 * Renders and saves every field of SettingsSchema. Each value is sanitised by
 * its declared type and checked against its allowed options or range.
 */
final class SettingsScreen extends AbstractScreen {

	public function slug(): string {
		return 'visuaro-settings';
	}

	public function title(): string {
		return __( 'Visuaro settings', 'visuaro-product-designer-for-woocommerce' );
	}

	public function menuLabel(): string {
		return __( 'Settings', 'visuaro-product-designer-for-woocommerce' );
	}

	public function handle(): void {
		if ( empty( $_POST['dsgn_action'] ) || ! isset( $_POST['_dsgn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dsgn_nonce'] ) ), 'visuaro_settings' ) || ! current_user_can( $this->capability() ) ) {
			return;
		}
		/** @var Settings $settings */
		$settings = $this->container->get( Settings::class );
		// Sanitized on arrival (textarea rules keep line breaks); each value is then validated by its field type in sanitize().
		$raw      = isset( $_POST['s'] ) && is_array( $_POST['s'] ) ? map_deep( wp_unslash( $_POST['s'] ), 'sanitize_textarea_field' ) : array();
		$clean    = array();
		foreach ( SettingsSchema::fields() as $key => $field ) {
			if ( 'custom' === ( $field['type'] ?? '' ) ) {
				continue;
			}
			$clean[ $key ] = $this->sanitize( $field, $raw[ $key ] ?? null, $settings->get( $key ) );
		}
		/**
		 * Filter the sanitised settings before they are saved. Extensions with
		 * custom field types sanitise their own values here from $raw.
		 *
		 * @since 1.0.0
		 * @param array<string, mixed> $clean    Sanitised values.
		 * @param array<string, mixed> $raw      Submitted values, already passed through sanitize_textarea_field(); validate them for your field.
		 * @param Settings             $settings Current settings.
		 */
		$clean  = (array) apply_filters( 'visuaro/settings/sanitize', $clean, $raw, $settings );
		$before = $settings->all();
		$settings->save( $clean );
		// Fonts are fetched over the network, so only when the list was changed.
		$fonts = (string) ( $clean['google_fonts'] ?? '' );
		$notes = '' !== $fonts && (string) ( $before['google_fonts'] ?? '' ) !== $fonts ? $this->importGoogleFonts( $fonts ) : '';
		/** @var AuditLogger $audit */
		$audit   = $this->container->get( AuditLogger::class );
		$secrets = array_filter( SettingsSchema::fields(), static fn( array $f ): bool => in_array( $f['type'] ?? '', array( 'secret', 'custom' ), true ) );
		$audit->record( 'settings.saved', 'settings', 'global', array_diff_key( $before, $secrets ), array_diff_key( $clean, $secrets ) );
		$this->redirect( trim( __( 'Settings saved.', 'visuaro-product-designer-for-woocommerce' ) . ' ' . $notes ) );
	}

	/**
	 * Sanitise one submitted value by its field definition.
	 *
	 * @param array<string, mixed> $field   Field.
	 * @param mixed                $value   Submitted value.
	 * @param mixed                $current Stored value.
	 * @return mixed
	 */
	private function sanitize( array $field, $value, $current ) {
		$options = (array) ( $field['options'] ?? array() );
		switch ( (string) ( $field['type'] ?? 'text' ) ) {
			case 'checkbox':
				return ! empty( $value );
			case 'number':
				$number = is_numeric( $value ) ? (int) $value : (int) ( $field['min'] ?? 0 );
				return max( (int) ( $field['min'] ?? 0 ), min( (int) ( $field['max'] ?? PHP_INT_MAX ), $number ) );
			case 'money':
				return is_numeric( $value ) ? max( 0.0, round( (float) $value, 4 ) ) : 0.0;
			case 'select':
				$value = is_scalar( $value ) ? (string) $value : '';
				return array_key_exists( $value, $options ) ? $value : (string) array_key_first( $options );
			case 'multicheck':
				$chosen = array_values( array_intersect( array_map( 'sanitize_key', array_map( 'strval', (array) $value ) ), array_map( 'strval', array_keys( $options ) ) ) );
				if ( ! empty( $field['keep_extra'] ) ) {
					// Keep stored choices this screen does not offer (they cannot be unticked here).
					$unlisted = array_diff( array_map( 'sanitize_key', array_map( 'strval', (array) $current ) ), array_map( 'strval', array_keys( $options ) ) );
					$chosen   = array_values( array_unique( array_merge( $chosen, $unlisted ) ) );
				}
				return $chosen;
			case 'color':
				return sanitize_hex_color( is_scalar( $value ) ? (string) $value : '' ) ?: '#2563eb';
			case 'list':
				return array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', explode( ',', is_scalar( $value ) ? (string) $value : '' ) ) ) ) );
			case 'textarea':
				return sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' );
			case 'secret':
				$entered = is_scalar( $value ) ? trim( (string) $value ) : '';
				return '' !== $entered ? SecretStore::seal( sanitize_text_field( $entered ) ) : ( is_string( $current ) ? $current : '' );
			default:
				return sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		}
	}

	/** Downloads Google Fonts families listed in settings that are not stored yet, so they work in the editor and in print files. */
	private function importGoogleFonts( string $list ): string {
		$families = array_slice( array_values( array_filter( array_map( 'trim', explode( ',', $list ) ) ) ), 0, 10 );
		if ( array() === $families ) {
			return '';
		}
		$importer = new GoogleFontImporter( $this->container->get( FontRepository::class ), $this->container->get( StorageManager::class ) );
		$notes    = array();
		foreach ( $families as $family ) {
			$result = $importer->import( $family );
			if ( $result->isFail() ) {
				$notes[] = $result->message();
			} elseif ( $result->value()['added'] > 0 ) {
				/* translators: 1: family, 2: number of styles */
				$notes[] = sprintf( __( '%1$s downloaded (%2$d styles).', 'visuaro-product-designer-for-woocommerce' ), $result->value()['family'], $result->value()['added'] );
			}
		}
		return implode( ' ', $notes );
	}

	public function render(): void {
		/** @var Settings $settings */
		$settings = $this->container->get( Settings::class );
		$this->header();
		$this->view(
			'settings.php',
			array(
				'values'   => $settings->all(),
				'sections' => SettingsSchema::sections(),
				'nonce'    => wp_create_nonce( 'visuaro_settings' ),
				'docs_url' => admin_url( 'admin.php?page=visuaro-docs' ),
				'currency' => function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '',
			)
		);
		$this->footer();
	}
}
