<?php
/**
 * Teacher-student assignments with validity dates (history is kept, never overwritten).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.

/**
 * Assignment table access.
 */
final class AssignmentRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'teacher_assignments';
	}

	/**
	 * Assignments have no updated_at: changes are new rows or a closed valid_to.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * All assignments, optionally of one teacher, newest first.
	 *
	 * @param int|null $teacher_id Teacher filter.
	 * @return array<int,array<string,mixed>>
	 */
	public static function all( ?int $teacher_id = null ): array {
		global $wpdb;
		$table = self::table();
		if ( null === $teacher_id ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
			return $wpdb->get_results( "SELECT * FROM $table ORDER BY valid_from DESC, id DESC", ARRAY_A );
		}
		return $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
			$wpdb->prepare( "SELECT * FROM $table WHERE teacher_id = %d ORDER BY valid_from DESC, id DESC", $teacher_id ),
			ARRAY_A
		);
	}

	/**
	 * Whether one assignment of the pair covers the whole period.
	 *
	 * @param int         $teacher_id Teacher id.
	 * @param int         $student_id Student id.
	 * @param string      $from       Y-m-d.
	 * @param string|null $to         Y-m-d or null (open).
	 */
	public static function covers( int $teacher_id, int $student_id, string $from, ?string $to ): bool {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
				"SELECT COUNT(*) FROM $table WHERE teacher_id = %d AND student_id = %d
				AND valid_from <= %s AND COALESCE( valid_to, '9999-12-31' ) >= %s",
				$teacher_id,
				$student_id,
				$from,
				$to ?? '9999-12-31'
			)
		);
	}

	/**
	 * Whether another assignment of the same teacher and student overlaps the period.
	 *
	 * @param int         $teacher_id Teacher id.
	 * @param int         $student_id Student id.
	 * @param string      $from       Y-m-d.
	 * @param string|null $to         Y-m-d or null (open).
	 * @param int         $exclude_id Assignment to ignore (when editing).
	 */
	public static function overlaps( int $teacher_id, int $student_id, string $from, ?string $to, int $exclude_id = 0 ): bool {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
				"SELECT COUNT(*) FROM $table WHERE teacher_id = %d AND student_id = %d AND id <> %d
				AND valid_from <= %s AND COALESCE( valid_to, '9999-12-31' ) >= %s",
				$teacher_id,
				$student_id,
				$exclude_id,
				$to ?? '9999-12-31',
				$from
			)
		);
	}
}
