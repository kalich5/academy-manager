<?php
/**
 * Semesters and prepaid packages (UX decisions 5–6).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\PackageRepository;
use AcademyManager\Repositories\SemesterRepository;
use AcademyManager\Repositories\StudentRepository;
use WP_Error;

/**
 * Admin enters semester dates per school year and, per semester, the students who continue (= a package).
 */
final class StudentPlanService {

	/**
	 * Creates a semester; semesters never overlap.
	 *
	 * @param array<string,mixed> $data     school_year (e.g. 2026/27), name, date_from, date_to.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function create_semester( array $data, int $admin_id ): int|WP_Error {
		$row = [
			'school_year' => is_string( $data['school_year'] ?? null ) && preg_match( '/^\d{4}\/\d{2,4}$/', $data['school_year'] ) ? $data['school_year'] : null,
			'name'        => Validate::name( $data['name'] ?? null ),
			'date_from'   => Validate::date( $data['date_from'] ?? null ),
			'date_to'     => Validate::date( $data['date_to'] ?? null ),
		];
		if ( in_array( null, $row, true ) || $row['date_to'] < $row['date_from'] ) {
			return Validate::invalid_input();
		}
		if ( SemesterRepository::overlaps( $row['date_from'], $row['date_to'] ) ) {
			return new WP_Error( 'am_semester_overlap', __( 'This semester overlaps another one.', 'academy-manager' ), [ 'status' => 409 ] );
		}
		$id = SemesterRepository::insert_row( $row );
		AuditLog::record( 'admin', $admin_id, 'semester_created', 'semester', $id, $row );
		return $id;
	}

	/**
	 * Adds a prepaid package: for a semester (school/studio) or from a date (home, number of lessons).
	 *
	 * @param int                 $student_id Student.
	 * @param array<string,mixed> $data       lessons_total; semester_id, or date_from (+ date_to); note.
	 * @param int                 $admin_id   Acting WP user.
	 */
	public static function create_package( int $student_id, array $data, int $admin_id ): int|WP_Error {
		if ( ! StudentRepository::find( $student_id ) ) {
			return Validate::not_found();
		}
		$total = Validate::count( $data['lessons_total'] ?? null, 1, 500 );
		if ( ! empty( $data['semester_id'] ) ) {
			$semester = SemesterRepository::find( (int) $data['semester_id'] );
			if ( ! $semester ) {
				return Validate::invalid_input();
			}
			$from = $semester['date_from'];
			$to   = $semester['date_to'];
		} else {
			$from = Validate::date( $data['date_from'] ?? null );
			$to   = Validate::optional_date( $data['date_to'] ?? null );
		}
		if ( null === $total || null === $from || false === $to || ( $to && $to < $from ) ) {
			return Validate::invalid_input();
		}
		$row = [
			'student_id'    => $student_id,
			'semester_id'   => isset( $semester ) ? (int) $semester['id'] : null,
			'lessons_total' => $total,
			'date_from'     => $from,
			'date_to'       => $to,
			'note'          => isset( $data['note'] ) ? sanitize_textarea_field( (string) $data['note'] ) : null,
		];
		$id  = PackageRepository::insert_row( $row );
		AuditLog::record( 'admin', $admin_id, 'package_created', 'student', $student_id, $row );
		return $id;
	}
}
