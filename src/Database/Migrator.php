<?php
/**
 * Creates and upgrades the plugin's tables.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Database;

/**
 * Schema versioning.
 */
final class Migrator {

	/**
	 * Bump when Schema changes or a data step is added.
	 */
	public const VERSION = 1;

	public const OPTION = 'academy_manager_db_version';

	/**
	 * Migrates only when the stored version is behind the code.
	 */
	public static function maybe_migrate(): void {
		if ( (int) get_option( self::OPTION, 0 ) < self::VERSION ) {
			self::migrate();
		}
	}

	/**
	 * Applies the full current schema with dbDelta, then records the version.
	 *
	 * Shortcut: no lock against two parallel requests; dbDelta is idempotent, so that is safe
	 * until a step changes data — add a lock (e.g. GET_LOCK) with the first data step.
	 *
	 * @return string[] dbDelta change messages (empty when the schema was already current).
	 */
	public static function migrate(): array {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$changes = dbDelta( Schema::create_statements( $wpdb->prefix, $wpdb->get_charset_collate() ) );
		update_option( self::OPTION, self::VERSION );
		return $changes;
	}
}
