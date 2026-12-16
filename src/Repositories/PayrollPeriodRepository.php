<?php
/**
 * Payroll months (open / locked). Locking itself comes with payroll (Phase 8).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * Payroll period table access.
 */
final class PayrollPeriodRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'payroll_periods';
	}

	/**
	 * Periods have only created_at.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * Period row by "YYYY-MM".
	 *
	 * @param string $period Month.
	 * @return array<string,mixed>|null
	 */
	public static function find_by_period( string $period ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE period = %s", $period ), ARRAY_A );
	}

	/**
	 * Whether the month of a date is locked (lessons in it are read-only).
	 *
	 * @param string $date Y-m-d.
	 */
	public static function is_locked( string $date ): bool {
		global $wpdb;
		$table = self::table();
		return 'locked' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $table WHERE period = %s", substr( $date, 0, 7 ) ) );
	}
}
