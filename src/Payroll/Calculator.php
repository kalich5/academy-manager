<?php
/**
 * Pure payroll rules (no database): lesson type in the report, amount, makeup limit.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Payroll;

use AcademyManager\Scheduling\Occurrences;

/**
 * Rules from MASTER.md "Decisions from the UX handoff" 2–4.
 */
final class Calculator {

	public const TYPES = [ 'taught', 'substitution', 'makeup', 'trial', 'paid_cancelled' ];

	/**
	 * Report type of a payable lesson.
	 *
	 * @param array<string,mixed> $lesson Lesson row (status, is_trial, is_makeup, scheduled/actual teacher).
	 */
	public static function type( array $lesson ): string {
		if ( 'completed' !== $lesson['status'] ) {
			return 'paid_cancelled';
		}
		if ( (int) $lesson['is_trial'] ) {
			return 'trial';
		}
		if ( (int) $lesson['scheduled_teacher_id'] !== (int) $lesson['actual_teacher_id'] ) {
			return 'substitution';
		}
		return (int) $lesson['is_makeup'] ? 'makeup' : 'taught';
	}

	/**
	 * Price of one lesson in minor units: the rate for its length, or the trial price for a taught trial lesson.
	 * Null when there is no rate (payroll cannot be closed then).
	 *
	 * @param array<string,mixed>      $lesson Lesson row.
	 * @param array<string,mixed>|null $rate   teacher_rates row valid on the lesson date.
	 */
	public static function amount( array $lesson, ?array $rate ): ?int {
		if ( ! $rate ) {
			return null;
		}
		if ( 'trial' === self::type( $lesson ) ) {
			return (int) $rate['price_trial_minor'];
		}
		$minutes = Occurrences::minutes( $lesson['start_time'], $lesson['end_time'] );
		return in_array( $minutes, Occurrences::LENGTHS, true ) ? (int) $rate[ "price_{$minutes}_minor" ] : null;
	}

	/**
	 * Payroll status of a student-caused absence ("threshold" reason).
	 *
	 * School/studio: the first $entitlement absences in a semester are made up (not paid),
	 * later ones are forfeited from the prepaid lessons and paid to the teacher.
	 * Home: always by agreement, so the admin decides ('pending'). No semester known: 'pending' too.
	 *
	 * @param string   $mode        Student mode.
	 * @param int|null $position    0-based position of this absence in the semester, null without semester.
	 * @param int      $entitlement Makeups in the semester (weekly lessons).
	 */
	public static function threshold_status( string $mode, ?int $position, int $entitlement ): string {
		if ( 'home' === $mode || null === $position ) {
			return 'pending';
		}
		return $position < $entitlement ? 'non_payable' : 'payable';
	}
}
