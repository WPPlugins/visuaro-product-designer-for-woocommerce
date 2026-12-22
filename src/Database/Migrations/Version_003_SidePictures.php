<?php
/**
 * Side pictures: a design keeps one picture for every side that is used.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Migrations;

use Visuaro\ProductDesigner\Database\Schema\SchemaDefinition;

defined( 'ABSPATH' ) || exit;

final class Version_003_SidePictures extends AbstractMigration {

	public function version(): int {
		return 3;
	}

	public function up(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		// dbDelta adds the new previews column to designs.
		foreach ( SchemaDefinition::statements() as $sql ) {
			dbDelta( $sql );
		}
	}
}
