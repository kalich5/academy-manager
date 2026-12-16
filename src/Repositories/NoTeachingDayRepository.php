<?php
/**
 * Holidays, school vacations and closures (local cache; no live API in normal use).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * No-teaching day table access.
 */
final class NoTeachingDayRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'no_teaching_days';
	}

	/**
	 * Rows of a region touching [from, to], oldest first.
	 *
	 * @param string $region Region code.
	 * @param string $from   Y-m-d.
	 * @param string $to     Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	public static function between( string $region, string $from, string $to ): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $table WHERE region_code = %s AND date_from <= %s AND date_to >= %s ORDER BY date_from, id",
				$region,
				$to,
				$from
			),
			ARRAY_A
		);
	}

	/**
	 * The same rows as inclusive [from, to] pairs for Occurrences.
	 *
	 * @param string $region Region code.
	 * @param string $from   Y-m-d.
	 * @param string $to     Y-m-d.
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function ranges( string $region, string $from, string $to ): array {
		return array_map( static fn( array $row ): array => [ $row['date_from'], $row['date_to'] ], self::between( $region, $from, $to ) );
	}

	/**
	 * Deletes one row.
	 *
	 * @param int $id Row id.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), [ 'id' => $id ] );
	}
}
