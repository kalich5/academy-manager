<?php
/**
 * Prepaid lesson packages (UX decision 5). A semester package also confirms that the student continues.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * student_packages access.
 */
final class PackageRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'student_packages';
	}

	/**
	 * Packages have only created_at.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * The package in use on a date: the newest one that started by then and has not ended.
	 *
	 * @param int    $student_id Student.
	 * @param string $date       Y-m-d.
	 * @return array<string,mixed>|null
	 */
	public static function current( int $student_id, string $date ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM $table WHERE student_id = %d AND date_from <= %s AND ( date_to IS NULL OR date_to >= %s ) ORDER BY date_from DESC, id DESC LIMIT 1",
				$student_id,
				$date,
				$date
			),
			ARRAY_A
		);
	}

	/**
	 * A student's packages, newest first.
	 *
	 * @param int $student_id Student.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_student( int $student_id ): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE student_id = %d ORDER BY date_from DESC, id DESC", $student_id ), ARRAY_A );
	}
}
