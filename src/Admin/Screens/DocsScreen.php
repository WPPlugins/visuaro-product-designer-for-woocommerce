<?php
/**
 * Help and docs screen.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Admin\Docs\Documentation;
use Visuaro\ProductDesigner\Admin\Settings\SettingsSchema;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;

defined( 'ABSPATH' ) || exit;

/**
 * Explains every screen and every option. The settings reference is built
 * from SettingsSchema, so it always matches the settings screen.
 */
final class DocsScreen extends AbstractScreen {

	public function slug(): string {
		return 'visuaro-docs';
	}

	public function title(): string {
		return __( 'Visuaro help and docs', 'visuaro-product-designer-for-woocommerce' );
	}

	public function menuLabel(): string {
		return __( 'Help and docs', 'visuaro-product-designer-for-woocommerce' );
	}

	public function capability(): string {
		return CapabilityMap::VIEW_ORDERS;
	}

	public function render(): void {
		$this->header();
		$this->view(
			'docs.php',
			array(
				'topics'   => Documentation::topics(),
				'sections' => SettingsSchema::sections(),
				'settings' => admin_url( 'admin.php?page=visuaro-settings' ),
			)
		);
		$this->footer();
	}
}
