<?php
/**
 * Concrete lessons (historical occurrences).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * Lesson table access.
 */
final class LessonRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'lessons';
	}

	/**
	 * Full table name for joins from other repositories.
	 */
	public static function table_name(): string {
		return self::table();
	}

	/**
	 * Occurrence dates already generated for a rule in [from, to] (moved lessons included).
	 *
	 * @param int    $schedule_id Rule id.
	 * @param string $from        Y-m-d.
	 * @param string $to          Y-m-d.
	 * @return array<string,true> occurrence_date => true.
	 */
	public static function generated_dates( int $schedule_id, string $from, string $to ): array {
		global $wpdb;
		$table = self::table();
		$dates = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT occurrence_date FROM $table WHERE schedule_id = %d AND occurrence_date BETWEEN %s AND %s",
				$schedule_id,
				$from,
				$to
			)
		);
		return array_fill_keys( $dates, true );
	}

	/**
	 * First non-cancelled lesson on the date overlapping the time, with the same teacher or student.
	 *
	 * @param int    $teacher_id Actual teacher.
	 * @param int    $student_id Student.
	 * @param string $date       Y-m-d.
	 * @param string $start      H:i:s.
	 * @param string $end        H:i:s.
	 * @return array<string,mixed>|null
	 */
	public static function collision( int $teacher_id, int $student_id, string $date, string $start, string $end ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM $table WHERE lesson_date = %s AND status <> 'cancelled'
				AND ( actual_teacher_id = %d OR student_id = %d )
				AND start_time < %s AND end_time > %s
				LIMIT 1",
				$date,
				$teacher_id,
				$student_id,
				$end,
				$start
			),
			ARRAY_A
		);
	}

	/**
	 * Inserts a generated lesson; a duplicate (schedule_id, occurrence_date) is ignored.
	 *
	 * @param array<string,mixed> $rule Schedule row.
	 * @param string              $date Y-m-d.
	 * @return bool Whether a row was inserted.
	 */
	public static function insert_generated( array $rule, string $date ): bool {
		global $wpdb;
		$table = self::table();
		$now   = gmdate( 'Y-m-d H:i:s' );
		// INSERT IGNORE: the unique key makes concurrent runs harmless.
		return 1 === $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO $table
				( schedule_id, occurrence_date, student_id, scheduled_teacher_id, actual_teacher_id, lesson_date, start_time, end_time, status, payroll_status, created_at, updated_at )
				VALUES ( %d, %s, %d, %d, %d, %s, %s, %s, 'scheduled', 'pending', %s, %s )",
				$rule['id'],
				$date,
				$rule['student_id'],
				$rule['teacher_id'],
				$rule['teacher_id'],
				$date,
				$rule['start_time'],
				$rule['end_time'],
				$now,
				$now
			)
		);
	}

	/**
	 * Deletes untouched generated lessons (still scheduled, payroll pending) from a date on.
	 *
	 * Used when a rule ends or a no-teaching day is added: nothing happened on them yet, so no history is lost.
	 *
	 * @param string   $from        Y-m-d, first date affected.
	 * @param string   $to          Y-m-d, last date affected.
	 * @param int|null $schedule_id Only this rule, or all rules.
	 * @return int Rows deleted.
	 */
	public static function delete_untouched( string $from, string $to, ?int $schedule_id = null ): int {
		global $wpdb;
		$table = self::table();
		$rule  = null === $schedule_id ? 'schedule_id IS NOT NULL' : $wpdb->prepare( 'schedule_id = %d', $schedule_id );
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM $table WHERE $rule AND lesson_date BETWEEN %s AND %s
				AND lesson_date = occurrence_date AND status = 'scheduled' AND payroll_status = 'pending'",
				$from,
				$to
			)
		);
	}
}
