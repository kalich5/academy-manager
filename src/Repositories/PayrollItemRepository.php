<?php
/**
 * Payroll snapshot written when a month is closed; closed months are never recalculated.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * payroll_items access.
 */
final class PayrollItemRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'payroll_items';
	}

	/**
	 * Items have only created_at.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * Items of a period with lesson and student data, by date.
	 *
	 * @param int      $period_id  Period.
	 * @param int|null $teacher_id Only this teacher.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_period( int $period_id, ?int $teacher_id = null ): array {
		global $wpdb;
		$table    = self::table();
		$lessons  = LessonRepository::table_name();
		$students = StudentRepository::table_name();
		$reasons  = CancellationReasonRepository::table_name();
		$teachers = TeacherRepository::table_name();
		$sql      = "SELECT i.*, l.lesson_date, l.start_time, l.end_time, s.first_name, s.last_name, r.code AS reason_code,
				st.first_name AS scheduled_first_name
			FROM $table i JOIN $lessons l ON l.id = i.lesson_id JOIN $students s ON s.id = l.student_id
			LEFT JOIN $reasons r ON r.id = l.cancellation_reason_id
			LEFT JOIN $teachers st ON st.id = l.scheduled_teacher_id
			WHERE i.payroll_period_id = %d";
		$args     = [ $period_id ];
		if ( null !== $teacher_id ) {
			$sql   .= ' AND i.teacher_id = %d';
			$args[] = $teacher_id;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders in $sql above.
		return $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY l.lesson_date, l.start_time, l.id', ...$args ), ARRAY_A );
	}

	/**
	 * Removes a period's snapshot (on unlock).
	 *
	 * @param int $period_id Period.
	 */
	public static function delete_period( int $period_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), [ 'payroll_period_id' => $period_id ] );
	}
}
