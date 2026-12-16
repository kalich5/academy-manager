<?php
/**
 * Configurable reasons for "not taught" and cancellations.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * Cancellation reason table access.
 */
final class CancellationReasonRepository extends BaseRepository {

	/**
	 * Built-in reasons: code => [ applies_to, payroll_rule, sort ].
	 * Absences count against the school/studio makeup limit ("threshold"); a teacher cancellation never does.
	 */
	public const DEFAULTS = [
		'child_absent'         => [ 'not_attended', 'threshold', 10 ],
		'cancelled_by_parent'  => [ 'both', 'threshold', 20 ],
		'cancelled_by_teacher' => [ 'both', 'non_payable', 30 ],
		'other'                => [ 'both', 'non_payable', 40 ],
	];

	/**
	 * Full table name for joins.
	 */
	public static function table_name(): string {
		return self::table();
	}

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'cancellation_reasons';
	}

	/**
	 * Reasons have no timestamps.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * Inserts missing built-in reasons; existing rows (admin changes) are kept.
	 */
	public static function seed(): void {
		global $wpdb;
		$table = self::table();
		foreach ( self::DEFAULTS as $code => [ $applies_to, $rule, $sort ] ) {
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO $table ( code, applies_to, payroll_rule, is_active, sort_order ) VALUES ( %s, %s, %s, 1, %d )",
					$code,
					$applies_to,
					$rule,
					$sort
				)
			);
		}
	}

	/**
	 * All reasons in display order.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results( "SELECT * FROM $table ORDER BY sort_order, id", ARRAY_A );
	}

	/**
	 * Active reason usable for a status, by code.
	 *
	 * @param string $code   Reason code.
	 * @param string $status not_attended | cancelled.
	 * @return array<string,mixed>|null
	 */
	public static function usable( string $code, string $status ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM $table WHERE code = %s AND is_active = 1 AND applies_to IN ( %s, 'both' )", $code, $status ),
			ARRAY_A
		);
	}

	/**
	 * Display label: built-in codes through gettext, admin-added from stored labels (Q6).
	 *
	 * @param array<string,mixed> $reason Row.
	 * @param string              $locale Teacher locale.
	 */
	public static function label( array $reason, string $locale ): string {
		$built_in = [
			'child_absent'         => __( 'Child absent', 'academy-manager' ),
			'cancelled_by_parent'  => __( 'Cancelled by parent', 'academy-manager' ),
			'cancelled_by_teacher' => __( 'Cancelled by teacher', 'academy-manager' ),
			'other'                => __( 'Other', 'academy-manager' ),
		];
		if ( isset( $built_in[ $reason['code'] ] ) ) {
			return $built_in[ $reason['code'] ];
		}
		$labels = json_decode( (string) $reason['labels'], true );
		return is_array( $labels ) ? (string) ( $labels[ $locale ] ?? $labels['cs_CZ'] ?? $reason['code'] ) : (string) $reason['code'];
	}
}
