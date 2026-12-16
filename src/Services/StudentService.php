<?php
/**
 * Student management (admin only). Minimum data: names and active flag.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\StudentRepository;
use WP_Error;

/**
 * Student use cases.
 */
final class StudentService {

	/**
	 * Student modes: school/studio (semester makeup limit) or home (by agreement with the parent).
	 */
	public const MODES = [ 'school_studio', 'home' ];

	/**
	 * Creates a student.
	 *
	 * @param array<string,mixed> $data     first_name, last_name.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function create( array $data, int $admin_id ): int|WP_Error {
		$first = Validate::name( $data['first_name'] ?? null );
		$last  = Validate::name( $data['last_name'] ?? null );
		$mode  = $data['mode'] ?? 'school_studio';
		if ( ! $first || ! $last || ! in_array( $mode, self::MODES, true ) ) {
			return Validate::invalid_input();
		}
		$id = StudentRepository::insert_row(
			[
				'first_name' => $first,
				'last_name'  => $last,
				'mode'       => $mode,
				'is_active'  => 1,
			]
		);
		AuditLog::record( 'admin', $admin_id, 'student_created', 'student', $id );
		return $id;
	}

	/**
	 * Updates names or active state (students are deactivated, never deleted).
	 *
	 * @param int                 $id       Student id.
	 * @param array<string,mixed> $data     Any of first_name, last_name, is_active.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function update( int $id, array $data, int $admin_id ): true|WP_Error {
		$student = StudentRepository::find( $id );
		if ( ! $student ) {
			return Validate::not_found();
		}
		$changes = [];
		foreach ( [ 'first_name', 'last_name' ] as $field ) {
			if ( array_key_exists( $field, $data ) ) {
				$changes[ $field ] = Validate::name( $data[ $field ] );
				if ( null === $changes[ $field ] ) {
					return Validate::invalid_input();
				}
			}
		}
		if ( array_key_exists( 'mode', $data ) ) {
			if ( ! in_array( $data['mode'], self::MODES, true ) ) {
				return Validate::invalid_input();
			}
			$changes['mode'] = $data['mode'];
		}
		if ( array_key_exists( 'is_active', $data ) ) {
			$changes['is_active'] = $data['is_active'] ? 1 : 0;
		}
		if ( ! $changes ) {
			return true;
		}
		StudentRepository::update( $id, $changes );
		AuditLog::record(
			'admin',
			$admin_id,
			'student_updated',
			'student',
			$id,
			[
				'old' => array_intersect_key( $student, $changes ),
				'new' => $changes,
			]
		);
		return true;
	}
}
