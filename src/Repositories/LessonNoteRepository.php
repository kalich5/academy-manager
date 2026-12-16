<?php
/**
 * Teacher notes on lessons (one per teacher per lesson), kept apart from lesson metadata and payroll.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * Lesson note table access.
 */
final class LessonNoteRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'lesson_notes';
	}

	/**
	 * Full table name for joins.
	 */
	public static function table_name(): string {
		return self::table();
	}

	/**
	 * The teacher's note on a lesson.
	 *
	 * @param int $lesson_id  Lesson.
	 * @param int $teacher_id Teacher.
	 * @return array<string,mixed>|null
	 */
	public static function find_for( int $lesson_id, int $teacher_id ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE lesson_id = %d AND teacher_id = %d", $lesson_id, $teacher_id ), ARRAY_A );
	}

	/**
	 * The teacher's notes on earlier lessons of the same student, newest first.
	 *
	 * @param int    $teacher_id Teacher.
	 * @param int    $student_id Student.
	 * @param string $before     Y-m-d (exclusive).
	 * @param int    $limit      Max rows.
	 * @return array<int,array{date:string,body:string}>
	 */
	public static function previous( int $teacher_id, int $student_id, string $before, int $limit = 5 ): array {
		global $wpdb;
		$table   = self::table();
		$lessons = LessonRepository::table_name();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.lesson_date AS date, n.body FROM $table n JOIN $lessons l ON l.id = n.lesson_id
				WHERE n.teacher_id = %d AND l.student_id = %d AND l.lesson_date < %s
				ORDER BY l.lesson_date DESC, l.start_time DESC LIMIT %d",
				$teacher_id,
				$student_id,
				$before,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Creates, updates or (empty body) deletes the teacher's note.
	 *
	 * @param int    $lesson_id  Lesson.
	 * @param int    $teacher_id Teacher.
	 * @param string $body       Validated body.
	 */
	public static function save( int $lesson_id, int $teacher_id, string $body ): void {
		global $wpdb;
		$note = self::find_for( $lesson_id, $teacher_id );
		if ( '' === $body ) {
			if ( $note ) {
				$wpdb->delete( self::table(), [ 'id' => $note['id'] ] );
			}
			return;
		}
		if ( $note ) {
			self::update( (int) $note['id'], [ 'body' => $body ] );
			return;
		}
		self::insert_row(
			[
				'lesson_id'  => $lesson_id,
				'teacher_id' => $teacher_id,
				'body'       => $body,
			]
		);
	}
}
