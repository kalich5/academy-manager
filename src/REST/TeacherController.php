<?php
/**
 * Teacher self-service routes. Identity always from TeacherAuth, never from parameters.
 *
 * @package AcademyManager
 */

namespace AcademyManager\REST;

use AcademyManager\Repositories\CancellationReasonRepository;
use AcademyManager\Locales;
use AcademyManager\Payroll\MakeupPolicy;
use AcademyManager\Pwa\Strings;
use AcademyManager\Repositories\LessonNoteRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\RateRepository;
use AcademyManager\Repositories\RequestRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Settings;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Scheduling\Occurrences;
use AcademyManager\Services\CalendarFeedService;
use AcademyManager\Services\LessonService;
use AcademyManager\Services\NotificationService;
use AcademyManager\Services\PayrollService;
use AcademyManager\Services\RequestService;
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
				'callback'            => [ self::class, 'update_me' ],
				'permission_callback' => [ TeacherAuth::class, 'permission' ],
			]
		);
		$routes = [
			'/me/lessons'                        => [ 'GET', 'lessons' ],
			'/me/lessons/(?P<id>\d+)'            => [ 'GET', 'lesson' ],
			'/me/lessons/(?P<id>\d+)/attendance' => [ 'POST', 'attendance' ],
			'/me/lessons/(?P<id>\d+)/note'       => [ 'PUT', 'note' ],
			'/me/cancellation-reasons'           => [ 'GET', 'reasons' ],
			'/me/colleagues'                     => [ 'GET', 'colleagues' ],
			'/me/requests'                       => [ 'GET', 'requests' ],
			'/me/requests/(?P<id>\d+)/withdraw'  => [ 'POST', 'withdraw_request' ],
			'/me/hours'                          => [ 'GET', 'hours' ],
			'/me/notifications'                  => [ 'GET', 'notifications' ],
			'/me/notifications/read'             => [ 'POST', 'read_notifications' ],
			'/me/calendar-feed'                  => [ 'GET', 'calendar_feed' ],
			'/me/calendar-feed/regenerate'       => [ 'POST', 'regenerate_calendar_feed' ],
			'/me/calendar-feed/revoke'           => [ 'POST', 'revoke_calendar_feed' ],
		];
		register_rest_route(
			Api::ROUTE_NAMESPACE,
			'/me/requests',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'create_request' ],
				'permission_callback' => [ TeacherAuth::class, 'permission' ],
			]
		);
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
			'/i18n/(?P<locale>[A-Za-z_]{2,10})',
			[
				'methods'             => 'GET',
				'callback'            => [ self::class, 'strings' ],
				'permission_callback' => '__return_true',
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
	 * PATCH /me: locale, and/or current_password + new_password.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_me( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$teacher_id = (int) TeacherAuth::teacher()['id'];
		if ( ! $request->has_param( 'locale' ) && ! $request->has_param( 'new_password' ) ) {
			return Validate::invalid_input();
		}
		if ( $request->has_param( 'new_password' ) ) {
			$result = TeacherService::change_own_password( $teacher_id, $request['current_password'], $request['new_password'], TeacherAuth::token() );
			if ( $result instanceof WP_Error ) {
				return $result;
			}
		}
		if ( $request->has_param( 'locale' ) ) {
			$result = TeacherService::set_own_locale( $teacher_id, $request['locale'] );
			if ( $result instanceof WP_Error ) {
				return $result;
			}
		}
		return new WP_REST_Response( [ 'teacher' => AuthController::public_teacher( TeacherRepository::find( $teacher_id ) ) ] );
	}

	/**
	 * GET /i18n/{locale}: public PWA texts (needed before login, contain nothing private).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function strings( WP_REST_Request $request ): WP_REST_Response {
		$locale = Locales::resolve( (string) $request['locale'], Locales::supported(), Settings::get( 'fallback_locale' ) );
		Locales::use_for_plugin( $locale );
		$strings = Strings::all();
		Locales::reset_plugin();
		return new WP_REST_Response(
			[
				'locale'  => $locale,
				'strings' => $strings,
			]
		);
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
				return new WP_REST_Response(
					self::lesson_fields( $row ) + [
						'previous_notes' => LessonNoteRepository::previous( $teacher_id, (int) $lesson['student_id'], $lesson['lesson_date'] ),
						'requests'       => array_map( [ self::class, 'request_fields' ], RequestRepository::list( $teacher_id, null, (int) $lesson['id'] ) ),
					]
				);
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
			'id'              => (int) $row['id'],
			'date'            => $row['lesson_date'],
			'start_time'      => substr( $row['start_time'], 0, 5 ),
			'end_time'        => substr( $row['end_time'], 0, 5 ),
			'minutes'         => Occurrences::minutes( $row['start_time'], $row['end_time'] ),
			'status'          => $row['status'],
			'reason'          => $row['reason_code'],
			'is_makeup'       => (bool) (int) $row['is_makeup'],
			'is_trial'        => (bool) (int) $row['is_trial'],
			// The teacher teaches this lesson for a colleague (approved substitution).
			'is_substitution' => (int) $row['scheduled_teacher_id'] !== (int) $row['actual_teacher_id'],
			'student'         => [
				'id'         => (int) $row['student_id'],
				'first_name' => $row['first_name'],
				'last_name'  => $row['last_name'],
				'mode'       => $row['mode'],
			],
			'note'            => $row['note'] ?? '',
		];
	}

	/**
	 * GET /me/colleagues: other active teachers, to propose a substitute (names only).
	 */
	public static function colleagues(): WP_REST_Response {
		$me       = (int) TeacherAuth::teacher()['id'];
		$teachers = array_filter( TeacherRepository::all(), static fn( array $t ): bool => (int) $t['is_active'] && (int) $t['id'] !== $me );
		return new WP_REST_Response(
			array_values(
				array_map(
					static fn( array $t ): array => [
						'id'         => (int) $t['id'],
						'first_name' => $t['first_name'],
						'last_name'  => $t['last_name'],
					],
					$teachers
				)
			)
		);
	}

	/**
	 * GET /me/requests: my own requests, newest first.
	 */
	public static function requests(): WP_REST_Response {
		return new WP_REST_Response( array_map( [ self::class, 'request_fields' ], RequestRepository::list( (int) TeacherAuth::teacher()['id'] ) ) );
	}

	/**
	 * POST /me/requests: type, lesson_id, proposed_teacher_id, message.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$teacher_id = (int) TeacherAuth::teacher()['id'];
		$id         = RequestService::create( $teacher_id, $request->get_params(), wp_date( 'Y-m-d H:i:s' ) );
		if ( $id instanceof WP_Error ) {
			return $id;
		}
		return new WP_REST_Response( self::request_fields( RequestRepository::list( $teacher_id )[0] ), 201 );
	}

	/**
	 * POST /me/requests/{id}/withdraw.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function withdraw_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = RequestService::withdraw( (int) TeacherAuth::teacher()['id'], (int) $request['id'] );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( [ 'ok' => true ] );
	}

	/**
	 * Request as the teacher sees it (no admin ids).
	 *
	 * @param array<string,mixed> $row RequestRepository::list() row.
	 * @return array<string,mixed>
	 */
	private static function request_fields( array $row ): array {
		$name = static fn( ?string $first, ?string $last ): ?string => null === $first ? null : trim( $first . ' ' . $last );
		return [
			'id'              => (int) $row['id'],
			'type'            => $row['type'],
			'status'          => $row['status'],
			'message'         => (string) $row['message'],
			'resolution_note' => (string) $row['resolution_note'],
			'proposed'        => $name( $row['proposed_first_name'], $row['proposed_last_name'] ),
			'assigned'        => $name( $row['assigned_first_name'], $row['assigned_last_name'] ),
			'created_at'      => $row['created_at'],
			'lesson'          => $row['lesson_id'] ? [
				'id'         => (int) $row['lesson_id'],
				'date'       => $row['lesson_date'],
				'start_time' => substr( (string) $row['start_time'], 0, 5 ),
				'end_time'   => substr( (string) $row['end_time'], 0, 5 ),
				'student'    => [
					'first_name' => $row['student_first_name'],
					'last_name'  => $row['student_last_name'],
				],
			] : null,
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
					'status'     => MakeupPolicy::student_status( $student, wp_date( 'Y-m-d' ) ),
				],
				$students
			)
		);
	}

	/**
	 * GET /me/calendar-feed: status and link of the own feed.
	 */
	public static function calendar_feed(): WP_REST_Response {
		return new WP_REST_Response( CalendarFeedService::status( (int) TeacherAuth::teacher()['id'] ) );
	}

	/**
	 * POST /me/calendar-feed/regenerate: old link stops working at once.
	 */
	public static function regenerate_calendar_feed(): WP_REST_Response {
		$id     = (int) TeacherAuth::teacher()['id'];
		$url    = CalendarFeedService::regenerate( $id, 'teacher', $id );
		$status = CalendarFeedService::status( $id );
		// Without OpenSSL the link cannot be shown again later, so return it now.
		$status['url'] ??= $url;
		return new WP_REST_Response( $status );
	}

	/**
	 * POST /me/calendar-feed/revoke.
	 */
	public static function revoke_calendar_feed(): WP_REST_Response {
		$id = (int) TeacherAuth::teacher()['id'];
		CalendarFeedService::revoke( $id, 'teacher', $id );
		return new WP_REST_Response( CalendarFeedService::status( $id ) );
	}

	/**
	 * GET /me/notifications: own notifications in the teacher's language, unread count.
	 */
	public static function notifications(): WP_REST_Response {
		return new WP_REST_Response( NotificationService::list( 'teacher', (int) TeacherAuth::teacher()['id'] ) );
	}

	/**
	 * POST /me/notifications/read: id (one) or nothing (all). Only own notifications.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function read_notifications( WP_REST_Request $request ): WP_REST_Response {
		\AcademyManager\Repositories\NotificationRepository::mark_read( 'teacher', (int) TeacherAuth::teacher()['id'], (int) $request['id'] );
		return new WP_REST_Response( [ 'ok' => true ] );
	}

	/**
	 * GET /me/hours?month=YYYY-MM: own payable lessons with amounts and own rate (UX decision 1). Never anyone else's.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function hours( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month = $request['month'] ? Validate::month( $request['month'] ) : wp_date( 'Y-m' );
		if ( null === $month ) {
			return Validate::invalid_input();
		}
		$teacher_id = (int) TeacherAuth::teacher()['id'];
		$report     = PayrollService::lines( $month, $teacher_id );
		$rate       = RateRepository::valid_on( $teacher_id, PayrollService::range( $month )[1] );
		$lines      = array_values( array_filter( $report['lines'], static fn( array $l ): bool => $l['decided'] ) );
		return new WP_REST_Response(
			[
				'month'        => $month,
				'status'       => $report['status'],
				'currency'     => $report['currency'],
				'lines'        => array_map(
					static fn( array $l ): array => [
						'date'           => $l['date'],
						'minutes'        => $l['minutes'],
						'student'        => $l['student'],
						'type'           => $l['type'],
						'amount_minor'   => $l['amount_minor'],
						'substitute_for' => $l['substitute_for'],
					],
					$lines
				),
				'minutes'      => array_sum( array_column( $lines, 'minutes' ) ),
				'amount_minor' => array_sum( array_column( $lines, 'amount_minor' ) ),
				'rate'         => $rate ? array_map( 'intval', array_intersect_key( $rate, array_flip( [ 'price_30_minor', 'price_45_minor', 'price_60_minor', 'price_trial_minor' ] ) ) ) : null,
			]
		);
	}
}
