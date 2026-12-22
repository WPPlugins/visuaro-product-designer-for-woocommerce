<?php
/**
 * Versioned migration runner.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Applies every migration newer than the stored schema version, in order.
 * A lock transient prevents two requests from migrating at the same time.
 */
final class MigrationRunner {

	public const OPTION = 'visuaro_db_version';

	/** @var list<class-string<AbstractMigration>> */
	private const MIGRATIONS = array(
		Version_001_InitialSchema::class,
		Version_002_VersionPins::class,
		Version_003_SidePictures::class,
	);

	public function currentVersion(): int {
		return (int) get_option( self::OPTION, 0 );
	}

	public function latestVersion(): int {
		$latest = 0;
		foreach ( self::MIGRATIONS as $class ) {
			$latest = max( $latest, ( new $class() )->version() );
		}
		return $latest;
	}

	public function needsMigration(): bool {
		return $this->currentVersion() < $this->latestVersion();
	}

	/**
	 * @return list<int> Versions applied during this run.
	 */
	public function migrate(): array {
		if ( get_transient( 'visuaro_t_migrating' ) ) {
			return array();
		}
		set_transient( 'visuaro_t_migrating', 1, 5 * MINUTE_IN_SECONDS );

		$applied = array();
		$current = $this->currentVersion();
		try {
			foreach ( self::MIGRATIONS as $class ) {
				$migration = new $class();
				if ( $migration->version() <= $current ) {
					continue;
				}
				$migration->up();
				$current = $migration->version();
				update_option( self::OPTION, $current, false );
				$applied[] = $current;

				/**
				 * Fires after a schema migration is applied.
				 *
				 * @since 1.0.0
				 * @param int $version Version just applied.
				 */
				do_action( 'visuaro/database/migrated', $current );
			}
		} finally {
			delete_transient( 'visuaro_t_migrating' );
		}
		return $applied;
	}
}
