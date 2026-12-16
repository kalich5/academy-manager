<?php
/**
 * Students (minimum data: names and active flag).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

use AcademyManager\Database\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.

/**
 * Student table access.
 */
final class StudentRepository extends BaseRepository {

	/**
	 * Full table name for joins.
	 */
	public static function table_name(): string {
		return self::table();
	}

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'students';
	}

	/**
	 * All students, active first, by name.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		return $wpdb->get_results( "SELECT * FROM $table ORDER BY is_active DESC, last_name, first_name", ARRAY_A );
	}

	/**
	 * Active students assigned to a teacher on a date (filtered in SQL, never client-side).
	 *
	 * @param int    $teacher_id Teacher id.
	 * @param string $date       Y-m-d in the site timezone.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_teacher( int $teacher_id, string $date ): array {
		global $wpdb;
		$students    = self::table();
		$assignments = Schema::table( $wpdb->prefix, 'teacher_assignments' );
		return $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.
				"SELECT DISTINCT s.* FROM $students s JOIN $assignments a ON a.student_id = s.id
				WHERE a.teacher_id = %d AND a.valid_from <= %s AND ( a.valid_to IS NULL OR a.valid_to >= %s ) AND s.is_active = 1
				ORDER BY s.last_name, s.first_name",
				$teacher_id,
				$date,
				$date
			),
			ARRAY_A
		);
	}
}
