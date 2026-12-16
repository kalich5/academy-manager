<?php
/**
 * Occurrences generation skipped because of a collision (open question Q7).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * Generation issue table access.
 */
final class GenerationIssueRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'generation_issues';
	}

	/**
	 * Issues have no updated_at.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * Records an issue once per (rule, date, kind).
	 *
	 * @param int    $schedule_id   Rule id.
	 * @param string $date          Occurrence date.
	 * @param string $issue         teacher_collision | student_collision.
	 * @param int    $conflicting_id Lesson that blocks it.
	 */
	public static function record( int $schedule_id, string $date, string $issue, int $conflicting_id ): void {
		global $wpdb;
		$table = self::table();
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO $table ( schedule_id, occurrence_date, issue, conflicting_lesson_id, created_at ) VALUES ( %d, %s, %s, %d, %s )",
				$schedule_id,
				$date,
				$issue,
				$conflicting_id,
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * Open issues, oldest occurrence first. An issue whose lesson exists by now (conflict gone, rerun) is not open.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function open(): array {
		global $wpdb;
		$table   = self::table();
		$lessons = LessonRepository::table_name();
		return $wpdb->get_results(
			"SELECT i.* FROM $table i WHERE i.resolved_at IS NULL
			AND NOT EXISTS ( SELECT 1 FROM $lessons l WHERE l.schedule_id = i.schedule_id AND l.occurrence_date = i.occurrence_date )
			ORDER BY i.occurrence_date, i.id",
			ARRAY_A
		);
	}
}
