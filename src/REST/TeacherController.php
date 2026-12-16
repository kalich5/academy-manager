<?php
/**
 * Teacher self-service routes. Identity always from TeacherAuth, never from parameters.
 *
 * @package AcademyManager
 */

namespace AcademyManager\REST;

use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Services\TeacherService;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Routes: PATCH /me (password), GET /me/students.
 */
final class TeacherController {

	/**
	 * Registers routes on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			Api::ROUTE_NAMESPACE,
			'/me',
			[
				'methods'             => 'PATCH',
				'callback'            => [ self::class, 'change_password' ],
				'permission_callback' => [ TeacherAuth::class, 'permission' ],
			]
		);
		register_rest_route(
			Api::ROUTE_NAMESPACE,
			'/me/students',
			[
				'methods'             => 'GET',
				'callback'            => [ self::class, 'students' ],
				'permission_callback' => [ TeacherAuth::class, 'permission' ],
			]
		);
	}

	/**
	 * PATCH /me with current_password and new_password.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function change_password( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = TeacherService::change_own_password(
			(int) TeacherAuth::teacher()['id'],
			$request['current_password'],
			$request['new_password'],
			TeacherAuth::token()
		);
		return $result instanceof WP_Error ? $result : new WP_REST_Response( [ 'ok' => true ] );
	}

	/**
	 * GET /me/students: students assigned to me today (site timezone).
	 */
	public static function students(): WP_REST_Response {
		$students = StudentRepository::for_teacher( (int) TeacherAuth::teacher()['id'], wp_date( 'Y-m-d' ) );
		return new WP_REST_Response(
			array_map(
				static fn( array $student ): array => [
					'id'         => (int) $student['id'],
					'first_name' => $student['first_name'],
					'last_name'  => $student['last_name'],
					'mode'       => $student['mode'],
				],
				$students
			)
		);
	}
}
