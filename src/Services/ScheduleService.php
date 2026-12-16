<?php
/**
 * Recurring schedule rules (admin only).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\AssignmentRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\ScheduleRepository;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Scheduling\Occurrences;
use WP_Error;

/**
 * A changed rule is "end the old one + create a new one", so lessons already generated keep their history.
 */
final class ScheduleService {

	/**
	 * Creates a rule after validation, assignment and collision checks.
	 *
	 * @param array<string,mixed> $data     teacher_id, student_id, weekday (1–7), start_time, end_time, valid_from, valid_to.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function create( array $data, int $admin_id ): int|WP_Error {
		$rule = [
			'teacher_id' => (int) ( $data['teacher_id'] ?? 0 ),
			'student_id' => (int) ( $data['student_id'] ?? 0 ),
			'weekday'    => filter_var(
				$data['weekday'] ?? null,
				FILTER_VALIDATE_INT,
				[
					'options' => [
						'min_range' => 1,
						'max_range' => 7,
					],
				]
			),
			'start_time' => Validate::time( $data['start_time'] ?? null ),
			'end_time'   => Validate::time( $data['end_time'] ?? null ),
			'valid_from' => Validate::date( $data['valid_from'] ?? null ),
			'valid_to'   => Validate::optional_date( $data['valid_to'] ?? null ),
		];
		if ( ! TeacherRepository::find( $rule['teacher_id'] ) || ! StudentRepository::find( $rule['student_id'] )
			|| false === $rule['weekday'] || ! $rule['start_time'] || ! $rule['end_time'] || ! $rule['valid_from']
			|| false === $rule['valid_to'] || ( $rule['valid_to'] && $rule['valid_to'] < $rule['valid_from'] )
			|| ! in_array( Occurrences::minutes( $rule['start_time'], $rule['end_time'] ), Occurrences::LENGTHS, true ) ) {
			return Validate::invalid_input();
		}
		$error = self::check( $rule );
		if ( $error ) {
			return $error;
		}

		$rule['is_active'] = 1;
		$id                = ScheduleRepository::insert_row( $rule );
		AuditLog::record( 'admin', $admin_id, 'schedule_created', 'schedule', $id, $rule );
		return $id;
	}

	/**
	 * Ends, reopens, deactivates or reactivates a rule. Untouched future lessons outside the new validity are removed.
	 *
	 * @param int                 $id       Rule id.
	 * @param array<string,mixed> $data     valid_to and/or is_active.
	 * @param int                 $admin_id Acting WP user.
	 * @param string              $today    Y-m-d in the site timezone.
	 */
	public static function update( int $id, array $data, int $admin_id, string $today ): true|WP_Error {
		$old = ScheduleRepository::find( $id );
		if ( ! $old ) {
			return Validate::not_found();
		}
		$rule = $old;
		if ( array_key_exists( 'valid_to', $data ) ) {
			$rule['valid_to'] = Validate::optional_date( $data['valid_to'] );
			if ( false === $rule['valid_to'] || ( $rule['valid_to'] && $rule['valid_to'] < $rule['valid_from'] ) ) {
				return Validate::invalid_input();
			}
		}
		if ( array_key_exists( 'is_active', $data ) ) {
			$rule['is_active'] = rest_sanitize_boolean( $data['is_active'] ) ? 1 : 0;
		}
		if ( (int) $rule['is_active'] ) {
			$error = self::check( $rule, $id );
			if ( $error ) {
				return $error;
			}
		}

		ScheduleRepository::update(
			$id,
			[
				'valid_to'  => $rule['valid_to'],
				'is_active' => (int) $rule['is_active'],
			]
		);
		// Deactivated: nothing from today on. Ended: nothing after valid_to.
		if ( ! (int) $rule['is_active'] ) {
			$removed_from = $today;
		} elseif ( $rule['valid_to'] ) {
			$removed_from = max( $today, gmdate( 'Y-m-d', strtotime( $rule['valid_to'] . ' +1 day UTC' ) ) );
		} else {
			$removed_from = null;
		}
		$removed = $removed_from ? LessonRepository::delete_untouched( $removed_from, '9999-12-31', $id ) : 0;

		AuditLog::record(
			'admin',
			$admin_id,
			'schedule_changed',
			'schedule',
			$id,
			[
				'old'             => [
					'valid_to'  => $old['valid_to'],
					'is_active' => (int) $old['is_active'],
				],
				'new'             => [
					'valid_to'  => $rule['valid_to'],
					'is_active' => (int) $rule['is_active'],
				],
				'lessons_removed' => $removed,
			]
		);
		return true;
	}

	/**
	 * Assignment must cover the rule; no overlapping rule of the same teacher or student.
	 *
	 * @param array<string,mixed> $rule       Rule.
	 * @param int                 $exclude_id Rule being edited.
	 */
	private static function check( array $rule, int $exclude_id = 0 ): ?WP_Error {
		// shortcut: checked only when the rule is saved; ending an assignment later does not end its rules — add that when assignments get an admin screen.
		if ( ! AssignmentRepository::covers( (int) $rule['teacher_id'], (int) $rule['student_id'], $rule['valid_from'], $rule['valid_to'] ) ) {
			return new WP_Error( 'am_not_assigned', __( 'The student is not assigned to this teacher for the whole period.', 'academy-manager' ), [ 'status' => 409 ] );
		}
		$collision = ScheduleRepository::collision( $rule, $exclude_id );
		if ( $collision ) {
			return new WP_Error(
				'am_schedule_collision',
				__( 'This time overlaps another lesson of the same teacher or student.', 'academy-manager' ),
				[
					'status'      => 409,
					'schedule_id' => (int) $collision['id'],
				]
			);
		}
		return null;
	}
}
