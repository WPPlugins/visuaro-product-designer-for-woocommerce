<?php
/**
 * Base migration.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Migrations;

defined( 'ABSPATH' ) || exit;

abstract class AbstractMigration {

	/**
	 * Monotonic schema version this migration brings the site to.
	 */
	abstract public function version(): int;

	abstract public function up(): void;
}
