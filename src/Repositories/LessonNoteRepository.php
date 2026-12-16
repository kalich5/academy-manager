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
