<?php
/**
 * Teacher requests (substitution, cancel and make up later, other) — MASTER.md "Teacher requests".
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * Request table access.
 */
final class RequestRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'requests';
	}

	/**
	 * Requests with lesson, student and teacher names, newest first.
	 *
	 * @param int|null    $teacher_id Only this teacher's requests.
	 * @param string|null $status     Only this status.
	 * @param int|null    $lesson_id  Only requests about this lesson.
	 * @return array<int,array<string,mixed>>
	 */
	public static function list( ?int $teacher_id = null, ?string $status = null, ?int $lesson_id = null ): array {
		global $wpdb;
		$table    = self::table();
		$lessons  = LessonRepository::table_name();
		$students = StudentRepository::table_name();
		$teachers = TeacherRepository::table_name();
		$where    = [ '1=1' ];
		$args     = [];
		if ( null !== $teacher_id ) {
			$where[] = 'q.teacher_id = %d';
			$args[]  = $teacher_id;
		}
		if ( null !== $status ) {
			$where[] = 'q.status = %s';
			$args[]  = $status;
		}
		if ( null !== $lesson_id ) {
			$where[] = 'q.lesson_id = %d';
			$args[]  = $lesson_id;
		}
		$sql = "SELECT q.*, t.first_name AS teacher_first_name, t.last_name AS teacher_last_name,
				p.first_name AS proposed_first_name, p.last_name AS proposed_last_name,
				a.first_name AS assigned_first_name, a.last_name AS assigned_last_name,
				l.lesson_date, l.start_time, l.end_time, l.student_id,
				s.first_name AS student_first_name, s.last_name AS student_last_name
			FROM $table q
			JOIN $teachers t ON t.id = q.teacher_id
			LEFT JOIN $teachers p ON p.id = q.proposed_teacher_id
			LEFT JOIN $teachers a ON a.id = q.assigned_teacher_id
			LEFT JOIN $lessons l ON l.id = q.lesson_id
			LEFT JOIN $students s ON s.id = l.student_id
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY q.created_at DESC, q.id DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- placeholders built above.
		return $wpdb->get_results( $args ? $wpdb->prepare( $sql, ...$args ) : $sql, ARRAY_A );
	}

	/**
	 * The open request about a lesson, if any.
	 *
	 * @param int $lesson_id Lesson.
	 * @return array<string,mixed>|null
	 */
	public static function open_for_lesson( int $lesson_id ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE lesson_id = %d AND status = 'requested' LIMIT 1", $lesson_id ), ARRAY_A );
	}

	/**
	 * Moves a request out of "requested". Atomic: false when someone resolved it meanwhile.
	 *
	 * @param int                 $id      Request.
	 * @param array<string,mixed> $columns Status and resolution columns (names from code).
	 */
	public static function resolve( int $id, array $columns ): bool {
		global $wpdb;
		$columns = array_filter( $columns, static fn( $v ) => null !== $v ) + [ 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ];
		$set     = implode( ', ', array_map( static fn( $c ) => "$c = %s", array_keys( $columns ) ) );
		$table   = self::table();
		$args    = array_merge( array_values( $columns ), [ $id ] );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- column names from code, values prepared.
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE $table SET $set WHERE id = %d AND status = 'requested'", ...$args ) );
	}
}
