<?php
/**
 * Clipart library screen.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Application\Service\ClipartLibrary;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use Visuaro\ProductDesigner\Security\Validator\UploadedFile;

defined( 'ABSPATH' ) || exit;

/**
 * Visuaro, Clipart: the shared artwork shoppers add from the editor's
 * Clipart panel. Bulk upload (every file through the upload validator and
 * SVG sanitizer), rename, categories, removal and the starter pack.
 */
final class ClipartScreen extends AbstractScreen {

	public const NONCE = 'visuaro_clipart';

	public function slug(): string {
		return 'visuaro-clipart';
	}

	public function title(): string {
		return __( 'Clipart library', 'visuaro-product-designer-for-woocommerce' );
	}

	public function menuLabel(): string {
		return __( 'Clipart', 'visuaro-product-designer-for-woocommerce' );
	}

	public function capability(): string {
		return CapabilityMap::MANAGE_ASSETS;
	}

	public function handle(): void {
		if ( empty( $_POST['dsgn_action'] ) || ! isset( $_POST['_dsgn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dsgn_nonce'] ) ), self::NONCE ) || ! current_user_can( $this->capability() ) ) {
			return;
		}
		/** @var ClipartLibrary $library */
		$library = $this->container->get( ClipartLibrary::class );
		/** @var AuditLogger $audit */
		$audit  = $this->container->get( AuditLogger::class );
		$action = sanitize_key( (string) wp_unslash( $_POST['dsgn_action'] ) );

		/**
		 * Fires when the clipart screen saves a form, after the nonce and the
		 * capability were checked and before the core changes are applied.
		 * Pro saves clipart prices here.
		 *
		 * @since 1.3.0
		 * @param string $action Form action: upload, save, categories or install_starter.
		 */
		do_action( 'visuaro/admin/clipart/saved', $action );

		if ( 'upload' === $action ) {
			$new      = sanitize_text_field( (string) wp_unslash( $_POST['new_category'] ?? '' ) );
			$category = '' !== $new ? $new : sanitize_key( (string) wp_unslash( $_POST['category'] ?? '' ) );
			$files    = UploadedFile::readMany( 'clipart_files' );
			if ( array() === $files ) {
				$this->redirect( __( 'Choose at least one file.', 'visuaro-product-designer-for-woocommerce' ), 'error' );
			}
			$added  = 0;
			$errors = array();
			foreach ( $files as $file ) {
				$result = $library->upload( $file, $category );
				if ( $result->isOk() ) {
					++$added;
					continue;
				}
				$errors[] = ( '' !== $file['name'] ? $file['name'] . ': ' : '' ) . $result->message();
			}
			if ( $added > 0 ) {
				$audit->record( 'clipart.uploaded', 'asset', (string) $added );
			}
			/* translators: %d: number of files added */
			$message = sprintf( _n( '%d clipart file added.', '%d clipart files added.', $added, 'visuaro-product-designer-for-woocommerce' ), $added );
			$this->redirect( trim( $message . ' ' . implode( ' ', array_slice( $errors, 0, 10 ) ) ), array() === $errors ? 'success' : ( $added > 0 ? 'warning' : 'error' ) );
		}

		if ( 'save' === $action ) {
			$remove   = sanitize_text_field( (string) wp_unslash( $_POST['remove_one'] ?? '' ) );
			$selected = isset( $_POST['selected'] ) && is_array( $_POST['selected'] ) ? array_values( array_map( 'strval', map_deep( wp_unslash( $_POST['selected'] ), 'sanitize_text_field' ) ) ) : array();
			$bulk     = empty( $_POST['bulk_apply'] ) ? '' : sanitize_key( (string) wp_unslash( $_POST['bulk_action'] ?? '' ) );
			if ( '' !== $remove ) {
				$removed = $library->remove( $remove );
				if ( $removed ) {
					$audit->record( 'clipart.removed', 'asset', $remove );
				}
				$this->redirect( $removed ? __( 'Clipart removed from the library.', 'visuaro-product-designer-for-woocommerce' ) : __( 'Asset not found.', 'visuaro-product-designer-for-woocommerce' ), $removed ? 'success' : 'error' );
			}
			$changed = 0;
			// Field values are sanitized per key below.
			$items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			foreach ( (array) $items as $uuid => $fields ) {
				if ( ! is_array( $fields ) || 1 !== preg_match( '/^[0-9a-fA-F-]{36}$/', (string) $uuid ) ) {
					continue;
				}
				$changes = array();
				if ( isset( $fields['name'] ) ) {
					$changes['name'] = sanitize_text_field( (string) $fields['name'] );
				}
				if ( isset( $fields['category'] ) ) {
					$changes['category'] = sanitize_key( (string) $fields['category'] );
				}
				if ( $library->update( (string) $uuid, $changes ) ) {
					++$changed;
				}
			}
			if ( 'remove' === $bulk && array() !== $selected ) {
				$count = 0;
				foreach ( $selected as $uuid ) {
					$count += $library->remove( $uuid ) ? 1 : 0;
				}
				$audit->record( 'clipart.removed', 'asset', (string) $count );
				/* translators: %d: number of clipart items */
				$this->redirect( sprintf( _n( '%d item removed from the library.', '%d items removed from the library.', $count, 'visuaro-product-designer-for-woocommerce' ), $count ) );
			}
			if ( 'move' === $bulk && array() !== $selected ) {
				$new      = sanitize_text_field( (string) wp_unslash( $_POST['bulk_new_category'] ?? '' ) );
				$category = '' !== $new ? $library->ensureCategory( $new ) : sanitize_key( (string) wp_unslash( $_POST['bulk_category'] ?? '' ) );
				$count    = 0;
				foreach ( $selected as $uuid ) {
					$count += $library->update( $uuid, array( 'category' => $category ) ) ? 1 : 0;
				}
				/* translators: %d: number of clipart items */
				$this->redirect( sprintf( _n( '%d item moved.', '%d items moved.', $count, 'visuaro-product-designer-for-woocommerce' ), $count ) );
			}
			$this->redirect( __( 'Clipart saved.', 'visuaro-product-designer-for-woocommerce' ) );
		}

		if ( 'categories' === $action ) {
			$delete = sanitize_key( (string) wp_unslash( $_POST['delete_category'] ?? '' ) );
			if ( '' !== $delete ) {
				$library->deleteCategory( $delete );
				$this->redirect( __( 'Category deleted. Its clipart is now uncategorised.', 'visuaro-product-designer-for-woocommerce' ) );
			}
			$names = isset( $_POST['category_names'] ) && is_array( $_POST['category_names'] ) ? array_map( 'strval', map_deep( wp_unslash( $_POST['category_names'] ), 'sanitize_text_field' ) ) : array();
			foreach ( $names as $slug => $name ) {
				$library->renameCategory( sanitize_key( (string) $slug ), $name );
			}
			$add = sanitize_text_field( (string) wp_unslash( $_POST['category_name'] ?? '' ) );
			if ( '' !== $add && '' === $library->ensureCategory( $add ) ) {
				$this->redirect( __( 'The category could not be added (the list holds up to 100 categories).', 'visuaro-product-designer-for-woocommerce' ), 'error' );
			}
			$this->redirect( __( 'Categories saved.', 'visuaro-product-designer-for-woocommerce' ) );
		}

		if ( 'install_starter' === $action ) {
			$counts = $library->installStarter( ! empty( $_POST['restore'] ) );
			$audit->record( 'clipart.starter_installed', 'asset', (string) $counts['installed'] );
			$this->redirect(
				/* translators: 1: items added, 2: items brought back */
				sprintf( __( 'Starter clipart: %1$d added, %2$d brought back.', 'visuaro-product-designer-for-woocommerce' ), $counts['installed'], $counts['restored'] ),
				$counts['failed'] > 0 ? 'warning' : 'success'
			);
		}
	}

	public function render(): void {
		/** @var ClipartLibrary $library */
		$library    = $this->container->get( ClipartLibrary::class );
		$categories = $library->categories();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only list filters.
		$filter = isset( $_GET['category'] ) ? sanitize_key( (string) wp_unslash( $_GET['category'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$items  = array();
		$counts = array( '' => 0 );
		foreach ( $library->rows() as $row ) {
			$item = $library->item( $row, $categories );
			$slug = (string) $item['categoryId'];
			$counts[ $slug ] = ( $counts[ $slug ] ?? 0 ) + 1;
			if ( '' !== $filter && ( '_none' === $filter ? '' !== $slug : $filter !== $slug ) ) {
				continue;
			}
			if ( '' !== $search && false === mb_stripos( (string) $item['name'], $search ) ) {
				continue;
			}
			$items[] = $item;
		}
		$this->header();
		$this->view(
			'clipart.php',
			array(
				'items'        => $items,
				'categories'   => $categories,
				'counts'       => $counts,
				'total'        => array_sum( $counts ),
				'filter'       => $filter,
				'search'       => $search,
				'nonce'        => wp_create_nonce( self::NONCE ),
				'starterCount' => $library->starterCount(),
				'maxMb'        => max( 1, (int) $this->container->get( \Visuaro\ProductDesigner\Admin\Settings\Settings::class )->int( 'max_upload_mb' ) ),
				'maxFiles'     => max( 1, (int) ini_get( 'max_file_uploads' ) ),
				'pageUrl'      => admin_url( 'admin.php?page=' . $this->slug() ),
			)
		);
		$this->footer();
	}
}
