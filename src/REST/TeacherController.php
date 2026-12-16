<?php
/**
 * Teacher self-service routes. Identity always from TeacherAuth, never from parameters.
 *
 * @package AcademyManager
 */

namespace AcademyManager\REST;

use AcademyManager\Repositories\CancellationReasonRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Scheduling\Occurrences;
use AcademyManager\Services\LessonService;
use AcademyManager\Services\Validate;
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
		$routes = [
			'/me/lessons'                        => [ 'GET', 'lessons' ],
			'/me/lessons/(?P<id>\d+)'            => [ 'GET', 'lesson' ],
			'/me/lessons/(?P<id>\d+)/attendance' => [ 'POST', 'attendance' ],
			'/me/lessons/(?P<id>\d+)/note'       => [ 'PUT', 'note' ],
			'/me/cancellation-reasons'           => [ 'GET', 'reasons' ],
		];
		foreach ( $routes as $route => [ $method, $callback ] ) {
			register_rest_route(
				Api::ROUTE_NAMESPACE,
				$route,
				[
					'methods'             => $method,
					'callback'            => [ self::class, $callback ],
					'permission_callback' => [ TeacherAuth::class, 'permission' ],
				]
			);
		}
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
	 * GET /me/lessons?from=&to= (default: this week from today; at most 93 days).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function lessons( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$today = wp_date( 'Y-m-d' );
		$from  = $request['from'] ? Validate::date( $request['from'] ) : $today;
		$to    = $request['to'] ? Validate::date( $request['to'] ) : gmdate( 'Y-m-d', strtotime( $today . ' +6 days UTC' ) );
		if ( ! $from || ! $to || $to < $from || strtotime( $to ) - strtotime( $from ) > 92 * DAY_IN_SECONDS ) {
			return Validate::invalid_input();
		}
		$rows = LessonRepository::for_teacher( (int) TeacherAuth::teacher()['id'], $from, $to );
		return new WP_REST_Response( array_map( [ self::class, 'lesson_fields' ], $rows ) );
	}

	/**
	 * GET /me/lessons/{id}: 404 for lessons the teacher does not teach.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function lesson( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$teacher_id = (int) TeacherAuth::teacher()['id'];
		$lesson     = LessonService::own_lesson( $teacher_id, (int) $request['id'] );
		if ( ! $lesson ) {
			return Validate::not_found();
		}
		foreach ( LessonRepository::for_teacher( $teacher_id, $lesson['lesson_date'], $lesson['lesson_date'] ) as $row ) {
			if ( (int) $row['id'] === (int) $lesson['id'] ) {
				return new WP_REST_Response( self::lesson_fields( $row ) );
			}
		}
		return Validate::not_found();
	}

	/**
	 * POST /me/lessons/{id}/attendance with status (completed | not_attended) and reason.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function attendance( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = LessonService::mark_attendance( (int) TeacherAuth::teacher()['id'], (int) $request['id'], $request['status'], $request['reason'], wp_date( 'Y-m-d H:i:s' ) );
		return $result instanceof WP_Error ? $result : self::lesson( $request );
	}

	/**
	 * PUT /me/lessons/{id}/note with body ('' deletes).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function note( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = LessonService::save_note( (int) TeacherAuth::teacher()['id'], (int) $request['id'], $request['body'] );
		return $result instanceof WP_Error ? $result : self::lesson( $request );
	}

	/**
	 * GET /me/cancellation-reasons: active reasons with labels in the teacher's language.
	 */
	public static function reasons(): WP_REST_Response {
		$locale  = (string) TeacherAuth::teacher()['locale'];
		$reasons = array_filter( CancellationReasonRepository::all(), static fn( array $r ): bool => (bool) (int) $r['is_active'] );
		return new WP_REST_Response(
			array_values(
				array_map(
					static fn( array $r ): array => [
						'code'       => $r['code'],
						'applies_to' => $r['applies_to'],
						'label'      => CancellationReasonRepository::label( $r, $locale ),
					],
					$reasons
				)
			)
		);
	}

	/**
	 * Teacher view of a lesson: explicit fields, never payroll data.
	 *
	 * @param array<string,mixed> $row Row from LessonRepository::for_teacher.
	 * @return array<string,mixed>
	 */
	private static function lesson_fields( array $row ): array {
		return [
			'id'         => (int) $row['id'],
			'date'       => $row['lesson_date'],
			'start_time' => substr( $row['start_time'], 0, 5 ),
			'end_time'   => substr( $row['end_time'], 0, 5 ),
			'minutes'    => Occurrences::minutes( $row['start_time'], $row['end_time'] ),
			'status'     => $row['status'],
			'reason'     => $row['reason_code'],
			'is_makeup'  => (bool) (int) $row['is_makeup'],
			'is_trial'   => (bool) (int) $row['is_trial'],
			'student'    => [
				'id'         => (int) $row['student_id'],
				'first_name' => $row['first_name'],
				'last_name'  => $row['last_name'],
			],
			'note'       => $row['note'] ?? '',
		];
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
