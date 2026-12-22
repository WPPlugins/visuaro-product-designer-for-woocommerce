<?php
/**
 * Template library and print area editor.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Application\Service\TemplateService;
use Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\PrintArea\TemplatePresets;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use Visuaro\ProductDesigner\Security\Validator\UploadValidator;
use Visuaro\ProductDesigner\Security\Validator\UploadedFile;

defined( 'ABSPATH' ) || exit;

final class TemplateLibraryScreen extends AbstractScreen {

	public function slug(): string {
		return 'visuaro-templates';
	}

	public function title(): string {
		return __( 'Templates and print areas', 'visuaro-product-designer-for-woocommerce' );
	}

	public function menuLabel(): string {
		return __( 'Templates', 'visuaro-product-designer-for-woocommerce' );
	}

	public function capability(): string {
		return CapabilityMap::MANAGE_TEMPLATES;
	}

	public function handle(): void {
		if ( empty( $_POST['dsgn_action'] ) || ! isset( $_POST['_dsgn_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_dsgn_nonce'] ) ), 'visuaro_templates' ) || ! current_user_can( $this->capability() ) ) {
			return;
		}
		$action = sanitize_key( (string) wp_unslash( $_POST['dsgn_action'] ) );
		/** @var TemplateService $service */
		$service = $this->container->get( TemplateService::class );
		if ( 'install_bundled' === $action ) {
			$count = $service->installBundled();
			/* translators: %d: number of templates */
			$this->redirect( sprintf( __( '%d bundled templates installed or refreshed.', 'visuaro-product-designer-for-woocommerce' ), $count ) );
		}
		if ( 'install_new' === $action ) {
			$count = $service->installBundled( true );
			/* translators: %d: number of templates */
			$this->redirect( sprintf( _n( '%d new product template added.', '%d new product templates added.', $count, 'visuaro-product-designer-for-woocommerce' ), $count ) );
		}
		$upload = UploadedFile::read( 'template_zip' );
		if ( 'import_zip' === $action && null !== $upload ) {
			/** @var UploadValidator $validator */
			$validator = $this->container->get( UploadValidator::class );
			$checked   = $validator->validate( $upload, 'template' );
			if ( $checked->isFail() ) {
				$this->redirect( $checked->message(), 'error' );
			}
			$result = $service->importZip( (string) $checked->value()['path'] );
			$this->redirect( $result->isOk() ? __( 'Template imported.', 'visuaro-product-designer-for-woocommerce' ) : $result->message(), $result->isOk() ? 'success' : 'error' );
		}
	}

	public function render(): void {
		/** @var TemplateRepository $templates */
		$templates = $this->container->get( TemplateRepository::class );
		/** @var PrintAreaRepository $areas */
		$areas = $this->container->get( PrintAreaRepository::class );
		/** @var StorageManager $storage */
		$storage = $this->container->get( StorageManager::class );
		$edit_id = isset( $_GET['template'] ) ? absint( $_GET['template'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->header();
		if ( $edit_id > 0 ) {
			$row = $templates->find( $edit_id );
			if ( null !== $row ) {
				$manifest = $templates->manifest( $row );
				$layers   = array();
				foreach ( $manifest['layers'] ?? array() as $layer ) {
					if ( is_array( $layer ) && ! empty( $layer['src'] ) ) {
						$src      = (string) $layer['src'];
						$url      = strncmp( $src, 'library/', strlen( 'library/' ) ) === 0 ? VISUARO_URL . $src : ( $storage->driver()->publicUrl( $src ) ?? $src );
						$layers[] = array(
							'role' => (string) ( $layer['role'] ?? 'base' ),
							'view' => (string) ( $layer['view'] ?? '*' ),
							'url'  => $url,
							'src'  => $src,
						);
					}
				}
				$this->view(
					'template-editor.php',
					array(
						'data' => array(
							'id'        => (int) $row['id'],
							'name'      => (string) $row['name'],
							'category'  => (string) $row['category'],
							'views'     => array_values(
								array_filter(
									$manifest['views'] ?? array(
										array(
											'id'   => 'front',
											'name' => 'Front',
										),
									),
									'is_array'
								)
							),
							'layers'    => $layers,
							'areas'     => array_map( static fn( array $a ): array => PrintArea::fromArray( $a )->toArray(), $areas->listForTemplate( $edit_id ) ),
							'colorways' => array_values( array_filter( $manifest['colorways'] ?? array(), 'is_array' ) ),
							'physical'  => (object) ( $manifest['physical'] ?? array() ),
							'methods'   => \Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod::values(),
						),
					)
				);
				$this->footer();
				return;
			}
		}
		$installed = $templates->listByType( 'mockup', null, 500 );
		/** @var TemplateService $service */
		$service = $this->container->get( TemplateService::class );
		$this->view(
			'templates.php',
			array(
				'templates' => $installed,
				'new_count' => array() === $installed ? 0 : $service->countNewBundled(),
				'nonce'     => wp_create_nonce( 'visuaro_templates' ),
				'presets'   => TemplatePresets::all(),
			)
		);
		$this->footer();
	}
}
