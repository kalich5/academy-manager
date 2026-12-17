<?php
/**
 * Teacher requests: the teacher asks, only the admin decides (MASTER.md "Teacher substitution", "Teacher requests").
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Lessons\Rules;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\RequestRepository;
use AcademyManager\Repositories\TeacherRepository;
use WP_Error;

/**
 * Create, withdraw, approve and reject requests.
 */
final class RequestService {

	public const TYPES = [ 'substitution', 'cancel_reschedule', 'lesson_issue', 'schedule_change', 'other' ];

	public const STATUSES = [ 'requested', 'approved', 'rejected', 'cancelled' ];

	/**
	 * Types that are about one lesson and change it when approved.
	 */
	private const LESSON_TYPES = [ 'substitution', 'cancel_reschedule' ];

	/**
	 * Teacher files a request.
	 *
	 * @param int                 $teacher_id Session teacher.
	 * @param array<string,mixed> $data       type, lesson_id, proposed_teacher_id (substitution), message.
	 * @param string              $now        Local "Y-m-d H:i:s".
	 */
	public static function create( int $teacher_id, array $data, string $now ): int|WP_Error {
		$type      = $data['type'] ?? null;
		$message   = Rules::note( $data['message'] ?? '' );
		$lesson_id = (int) ( $data['lesson_id'] ?? 0 );
		$proposed  = (int) ( $data['proposed_teacher_id'] ?? 0 );
		if ( ! in_array( $type, self::TYPES, true ) || null === $message || ( $proposed && 'substitution' !== $type ) ) {
			return Validate::invalid_input();
		}
		$is_lesson_type = in_array( $type, self::LESSON_TYPES, true );
		if ( $is_lesson_type && ! $lesson_id ) {
			return Validate::invalid_input();
		}
		if ( $lesson_id ) {
			$lesson = LessonService::own_lesson( $teacher_id, $lesson_id );
			if ( ! $lesson ) {
				return Validate::not_found();
			}
			if ( $is_lesson_type ) {
				if ( 'scheduled' !== $lesson['status'] || Rules::has_started( $lesson['lesson_date'], $lesson['start_time'], $now ) ) {
					return LessonService::processed();
				}
				if ( RequestRepository::open_for_lesson( $lesson_id ) ) {
					return LessonService::conflict( 'am_request_exists', __( 'There is already an open request for this lesson.', 'academy-manager' ) );
				}
			}
		}
		if ( $proposed && ! self::other_active_teacher( $proposed, $teacher_id ) ) {
			return Validate::invalid_input();
		}
		$row = [
			'teacher_id'          => $teacher_id,
			'type'                => $type,
			'lesson_id'           => $lesson_id ? $lesson_id : null,
			'message'             => $message,
			'status'              => 'requested',
			'proposed_teacher_id' => $proposed ? $proposed : null,
		];
		$id  = RequestRepository::insert_row( $row );
		AuditLog::record( 'teacher', $teacher_id, 'request_created', 'request', $id, $row );
		NotificationService::notify(
			'admin',
			0,
			'request_created',
			( $lesson_id ? NotificationService::lesson_params( $lesson_id ) : [] ) + [
				'teacher'    => NotificationService::teacher_name( $teacher_id ),
				'request_id' => (string) $id,
				'note'       => $message,
			]
		);
		return $id;
	}

	/**
	 * Teacher withdraws their own open request.
	 *
	 * @param int $teacher_id Session teacher.
	 * @param int $id         Request.
	 */
	public static function withdraw( int $teacher_id, int $id ): true|WP_Error {
		$request = RequestRepository::find( $id );
		if ( ! $request || (int) $request['teacher_id'] !== $teacher_id ) {
			return Validate::not_found();
		}
		if ( ! RequestRepository::resolve( $id, [ 'status' => 'cancelled' ] ) ) {
			return self::already_resolved();
		}
		AuditLog::record( 'teacher', $teacher_id, 'request_withdrawn', 'request', $id, [] );
		return true;
	}

	/**
	 * Admin approves. Substitution: the lesson goes to teacher_id (default: the proposed one) after a collision check.
	 * Cancel and make up later: the lesson is cancelled by the teacher; the admin then creates the makeup.
	 *
	 * Shortcut: the lesson changes before the request is claimed, so two admins approving the same request
	 * at the same moment could both change the lesson; fine for one office, lock the row if that changes.
	 *
	 * @param int                 $id       Request.
	 * @param array<string,mixed> $data     teacher_id, note.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function approve( int $id, array $data, int $admin_id ): true|WP_Error {
		$request = RequestRepository::find( $id );
		$note    = Rules::note( $data['note'] ?? '' );
		if ( ! $request ) {
			return Validate::not_found();
		}
		if ( null === $note ) {
			return Validate::invalid_input();
		}
		if ( 'requested' !== $request['status'] ) {
			return self::already_resolved();
		}
		$assigned = null;
		if ( 'substitution' === $request['type'] ) {
			$assigned = (int) ( $data['teacher_id'] ?? $request['proposed_teacher_id'] );
			$result   = LessonService::substitute( (int) $request['lesson_id'], $assigned, $admin_id );
		} elseif ( 'cancel_reschedule' === $request['type'] ) {
			$lesson = LessonRepository::find( (int) $request['lesson_id'] );
			if ( ! $lesson || 'scheduled' !== $lesson['status'] ) {
				return LessonService::processed();
			}
			$result = LessonService::admin_update(
				(int) $request['lesson_id'],
				[
					'status' => 'cancelled',
					'reason' => 'cancelled_by_teacher',
					'source' => 'teacher',
				],
				$admin_id
			);
		} else {
			$result = true;
		}
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		return self::close( $request, 'approved', $note, $admin_id, $assigned );
	}

	/**
	 * Admin rejects; the lesson stays as it was.
	 *
	 * @param int                 $id       Request.
	 * @param array<string,mixed> $data     note.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function reject( int $id, array $data, int $admin_id ): true|WP_Error {
		$request = RequestRepository::find( $id );
		$note    = Rules::note( $data['note'] ?? '' );
		if ( ! $request ) {
			return Validate::not_found();
		}
		if ( null === $note ) {
			return Validate::invalid_input();
		}
		return self::close( $request, 'rejected', $note, $admin_id, null );
	}

	/**
	 * Marks the request resolved and audits it.
	 *
	 * @param array<string,mixed> $request  Request row.
	 * @param string              $status   approved | rejected.
	 * @param string              $note     Resolution note ('' = none).
	 * @param int                 $admin_id Acting WP user.
	 * @param int|null            $assigned Substitute.
	 */
	private static function close( array $request, string $status, string $note, int $admin_id, ?int $assigned ): true|WP_Error {
		$columns = [
			'status'              => $status,
			'assigned_teacher_id' => $assigned,
			'resolved_by'         => $admin_id,
			'resolved_at'         => gmdate( 'Y-m-d H:i:s' ),
			'resolution_note'     => '' === $note ? null : $note,
		];
		if ( ! RequestRepository::resolve( (int) $request['id'], $columns ) ) {
			return self::already_resolved();
		}
		AuditLog::record( 'admin', $admin_id, 'request_' . $status, 'request', (int) $request['id'], array_filter( $columns, static fn( $v ) => null !== $v ) );
		$params = ( $request['lesson_id'] ? NotificationService::lesson_params( (int) $request['lesson_id'] ) : [] ) + [
			'request_id' => (string) $request['id'],
			'note'       => $note,
		];
		NotificationService::notify( 'teacher', (int) $request['teacher_id'], 'request_' . $status, $params );
		if ( $assigned ) {
			NotificationService::notify( 'teacher', $assigned, 'lesson_assigned', NotificationService::lesson_params( (int) $request['lesson_id'] ) );
		}
		return true;
	}

	/**
	 * Whether $id is an active teacher other than $self.
	 *
	 * @param int $id   Candidate.
	 * @param int $me   Requesting teacher.
	 */
	private static function other_active_teacher( int $id, int $me ): bool {
		$teacher = TeacherRepository::find( $id );
		return $teacher && (int) $teacher['is_active'] && $id !== $me;
	}

	/**
	 * 409 for a request that is no longer open.
	 */
	private static function already_resolved(): WP_Error {
		return LessonService::conflict( 'am_request_resolved', __( 'This request has already been resolved.', 'academy-manager' ) );
	}
}
