<?php
/**
 * Semesters entered by the admin each school year (UX decision 6).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * semesters access.
 */
final class SemesterRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'semesters';
	}

	/**
	 * All semesters, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( "SELECT * FROM $table ORDER BY date_from DESC", ARRAY_A );
	}

	/**
	 * The semester containing a date.
	 *
	 * @param string $date Y-m-d.
	 * @return array<string,mixed>|null
	 */
	public static function containing( string $date ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE date_from <= %s AND date_to >= %s LIMIT 1", $date, $date ), ARRAY_A );
	}

	/**
	 * Whether [from, to] overlaps an existing semester.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 */
	public static function overlaps( string $from, string $to ): bool {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $table WHERE date_from <= %s AND date_to >= %s LIMIT 1", $to, $from ) );
	}
}
