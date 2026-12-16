<?php
/**
 * Teacher-student assignments (admin only; teachers can never change their own).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\AssignmentRepository;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Repositories\TeacherRepository;
use WP_Error;

/**
 * Assignment use cases. History is kept: an assignment is ended with valid_to, not deleted.
 */
final class AssignmentService {

	/**
	 * Assigns a student to a teacher from valid_from (to valid_to, or open-ended).
	 *
	 * @param array<string,mixed> $data     teacher_id, student_id, valid_from, valid_to (optional).
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function create( array $data, int $admin_id ): int|WP_Error {
		$teacher_id = (int) ( $data['teacher_id'] ?? 0 );
		$student_id = (int) ( $data['student_id'] ?? 0 );
		$from       = Validate::date( $data['valid_from'] ?? null );
		$to         = self::optional_date( $data['valid_to'] ?? null );
		if ( ! TeacherRepository::find( $teacher_id ) || ! StudentRepository::find( $student_id ) || ! $from || false === $to || ( $to && $to < $from ) ) {
			return Validate::invalid_input();
		}
		if ( AssignmentRepository::overlaps( $teacher_id, $student_id, $from, $to ) ) {
			return self::overlap_error();
		}

		$id = AssignmentRepository::insert_row(
			[
				'teacher_id' => $teacher_id,
				'student_id' => $student_id,
				'valid_from' => $from,
				'valid_to'   => $to,
				'created_by' => $admin_id,
			]
		);
		AuditLog::record(
			'admin',
			$admin_id,
			'assignment_created',
			'teacher_assignment',
			$id,
			[
				'teacher_id' => $teacher_id,
				'student_id' => $student_id,
				'valid_from' => $from,
				'valid_to'   => $to,
			]
		);
		return $id;
	}

	/**
	 * Sets or clears the end date of an assignment.
	 *
	 * @param int   $id       Assignment id.
	 * @param mixed $valid_to Y-m-d, or null/'' for open-ended.
	 * @param int   $admin_id Acting WP user.
	 */
	public static function set_end( int $id, mixed $valid_to, int $admin_id ): true|WP_Error {
		$assignment = AssignmentRepository::find( $id );
		if ( ! $assignment ) {
			return Validate::not_found();
		}
		$to = self::optional_date( $valid_to );
		if ( false === $to || ( $to && $to < $assignment['valid_from'] ) ) {
			return Validate::invalid_input();
		}
		if ( AssignmentRepository::overlaps( (int) $assignment['teacher_id'], (int) $assignment['student_id'], $assignment['valid_from'], $to, $id ) ) {
			return self::overlap_error();
		}
		AssignmentRepository::update( $id, [ 'valid_to' => $to ] );
		AuditLog::record(
			'admin',
			$admin_id,
			'assignment_end_changed',
			'teacher_assignment',
			$id,
			[
				'old' => $assignment['valid_to'],
				'new' => $to,
			]
		);
		return true;
	}

	/**
	 * Null for empty input, the date when valid, false when invalid.
	 *
	 * @param mixed $value Input.
	 */
	private static function optional_date( mixed $value ): string|null|false {
		if ( null === $value || '' === $value ) {
			return null;
		}
		return Validate::date( $value ) ?? false;
	}

	/**
	 * 409 for an overlapping assignment of the same pair.
	 */
	private static function overlap_error(): WP_Error {
		return new WP_Error( 'am_assignment_overlap', __( 'This student is already assigned to this teacher in that period.', 'academy-manager' ), [ 'status' => 409 ] );
	}
}
