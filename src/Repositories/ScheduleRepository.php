<?php
/**
 * Recurring schedule rules (not lessons).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * Schedule table access.
 */
final class ScheduleRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'schedules';
	}

	/**
	 * All rules, optionally of one teacher.
	 *
	 * @param int|null $teacher_id Teacher filter.
	 * @return array<int,array<string,mixed>>
	 */
	public static function all( ?int $teacher_id = null ): array {
		global $wpdb;
		$table = self::table();
		$where = null === $teacher_id ? '' : $wpdb->prepare( 'WHERE teacher_id = %d', $teacher_id );
		return $wpdb->get_results( "SELECT * FROM $table $where ORDER BY is_active DESC, weekday, start_time, id", ARRAY_A );
	}

	/**
	 * Active rules valid at some point in [from, to].
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	public static function active_between( string $from, string $to ): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $table WHERE is_active = 1 AND valid_from <= %s AND COALESCE( valid_to, '9999-12-31' ) >= %s ORDER BY id",
				$to,
				$from
			),
			ARRAY_A
		);
	}

	/**
	 * Weekly lessons of a student in [from, to] (= makeups per semester): the most rules active on one day,
	 * so a changed rule (old closed + new one) counts once.
	 *
	 * @param int    $student_id Student.
	 * @param string $from       Y-m-d.
	 * @param string $to         Y-m-d.
	 */
	public static function weekly_count( int $student_id, string $from, string $to ): int {
		global $wpdb;
		$table = self::table();
		$rules = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT valid_from, COALESCE( valid_to, '9999-12-31' ) AS valid_to FROM $table WHERE student_id = %d AND is_active = 1 AND valid_from <= %s AND COALESCE( valid_to, '9999-12-31' ) >= %s",
				$student_id,
				$to,
				$from
			),
			ARRAY_A
		);
		$max   = 0;
		foreach ( array_unique( [ $from, ...array_column( $rules, 'valid_from' ) ] ) as $day ) {
			$day = max( $day, $from );
			$max = max( $max, count( array_filter( $rules, static fn( array $r ): bool => $r['valid_from'] <= $day && $r['valid_to'] >= $day ) ) );
		}
		return $max;
	}

	/**
	 * First active rule of the same teacher or student that overlaps in weekday, time and validity.
	 *
	 * @param array<string,mixed> $rule       teacher_id, student_id, weekday, start_time, end_time, valid_from, valid_to.
	 * @param int                 $exclude_id Rule to ignore (when editing).
	 * @return array<string,mixed>|null
	 */
	public static function collision( array $rule, int $exclude_id = 0 ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM $table WHERE is_active = 1 AND id <> %d AND weekday = %d
				AND ( teacher_id = %d OR student_id = %d )
				AND start_time < %s AND end_time > %s
				AND valid_from <= %s AND COALESCE( valid_to, '9999-12-31' ) >= %s
				LIMIT 1",
				$exclude_id,
				$rule['weekday'],
				$rule['teacher_id'],
				$rule['student_id'],
				$rule['end_time'],
				$rule['start_time'],
				$rule['valid_to'] ?? '9999-12-31',
				$rule['valid_from']
			),
			ARRAY_A
		);
	}
}
