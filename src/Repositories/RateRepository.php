<?php
/**
 * Per-teacher lesson prices with a valid-from date (UX decision 2).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * teacher_rates access.
 */
final class RateRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'teacher_rates';
	}

	/**
	 * Rates have only created_at.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * A teacher's rate history, newest first.
	 *
	 * @param int $teacher_id Teacher.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_teacher( int $teacher_id ): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE teacher_id = %d ORDER BY valid_from DESC, id DESC", $teacher_id ), ARRAY_A );
	}

	/**
	 * The rate valid on a date: the newest row with valid_from <= date.
	 *
	 * @param int    $teacher_id Teacher.
	 * @param string $date       Y-m-d.
	 * @return array<string,mixed>|null
	 */
	public static function valid_on( int $teacher_id, string $date ): ?array {
		foreach ( self::for_teacher( $teacher_id ) as $rate ) {
			if ( $rate['valid_from'] <= $date ) {
				return $rate;
			}
		}
		return null;
	}
}
