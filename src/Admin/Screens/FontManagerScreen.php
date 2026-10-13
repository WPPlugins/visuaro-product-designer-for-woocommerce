<?php
/**
 * Font manager.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Application\Service\PrintFileService;
use Visuaro\ProductDesigner\Database\Repositories\FontRepository;
use Visuaro\ProductDesigner\Infrastructure\Font\TtfParser;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use Visuaro\ProductDesigner\Security\Sanitizer\FilenameSanitizer;
use Visuaro\ProductDesigner\Security\Validator\UploadValidator;
use Visuaro\ProductDesigner\Security\Validator\UploadedFile;
use Visuaro\ProductDesigner\Support\Json;

defined( 'ABSPATH' ) || exit;

final class FontManagerScreen extends AbstractScreen {

	public function slug(): string {
		return 'visuaro-fonts';
	}

	public function title(): string {
		return __( 'Fonts', 'visuaro-product-designer-for-woocommerce' );
	}

	public function capability(): string {
		return CapabilityMap::MANAGE_FONTS;
	}

	public function handle(): void {
		if ( empty( $_POST['dsgn_action'] ) || ! isset( $_POST['_dsgn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dsgn_nonce'] ) ), 'visuaro_fonts' ) || ! current_user_can( $this->capability() ) ) {
			return;
		}
		/** @var FontRepository $fonts */
		$fonts = $this->container->get( FontRepository::class );
		/** @var AuditLogger $audit */
		$audit  = $this->container->get( AuditLogger::class );
		$action = sanitize_key( (string) wp_unslash( $_POST['dsgn_action'] ) );
		if ( 'delete' === $action ) {
			$id  = absint( $_POST['font_id'] ?? 0 );
			$row = $fonts->find( $id );
			if ( null !== $row ) {
				/** @var StorageManager $storage */
				$storage = $this->container->get( StorageManager::class );
				foreach ( Json::decode( (string) $row['files'] ) ?? array() as $key ) {
					$storage->driver()->delete( (string) $key );
				}
				$fonts->delete( $id );
				$fonts->flushCache();
				$audit->record( 'font.deleted', 'font', $id );
			}
			$this->redirect( __( 'Font removed.', 'visuaro-product-designer-for-woocommerce' ) );
		}
		if ( 'google' === $action ) {
			$importer = new \Visuaro\ProductDesigner\Infrastructure\Font\GoogleFontImporter( $fonts, $this->container->get( StorageManager::class ) );
			$families = array_slice( array_values( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( (string) wp_unslash( $_POST['google_family'] ?? '' ) ) ) ) ) ), 0, 10 );
			$weights  = isset( $_POST['google_weights'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['google_weights'] ) ) : array( 400, 700 );
			$messages = array();
			$failed   = 0;
			foreach ( $families as $family ) {
				$result = $importer->import( $family, $weights, ! empty( $_POST['google_italic'] ) );
				if ( $result->isFail() ) {
					++$failed;
					$messages[] = $result->message();
					continue;
				}
				/* translators: 1: family, 2: number of styles added */
				$messages[] = sprintf( __( '%1$s: %2$d styles added.', 'visuaro-product-designer-for-woocommerce' ), $result->value()['family'], $result->value()['added'] );
				$audit->record( 'font.google_imported', 'font', $result->value()['family'] );
			}
			$this->redirect( array() === $messages ? __( 'Enter at least one family name.', 'visuaro-product-designer-for-woocommerce' ) : implode( ' ', $messages ), $failed === count( $families ) ? 'error' : 'success' );
		}
		$upload = UploadedFile::read( 'font_file' );
		if ( 'upload' === $action && null !== $upload ) {
			/** @var UploadValidator $validator */
			$validator = $this->container->get( UploadValidator::class );
			$checked   = $validator->validate( $upload, 'font' );
			if ( $checked->isFail() ) {
				$this->redirect( $checked->message(), 'error' );
			}
			$info = $checked->value();
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$bytes  = (string) file_get_contents( (string) $info['path'] );
			$parsed = in_array( $info['mime'], array( 'font/ttf', 'font/otf' ), true ) ? TtfParser::parse( $bytes ) : null;
			$family = sanitize_text_field( (string) wp_unslash( $_POST['family'] ?? '' ) ) ?: ( null !== $parsed ? preg_replace( '/[-_]?(Regular|Bold|Italic|Light|Medium)$/i', '', $parsed->postscriptName ) : FilenameSanitizer::displayName( (string) $info['name'] ) );
			$weight = isset( $_POST['weight'] ) ? absint( wp_unslash( $_POST['weight'] ) ) : 400;
			$style  = isset( $_POST['style'] ) && 'italic' === sanitize_key( wp_unslash( $_POST['style'] ) ) ? 'italic' : 'normal';
			/** @var StorageManager $storage */
			$storage   = $this->container->get( StorageManager::class );
			$extension = FilenameSanitizer::extensionFor( (string) $info['mime'] );
			$key       = $storage->newKey( 'private', $extension, 'fonts' );
			if ( ! $storage->driver()->put( $key, $bytes ) ) {
				$this->redirect( PrintFileService::notSavedMessage(), 'error' );
			}
			$id = $fonts->insert(
				array(
					'family'      => (string) $family,
					'style'       => $style,
					'weight'      => max( 100, min( 900, $weight ) ),
					'files'       => Json::encode( array( $extension => $key ) ),
					'license'     => sanitize_text_field( (string) wp_unslash( $_POST['license'] ?? '' ) ),
					'subsettable' => 1,
					'scripts'     => Json::encode( array( 'latin' ) ),
					'source'      => 'upload',
					'active'      => 1,
					'created_at'  => $fonts->now(),
				)
			);
			$fonts->flushCache();
			$audit->record( 'font.uploaded', 'font', $id );
			$this->redirect( null !== $parsed && $parsed->isCff ? __( 'Font uploaded. OpenType CFF fonts render in the browser but are outlined rather than embedded in PDF output; upload a TrueType version for live PDF text.', 'visuaro-product-designer-for-woocommerce' ) : __( 'Font uploaded.', 'visuaro-product-designer-for-woocommerce' ) );
		}
	}

	public function render(): void {
		/** @var FontRepository $fonts */
		$fonts = $this->container->get( FontRepository::class );
		$this->header();
		$this->view(
			'fonts.php',
			array(
				'fonts' => $fonts->listAll(),
				'nonce' => wp_create_nonce( 'visuaro_fonts' ),
			)
		);
		$this->footer();
	}
}
