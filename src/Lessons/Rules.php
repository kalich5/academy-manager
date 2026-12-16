<?php
/**
 * Lesson state rules. Pure PHP (no WordPress), unit-tested.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Lessons;

/**
 * Lesson status and payroll status stay separate; this maps one onto the other.
 */
final class Rules {

	public const STATUSES         = [ 'scheduled', 'completed', 'not_attended', 'cancelled' ];
	public const TEACHER_STATUSES = [ 'completed', 'not_attended' ];
	public const SOURCES          = [ 'child', 'parent', 'teacher', 'school', 'other' ];
	public const PAYROLL_RULES    = [ 'non_payable', 'payable', 'threshold' ];

	/**
	 * Payroll status after a status change.
	 *
	 * "threshold" stays pending: the payroll run decides it with the student's makeup limit (UX handoff decision 4).
	 *
	 * @param string      $status       New lesson status.
	 * @param string|null $payroll_rule Rule of the reason (not_attended / cancelled), null otherwise.
	 */
	public static function payroll_status( string $status, ?string $payroll_rule ): string {
		if ( 'completed' === $status ) {
			return 'payable';
		}
		if ( 'scheduled' === $status ) {
			return 'pending';
		}
		return match ( $payroll_rule ) {
			'payable'     => 'payable',
			'non_payable' => 'non_payable',
			default       => 'pending',
		};
	}

	/**
	 * Whether the lesson has started in local time (teachers mark attendance only afterwards, Q13).
	 *
	 * @param string $lesson_date Y-m-d.
	 * @param string $start_time  H:i:s.
	 * @param string $now         Local "Y-m-d H:i:s".
	 */
	public static function has_started( string $lesson_date, string $start_time, string $now ): bool {
		return "$lesson_date $start_time" <= $now;
	}

	/**
	 * Note body: trimmed, at most 2000 characters; '' means "delete my note".
	 *
	 * @param mixed $value Input.
	 */
	public static function note( mixed $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( $value );
		return mb_strlen( $value ) <= 2000 ? $value : null;
	}
}
