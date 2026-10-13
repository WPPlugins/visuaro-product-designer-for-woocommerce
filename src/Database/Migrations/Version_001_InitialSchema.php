<?php
/**
 * Initial schema.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Migrations;

use Visuaro\ProductDesigner\Database\Schema\SchemaDefinition;

defined( 'ABSPATH' ) || exit;

final class Version_001_InitialSchema extends AbstractMigration {

	public function version(): int {
		return 1;
	}

	public function up(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( SchemaDefinition::statements() as $sql ) {
			dbDelta( $sql );
		}
	}
}
