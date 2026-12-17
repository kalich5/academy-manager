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
	 * @param int    $exclude_id Lesson being moved.
	 * @return array<string,mixed>|null
	 */
	public static function collision( int $teacher_id, int $student_id, string $date, string $start, string $end, int $exclude_id = 0 ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM $table WHERE lesson_date = %s AND status <> 'cancelled' AND id <> %d
				AND ( actual_teacher_id = %d OR student_id = %d )
				AND start_time < %s AND end_time > %s
				LIMIT 1",
				$date,
				$exclude_id,
				$teacher_id,
				$student_id,
				$end,
				$start
			),
			ARRAY_A
		);
	}

	/**
	 * Processed lessons with what payroll needs: student mode, reason rule, planned teacher's name.
	 * Filter by actual teacher and/or student.
	 *
	 * @param string   $from       Y-m-d.
	 * @param string   $to         Y-m-d.
	 * @param int|null $teacher_id Actual teacher.
	 * @param int|null $student_id Student.
	 * @return array<int,array<string,mixed>>
	 */
	public static function processed( string $from, string $to, ?int $teacher_id = null, ?int $student_id = null ): array {
		global $wpdb;
		$table    = self::table();
		$students = StudentRepository::table_name();
		$reasons  = CancellationReasonRepository::table_name();
		$teachers = TeacherRepository::table_name();
		$sql      = "SELECT l.*, s.first_name, s.last_name, s.mode, r.code AS reason_code, r.payroll_rule,
				st.first_name AS scheduled_first_name, st.last_name AS scheduled_last_name
			FROM $table l
			JOIN $students s ON s.id = l.student_id
			LEFT JOIN $reasons r ON r.id = l.cancellation_reason_id
			LEFT JOIN $teachers st ON st.id = l.scheduled_teacher_id
			WHERE l.status <> 'scheduled' AND l.lesson_date BETWEEN %s AND %s";
		$args     = [ $from, $to ];
		if ( null !== $teacher_id ) {
			$sql   .= ' AND l.actual_teacher_id = %d';
			$args[] = $teacher_id;
		}
		if ( null !== $student_id ) {
			$sql   .= ' AND l.student_id = %d';
			$args[] = $student_id;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders in $sql above.
		return $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY l.lesson_date, l.start_time, l.id', ...$args ), ARRAY_A );
	}

	/**
	 * Lessons in [from, to] (before $before) still not recorded, optionally of one actual teacher.
	 *
	 * @param string   $from       Y-m-d.
	 * @param string   $to         Y-m-d.
	 * @param string   $before     Y-m-d: only lessons dated before this.
	 * @param int|null $teacher_id Actual teacher.
	 * @return array<int,array<string,mixed>>
	 */
	public static function unrecorded( string $from, string $to, string $before, ?int $teacher_id = null ): array {
		global $wpdb;
		$table = self::table();
		$sql   = "SELECT * FROM $table WHERE status = 'scheduled' AND lesson_date BETWEEN %s AND %s AND lesson_date < %s";
		$args  = [ $from, $to, $before ];
		if ( null !== $teacher_id ) {
			$sql   .= ' AND actual_teacher_id = %d';
			$args[] = $teacher_id;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders in $sql above.
		return $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY lesson_date, start_time', ...$args ), ARRAY_A );
	}

	/**
	 * The live (not cancelled) makeup of a lesson, if any.
	 *
	 * @param int $lesson_id Original lesson.
	 * @return array<string,mixed>|null
	 */
	public static function makeup_of( int $lesson_id ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE replacement_for_lesson_id = %d AND status <> 'cancelled' LIMIT 1", $lesson_id ), ARRAY_A );
	}

	/**
	 * Lessons a teacher teaches in [from, to], with student name and the teacher's own note.
	 *
	 * @param int    $teacher_id Actual teacher.
	 * @param string $from       Y-m-d.
	 * @param string $to         Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_teacher( int $teacher_id, string $from, string $to ): array {
		global $wpdb;
		$table    = self::table();
		$students = StudentRepository::table_name();
		$notes    = LessonNoteRepository::table_name();
		$reasons  = CancellationReasonRepository::table_name();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, s.first_name, s.last_name, s.mode, n.body AS note, r.code AS reason_code
				FROM $table l
				JOIN $students s ON s.id = l.student_id
				LEFT JOIN $notes n ON n.lesson_id = l.id AND n.teacher_id = %d
				LEFT JOIN $reasons r ON r.id = l.cancellation_reason_id
				WHERE l.actual_teacher_id = %d AND l.lesson_date BETWEEN %s AND %s
				ORDER BY l.lesson_date, l.start_time, l.id",
				$teacher_id,
				$teacher_id,
				$from,
				$to
			),
			ARRAY_A
		);
	}

	/**
	 * Lessons a teacher teaches or was planned for (handed to a substitute), for the calendar feed.
	 *
	 * @param int    $teacher_id Teacher.
	 * @param string $from       Y-m-d.
	 * @param string $to         Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_feed( int $teacher_id, string $from, string $to ): array {
		global $wpdb;
		$table    = self::table();
		$students = StudentRepository::table_name();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.*, s.first_name, s.last_name FROM $table l JOIN $students s ON s.id = l.student_id
				WHERE ( l.actual_teacher_id = %d OR l.scheduled_teacher_id = %d ) AND l.lesson_date BETWEEN %s AND %s
				ORDER BY l.lesson_date, l.start_time, l.id",
				$teacher_id,
				$teacher_id,
				$from,
				$to
			),
			ARRAY_A
		);
	}

	/**
	 * Admin list in [from, to], optionally filtered.
	 *
	 * @param string   $from       Y-m-d.
	 * @param string   $to         Y-m-d.
	 * @param int|null $teacher_id Actual or scheduled teacher.
	 * @param int|null $student_id Student.
	 * @return array<int,array<string,mixed>>
	 */
	public static function between( string $from, string $to, ?int $teacher_id = null, ?int $student_id = null ): array {
		global $wpdb;
		$table = self::table();
		$where = $wpdb->prepare( 'lesson_date BETWEEN %s AND %s', $from, $to );
		if ( $teacher_id ) {
			$where .= $wpdb->prepare( ' AND ( actual_teacher_id = %d OR scheduled_teacher_id = %d )', $teacher_id, $teacher_id );
		}
		if ( $student_id ) {
			$where .= $wpdb->prepare( ' AND student_id = %d', $student_id );
		}
		return $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY lesson_date, start_time, id", ARRAY_A );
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
