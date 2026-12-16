<?php
/**
 * Concrete lessons: attendance, cancellation, moving one occurrence, one-off lessons, notes.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Lessons\Rules;
use AcademyManager\Repositories\CancellationReasonRepository;
use AcademyManager\Repositories\LessonNoteRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\NoTeachingDayRepository;
use AcademyManager\Repositories\PayrollPeriodRepository;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Scheduling\Occurrences;
use AcademyManager\Settings;
use WP_Error;

/**
 * Every change is audited with old and new values; lessons in a locked payroll month are read-only.
 */
final class LessonService {

	/**
	 * Teacher marks a lesson taught or not taught (with a reason).
	 *
	 * @param int    $teacher_id  Session teacher.
	 * @param int    $lesson_id   Lesson.
	 * @param mixed  $status      completed | not_attended.
	 * @param mixed  $reason_code Required for not_attended.
	 * @param string $now         Local "Y-m-d H:i:s".
	 */
	public static function mark_attendance( int $teacher_id, int $lesson_id, mixed $status, mixed $reason_code, string $now ): true|WP_Error {
		$lesson = self::own_lesson( $teacher_id, $lesson_id );
		if ( ! $lesson ) {
			return Validate::not_found();
		}
		if ( ! in_array( $status, Rules::TEACHER_STATUSES, true ) ) {
			return Validate::invalid_input();
		}
		if ( 'cancelled' === $lesson['status'] ) {
			return self::conflict( 'am_lesson_cancelled', __( 'This lesson was cancelled.', 'academy-manager' ) );
		}
		if ( ! Rules::has_started( $lesson['lesson_date'], $lesson['start_time'], $now ) ) {
			return self::conflict( 'am_lesson_not_started', __( 'Attendance can be entered once the lesson has started.', 'academy-manager' ) );
		}
		return self::change_status( $lesson, $status, $reason_code, null, 'teacher', $teacher_id );
	}

	/**
	 * Teacher saves (or with an empty body deletes) their note on a lesson they teach.
	 *
	 * @param int   $teacher_id Session teacher.
	 * @param int   $lesson_id  Lesson.
	 * @param mixed $body       Note text.
	 */
	public static function save_note( int $teacher_id, int $lesson_id, mixed $body ): true|WP_Error {
		if ( ! self::own_lesson( $teacher_id, $lesson_id ) ) {
			return Validate::not_found();
		}
		$body = Rules::note( $body );
		if ( null === $body ) {
			return Validate::invalid_input();
		}
		LessonNoteRepository::save( $lesson_id, $teacher_id, $body );
		return true;
	}

	/**
	 * Admin creates a one-off lesson (e.g. a trial lesson) outside any rule.
	 *
	 * @param array<string,mixed> $data     teacher_id, student_id, lesson_date, start_time, end_time, is_trial.
	 * @param int                 $admin_id Acting WP user.
	 * @param array<string,mixed> $extra    Trusted columns set by code (makeup link).
	 */
	public static function create( array $data, int $admin_id, array $extra = [] ): int|WP_Error {
		$teacher_id = (int) ( $data['teacher_id'] ?? 0 );
		$student_id = (int) ( $data['student_id'] ?? 0 );
		if ( ! TeacherRepository::find( $teacher_id ) || ! StudentRepository::find( $student_id ) ) {
			return Validate::invalid_input();
		}
		$slot = self::slot( $data, $teacher_id, $student_id );
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		$row = $slot + [
			'student_id'           => $student_id,
			'scheduled_teacher_id' => $teacher_id,
			'actual_teacher_id'    => $teacher_id,
			'status'               => 'scheduled',
			'payroll_status'       => 'pending',
			'is_trial'             => rest_sanitize_boolean( $data['is_trial'] ?? false ) ? 1 : 0,
		];
		$row = $extra + $row;
		$id  = LessonRepository::insert_row( $row );
		AuditLog::record( 'admin', $admin_id, 'lesson_created', 'lesson', $id, $row );
		return $id;
	}

	/**
	 * Admin creates the makeup for a lesson that did not take place. The original stays untouched in history.
	 *
	 * @param int                 $original_id Lesson that did not take place.
	 * @param array<string,mixed> $data        lesson_date, start_time, end_time; teacher_id (default: the original's teacher).
	 * @param int                 $admin_id    Acting WP user.
	 */
	public static function create_makeup( int $original_id, array $data, int $admin_id ): int|WP_Error {
		$original = LessonRepository::find( $original_id );
		if ( ! $original ) {
			return Validate::not_found();
		}
		if ( ! in_array( $original['status'], [ 'not_attended', 'cancelled' ], true ) ) {
			return self::conflict( 'am_makeup_not_needed', __( 'Only a lesson that did not take place can be made up.', 'academy-manager' ) );
		}
		if ( LessonRepository::makeup_of( $original_id ) ) {
			return self::conflict( 'am_makeup_exists', __( 'This lesson already has a makeup lesson.', 'academy-manager' ) );
		}
		$data = [
			'teacher_id' => (int) ( $data['teacher_id'] ?? $original['actual_teacher_id'] ),
			'student_id' => (int) $original['student_id'],
		] + $data;
		return self::create(
			$data,
			$admin_id,
			[
				'is_makeup'                 => 1,
				'is_trial'                  => 0,
				'replacement_for_lesson_id' => $original_id,
			]
		);
	}

	/**
	 * Admin hands a scheduled lesson to a substitute (only an approved request does this, MASTER.md).
	 *
	 * @param int $lesson_id     Lesson.
	 * @param int $substitute_id Teacher who will teach it.
	 * @param int $admin_id      Acting WP user.
	 */
	public static function substitute( int $lesson_id, int $substitute_id, int $admin_id ): true|WP_Error {
		$lesson     = LessonRepository::find( $lesson_id );
		$substitute = TeacherRepository::find( $substitute_id );
		if ( ! $lesson ) {
			return Validate::not_found();
		}
		if ( ! $substitute || ! (int) $substitute['is_active'] || (int) $lesson['actual_teacher_id'] === $substitute_id ) {
			return Validate::invalid_input();
		}
		if ( 'scheduled' !== $lesson['status'] ) {
			return self::processed();
		}
		if ( PayrollPeriodRepository::is_locked( $lesson['lesson_date'] ) ) {
			return self::locked();
		}
		$collision = LessonRepository::collision( $substitute_id, (int) $lesson['student_id'], $lesson['lesson_date'], $lesson['start_time'], $lesson['end_time'], $lesson_id );
		if ( $collision ) {
			return new WP_Error(
				'am_lesson_collision',
				__( 'This time overlaps another lesson of the same teacher or student.', 'academy-manager' ),
				[
					'status'    => 409,
					'lesson_id' => (int) $collision['id'],
				]
			);
		}
		$new = [ 'actual_teacher_id' => $substitute_id ];
		LessonRepository::update( $lesson_id, $new + [ 'ics_sequence' => (int) $lesson['ics_sequence'] + 1 ] );
		AuditLog::record(
			'admin',
			$admin_id,
			'lesson_substituted',
			'lesson',
			$lesson_id,
			[
				'old' => array_intersect_key( $lesson, $new ),
				'new' => $new,
			]
		);
		return true;
	}

	/**
	 * Admin moves one occurrence (rule untouched) and/or sets its status.
	 *
	 * @param int                 $id       Lesson.
	 * @param array<string,mixed> $data     lesson_date, start_time, end_time; status, reason, source.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function admin_update( int $id, array $data, int $admin_id ): true|WP_Error {
		$lesson = LessonRepository::find( $id );
		if ( ! $lesson ) {
			return Validate::not_found();
		}
		$move   = array_intersect_key( $data, array_flip( [ 'lesson_date', 'start_time', 'end_time' ] ) );
		$status = array_key_exists( 'status', $data );
		if ( ! $move && ! $status ) {
			return Validate::invalid_input();
		}
		if ( $move ) {
			$error = self::move( $lesson, $move, $admin_id );
			if ( $error ) {
				return $error;
			}
			$lesson = LessonRepository::find( $id );
		}
		if ( $status ) {
			$source = $data['source'] ?? 'school';
			if ( ! in_array( $data['status'], Rules::STATUSES, true ) || ( 'cancelled' === $data['status'] && ! in_array( $source, Rules::SOURCES, true ) ) ) {
				return Validate::invalid_input();
			}
			return self::change_status( $lesson, $data['status'], $data['reason'] ?? null, $source, 'admin', $admin_id );
		}
		return true;
	}

	/**
	 * Admin changes how a reason is paid or switches it off (rules are configurable, never hardcoded).
	 *
	 * @param int                 $id       Reason id.
	 * @param array<string,mixed> $data     payroll_rule and/or is_active.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function update_reason( int $id, array $data, int $admin_id ): true|WP_Error {
		$reason = CancellationReasonRepository::find( $id );
		if ( ! $reason ) {
			return Validate::not_found();
		}
		$changes = [];
		if ( array_key_exists( 'payroll_rule', $data ) ) {
			if ( ! in_array( $data['payroll_rule'], Rules::PAYROLL_RULES, true ) ) {
				return Validate::invalid_input();
			}
			$changes['payroll_rule'] = $data['payroll_rule'];
		}
		if ( array_key_exists( 'is_active', $data ) ) {
			$changes['is_active'] = rest_sanitize_boolean( $data['is_active'] ) ? 1 : 0;
		}
		if ( ! $changes ) {
			return Validate::invalid_input();
		}
		CancellationReasonRepository::update( $id, $changes );
		AuditLog::record(
			'admin',
			$admin_id,
			'cancellation_reason_changed',
			'cancellation_reason',
			$id,
			[
				'old' => array_intersect_key( $reason, $changes ),
				'new' => $changes,
			]
		);
		return true;
	}

	/**
	 * Lesson of this teacher, or null (unknown and foreign look the same: no enumeration).
	 *
	 * @param int $teacher_id Session teacher.
	 * @param int $lesson_id  Lesson.
	 * @return array<string,mixed>|null
	 */
	public static function own_lesson( int $teacher_id, int $lesson_id ): ?array {
		$lesson = LessonRepository::find( $lesson_id );
		return $lesson && (int) $lesson['actual_teacher_id'] === $teacher_id ? $lesson : null;
	}

	/**
	 * Applies a status (+ reason) and the payroll status that follows from it.
	 *
	 * @param array<string,mixed> $lesson      Current row.
	 * @param string              $status      New status.
	 * @param mixed               $reason_code Reason code for not_attended / cancelled.
	 * @param string|null         $source      Cancellation source.
	 * @param string              $actor_type  teacher | admin.
	 * @param int                 $actor_id    Actor.
	 */
	private static function change_status( array $lesson, string $status, mixed $reason_code, ?string $source, string $actor_type, int $actor_id ): true|WP_Error {
		if ( PayrollPeriodRepository::is_locked( $lesson['lesson_date'] ) ) {
			return self::locked();
		}
		$reason = null;
		if ( in_array( $status, [ 'not_attended', 'cancelled' ], true ) ) {
			$reason = is_string( $reason_code ) ? CancellationReasonRepository::usable( $reason_code, $status ) : null;
			if ( ! $reason ) {
				return Validate::invalid_input();
			}
		}
		$new = [
			'status'                 => $status,
			'cancellation_reason_id' => $reason ? (int) $reason['id'] : null,
			'cancellation_source'    => 'cancelled' === $status ? $source : null,
			'payroll_status'         => Rules::payroll_status( $status, $reason['payroll_rule'] ?? null ),
		];
		LessonRepository::update( (int) $lesson['id'], $new + [ 'ics_sequence' => (int) $lesson['ics_sequence'] + 1 ] );
		AuditLog::record(
			$actor_type,
			$actor_id,
			'lesson_status_changed',
			'lesson',
			(int) $lesson['id'],
			[
				'old' => array_intersect_key( $lesson, $new ),
				'new' => $new,
			]
		);
		return true;
	}

	/**
	 * Moves a not-yet-processed lesson. occurrence_date stays, so generation still knows it exists.
	 *
	 * @param array<string,mixed> $lesson   Current row.
	 * @param array<string,mixed> $move     New date/time fields.
	 * @param int                 $admin_id Acting WP user.
	 */
	private static function move( array $lesson, array $move, int $admin_id ): ?WP_Error {
		if ( 'scheduled' !== $lesson['status'] ) {
			return self::processed();
		}
		if ( PayrollPeriodRepository::is_locked( $lesson['lesson_date'] ) ) {
			return self::locked();
		}
		$slot = self::slot( $move + $lesson, (int) $lesson['actual_teacher_id'], (int) $lesson['student_id'], (int) $lesson['id'] );
		if ( $slot instanceof WP_Error ) {
			return $slot;
		}
		LessonRepository::update( (int) $lesson['id'], $slot + [ 'ics_sequence' => (int) $lesson['ics_sequence'] + 1 ] );
		AuditLog::record(
			'admin',
			$admin_id,
			'lesson_moved',
			'lesson',
			(int) $lesson['id'],
			[
				'old' => array_intersect_key( $lesson, $slot ),
				'new' => $slot,
			]
		);
		return null;
	}

	/**
	 * Validates a date/time slot: valid length, open month, teaching day, no collision.
	 *
	 * @param array<string,mixed> $data       lesson_date, start_time, end_time.
	 * @param int                 $teacher_id Teacher.
	 * @param int                 $student_id Student.
	 * @param int                 $exclude_id Lesson being moved.
	 * @return array{lesson_date:string,start_time:string,end_time:string}|WP_Error
	 */
	private static function slot( array $data, int $teacher_id, int $student_id, int $exclude_id = 0 ): array|WP_Error {
		$slot = [
			'lesson_date' => Validate::date( $data['lesson_date'] ?? null ),
			'start_time'  => Validate::time( $data['start_time'] ?? null ),
			'end_time'    => Validate::time( $data['end_time'] ?? null ),
		];
		if ( in_array( null, $slot, true ) || ! in_array( Occurrences::minutes( $slot['start_time'], $slot['end_time'] ), Occurrences::LENGTHS, true ) ) {
			return Validate::invalid_input();
		}
		if ( PayrollPeriodRepository::is_locked( $slot['lesson_date'] ) ) {
			return self::locked();
		}
		if ( NoTeachingDayRepository::ranges( Settings::get( 'region_code' ), $slot['lesson_date'], $slot['lesson_date'] ) ) {
			return self::conflict( 'am_no_teaching_day', __( 'There is no teaching on this day.', 'academy-manager' ) );
		}
		$collision = LessonRepository::collision( $teacher_id, $student_id, $slot['lesson_date'], $slot['start_time'], $slot['end_time'], $exclude_id );
		if ( $collision ) {
			return new WP_Error(
				'am_lesson_collision',
				__( 'This time overlaps another lesson of the same teacher or student.', 'academy-manager' ),
				[
					'status'    => 409,
					'lesson_id' => (int) $collision['id'],
				]
			);
		}
		return $slot;
	}

	/**
	 * 409 for a lesson that is already recorded or cancelled.
	 */
	public static function processed(): WP_Error {
		return self::conflict( 'am_lesson_processed', __( 'This lesson has already been recorded or cancelled.', 'academy-manager' ) );
	}

	/**
	 * 409 for a locked payroll month.
	 */
	private static function locked(): WP_Error {
		return self::conflict( 'am_payroll_locked', __( 'This month is closed for payroll and can no longer be changed.', 'academy-manager' ) );
	}

	/**
	 * 409 with a code and message.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 */
	public static function conflict( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, [ 'status' => 409 ] );
	}
}
