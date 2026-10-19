<?php
/**
 * Version pins: design versions used by a cart are kept by the version pruning.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Migrations;

use Visuaro\ProductDesigner\Database\Schema\SchemaDefinition;

defined( 'ABSPATH' ) || exit;

final class Version_002_VersionPins extends AbstractMigration {

	public function version(): int {
		return 2;
	}

	public function up(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		// dbDelta adds the new pinned_until column to design_versions.
		foreach ( SchemaDefinition::statements() as $sql ) {
			dbDelta( $sql );
		}
	}
}
