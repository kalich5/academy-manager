<?php
/**
 * Admin routes for teachers, students and assignments. WordPress cookie auth + REST nonce + manage_options.
 *
 * @package AcademyManager
 */

namespace AcademyManager\REST;

use AcademyManager\Payroll\MakeupPolicy;
use AcademyManager\Repositories\AssignmentRepository;
use AcademyManager\Repositories\CancellationReasonRepository;
use AcademyManager\Repositories\GenerationIssueRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\PackageRepository;
use AcademyManager\Repositories\RateRepository;
use AcademyManager\Repositories\SemesterRepository;
use AcademyManager\Repositories\RequestRepository;
use AcademyManager\Repositories\NoTeachingDayRepository;
use AcademyManager\Repositories\ScheduleRepository;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Scheduling\Occurrences;
use AcademyManager\Services\AssignmentService;
use AcademyManager\Services\GenerationService;
use AcademyManager\Services\LessonService;
use AcademyManager\Services\NoTeachingDayService;
use AcademyManager\Services\NotificationService;
use AcademyManager\Services\PayrollService;
use AcademyManager\Services\RateService;
use AcademyManager\Services\StudentPlanService;
use AcademyManager\Services\RequestService;
use AcademyManager\Services\ScheduleService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use AcademyManager\Services\Validate;
use AcademyManager\Locales;
use AcademyManager\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * /admin/* routes.
 */
final class AdminController {

	/**
	 * Admin-only. A teacher session never grants this: teachers are not WordPress users.
	 */
	public static function permission(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Registers routes on rest_api_init.
	 */
	public static function register_routes(): void {
		$routes = [
			'/admin/teachers'                              => [
				'GET'  => 'list_teachers',
				'POST' => 'create_teacher',
			],
			'/admin/teachers/(?P<id>\d+)'                  => [ 'PATCH' => 'update_teacher' ],
			'/admin/teachers/(?P<id>\d+)/password'         => [ 'POST' => 'reset_password' ],
			'/admin/students'                              => [
				'GET'  => 'list_students',
				'POST' => 'create_student',
			],
			'/admin/students/(?P<id>\d+)'                  => [ 'PATCH' => 'update_student' ],
			'/admin/assignments'                           => [
				'GET'  => 'list_assignments',
				'POST' => 'create_assignment',
			],
			'/admin/assignments/(?P<id>\d+)'               => [ 'PATCH' => 'update_assignment' ],
			'/admin/schedules'                             => [
				'GET'  => 'list_schedules',
				'POST' => 'create_schedule',
			],
			'/admin/schedules/(?P<id>\d+)'                 => [ 'PATCH' => 'update_schedule' ],
			'/admin/no-teaching-days'                      => [
				'GET'  => 'list_no_teaching_days',
				'POST' => 'create_no_teaching_day',
			],
			'/admin/no-teaching-days/(?P<id>\d+)'          => [ 'DELETE' => 'delete_no_teaching_day' ],
			'/admin/generation/run'                        => [ 'POST' => 'run_generation' ],
			'/admin/generation-issues'                     => [ 'GET' => 'list_generation_issues' ],
			'/admin/lessons'                               => [
				'GET'  => 'list_lessons',
				'POST' => 'create_lesson',
			],
			'/admin/lessons/(?P<id>\d+)'                   => [ 'PATCH' => 'update_lesson' ],
			'/admin/lessons/(?P<id>\d+)/makeup'            => [ 'POST' => 'create_makeup' ],
			'/admin/requests'                              => [ 'GET' => 'list_requests' ],
			'/admin/requests/(?P<id>\d+)/approve'          => [ 'POST' => 'approve_request' ],
			'/admin/requests/(?P<id>\d+)/reject'           => [ 'POST' => 'reject_request' ],
			'/admin/cancellation-reasons'                  => [ 'GET' => 'list_reasons' ],
			'/admin/cancellation-reasons/(?P<id>\d+)'      => [ 'PATCH' => 'update_reason' ],
			'/admin/lessons/(?P<id>\d+)/payroll'           => [ 'POST' => 'decide_payroll' ],
			'/admin/rates'                                 => [ 'GET' => 'list_rates' ],
			'/admin/notifications'                         => [ 'GET' => 'notifications' ],
			'/admin/overview'                              => [ 'GET' => 'overview' ],
			'/admin/settings'                              => [
				'GET'   => 'get_settings',
				'PATCH' => 'update_settings',
			],
			'/admin/audit-log'                             => [ 'GET' => 'audit_log' ],
			'/admin/teachers/(?P<id>\d+)/sessions/revoke'  => [ 'POST' => 'revoke_sessions' ],
			'/admin/teachers/(?P<id>\d+)/calendar-feed/revoke' => [ 'POST' => 'revoke_calendar_feed' ],
			'/admin/notifications/read'                    => [ 'POST' => 'read_notifications' ],
			'/admin/teachers/(?P<id>\d+)/rates'            => [
				'GET'  => 'teacher_rates',
				'POST' => 'create_rate',
			],
			'/admin/semesters'                             => [
				'GET'  => 'list_semesters',
				'POST' => 'create_semester',
			],
			'/admin/students/status'                       => [ 'GET' => 'students_status' ],
			'/admin/students/(?P<id>\d+)/packages'         => [
				'GET'  => 'student_packages',
				'POST' => 'create_package',
			],
			'/admin/payroll/(?P<month>\d{4}-\d{2})'        => [ 'GET' => 'payroll_summary' ],
			'/admin/payroll/(?P<month>\d{4}-\d{2})/teachers/(?P<id>\d+)' => [ 'GET' => 'payroll_teacher' ],
			'/admin/payroll/(?P<month>\d{4}-\d{2})/close'  => [ 'POST' => 'payroll_close' ],
			'/admin/payroll/(?P<month>\d{4}-\d{2})/unlock' => [ 'POST' => 'payroll_unlock' ],
			'/admin/payroll/(?P<month>\d{4}-\d{2})/export' => [ 'GET' => 'payroll_export' ],
		];
		foreach ( $routes as $route => $methods ) {
			$endpoints = [];
			foreach ( $methods as $method => $callback ) {
				$endpoints[] = [
					'methods'             => $method,
					'callback'            => [ self::class, $callback ],
					'permission_callback' => [ self::class, 'permission' ],
				];
			}
			register_rest_route( Api::ROUTE_NAMESPACE, $route, $endpoints );
		}
	}

	/**
	 * GET /admin/teachers.
	 */
	public static function list_teachers(): WP_REST_Response {
		return new WP_REST_Response( array_map( [ self::class, 'teacher_fields' ], TeacherRepository::all() ) );
	}

	/**
	 * POST /admin/teachers.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_teacher( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( TeacherService::create( $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * PATCH /admin/teachers/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_teacher( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( TeacherService::update( (int) $request['id'], $request->get_params(), get_current_user_id() ) );
	}

	/**
	 * POST /admin/teachers/{id}/password.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function reset_password( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( TeacherService::reset_password( (int) $request['id'], $request['password'], get_current_user_id() ) );
	}

	/**
	 * GET /admin/students.
	 */
	public static function list_students(): WP_REST_Response {
		return new WP_REST_Response( StudentRepository::all() );
	}

	/**
	 * POST /admin/students.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_student( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( StudentService::create( $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * PATCH /admin/students/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_student( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( StudentService::update( (int) $request['id'], $request->get_params(), get_current_user_id() ) );
	}

	/**
	 * GET /admin/assignments?teacher_id=.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function list_assignments( WP_REST_Request $request ): WP_REST_Response {
		$teacher_id = $request['teacher_id'] ? (int) $request['teacher_id'] : null;
		return new WP_REST_Response( AssignmentRepository::all( $teacher_id ) );
	}

	/**
	 * POST /admin/assignments.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_assignment( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( AssignmentService::create( $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * PATCH /admin/assignments/{id} (valid_to only; teacher, student and start are fixed history).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_assignment( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( AssignmentService::set_end( (int) $request['id'], $request['valid_to'], get_current_user_id() ) );
	}

	/**
	 * GET /admin/schedules?teacher_id=.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function list_schedules( WP_REST_Request $request ): WP_REST_Response {
		$teacher_id = $request['teacher_id'] ? (int) $request['teacher_id'] : null;
		return new WP_REST_Response( ScheduleRepository::all( $teacher_id ) );
	}

	/**
	 * POST /admin/schedules.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_schedule( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = ScheduleService::create( $request->get_params(), get_current_user_id() );
		if ( is_int( $result ) ) {
			self::notify_schedule( $result );
		}
		return self::respond( $result, 201 );
	}

	/**
	 * PATCH /admin/schedules/{id} (valid_to, is_active; time changes = end + new rule).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_schedule( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = ScheduleService::update( (int) $request['id'], $request->get_params(), get_current_user_id(), wp_date( 'Y-m-d' ) );
		if ( true === $result ) {
			self::notify_schedule( (int) $request['id'] );
		}
		return self::respond( $result );
	}

	/**
	 * Tells the rule's teacher that their schedule changed.
	 *
	 * @param int $rule_id Schedule rule.
	 */
	private static function notify_schedule( int $rule_id ): void {
		$rule    = ScheduleRepository::find( $rule_id );
		$student = $rule ? StudentRepository::find( (int) $rule['student_id'] ) : null;
		if ( $rule && $student ) {
			NotificationService::notify(
				'teacher',
				(int) $rule['teacher_id'],
				'schedule_changed',
				[
					'student' => $student['first_name'] . ' ' . mb_substr( $student['last_name'], 0, 1 ) . '.',
					'time'    => substr( $rule['start_time'], 0, 5 ),
					'weekday' => (int) $rule['weekday'],
				]
			);
		}
	}

	/**
	 * GET /admin/no-teaching-days?from=&to= (default: the generation horizon).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function list_no_teaching_days( WP_REST_Request $request ): WP_REST_Response {
		$today = wp_date( 'Y-m-d' );
		$from  = Validate::date( $request['from'] ) ?? $today;
		$to    = Validate::date( $request['to'] ) ?? Occurrences::horizon_end( $today, (int) Settings::get( 'generation_horizon_months' ) );
		return new WP_REST_Response( NoTeachingDayRepository::between( Settings::get( 'region_code' ), $from, $to ) );
	}

	/**
	 * POST /admin/no-teaching-days.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_no_teaching_day( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( NoTeachingDayService::create( $request->get_params(), get_current_user_id(), wp_date( 'Y-m-d' ) ), 201 );
	}

	/**
	 * DELETE /admin/no-teaching-days/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function delete_no_teaching_day( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( NoTeachingDayService::delete( (int) $request['id'], get_current_user_id() ) );
	}

	/**
	 * POST /admin/generation/run ("Run now"; WP-Cron may not be reliable on the host).
	 */
	public static function run_generation(): WP_REST_Response|WP_Error {
		$result = GenerationService::run( wp_date( 'Y-m-d' ), (int) Settings::get( 'generation_horizon_months' ), 'admin', get_current_user_id() );
		return $result instanceof WP_Error ? $result : new WP_REST_Response( $result );
	}

	/**
	 * GET /admin/generation-issues: occurrences skipped because of a collision.
	 */
	public static function list_generation_issues(): WP_REST_Response {
		return new WP_REST_Response( GenerationIssueRepository::open() );
	}

	/**
	 * GET /admin/lessons?from=&to=&teacher_id=&student_id= (default: this week; at most 93 days).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function list_lessons( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$today = wp_date( 'Y-m-d' );
		$from  = $request['from'] ? Validate::date( $request['from'] ) : $today;
		$to    = $request['to'] ? Validate::date( $request['to'] ) : gmdate( 'Y-m-d', strtotime( $today . ' +6 days UTC' ) );
		if ( ! $from || ! $to || $to < $from || strtotime( $to ) - strtotime( $from ) > 92 * DAY_IN_SECONDS ) {
			return Validate::invalid_input();
		}
		return new WP_REST_Response( LessonRepository::between( $from, $to, $request['teacher_id'] ? (int) $request['teacher_id'] : null, $request['student_id'] ? (int) $request['student_id'] : null ) );
	}

	/**
	 * POST /admin/lessons: one-off lesson (e.g. trial).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_lesson( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( LessonService::create( $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * PATCH /admin/lessons/{id}: move one occurrence and/or set status, reason, source.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_lesson( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = LessonService::admin_update( (int) $request['id'], $request->get_params(), get_current_user_id() );
		$moved  = array_intersect_key( $request->get_params(), array_flip( [ 'lesson_date', 'start_time', 'end_time' ] ) );
		if ( true === $result && ( $moved || 'cancelled' === $request['status'] ) ) {
			NotificationService::lesson_teacher( (int) $request['id'], 'cancelled' === $request['status'] ? 'lesson_cancelled' : 'lesson_changed' );
		}
		return self::respond( $result );
	}

	/**
	 * POST /admin/lessons/{id}/makeup: new lesson for one that did not take place (lesson_date, start_time, end_time, teacher_id).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_makeup( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$result = LessonService::create_makeup( (int) $request['id'], $request->get_params(), get_current_user_id() );
		if ( is_int( $result ) ) {
			NotificationService::lesson_teacher( $result, 'lesson_assigned' );
		}
		return self::respond( $result, 201 );
	}

	/**
	 * GET /admin/requests?status=requested.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function list_requests( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$status = $request['status'] ? $request['status'] : null;
		if ( null !== $status && ! in_array( $status, RequestService::STATUSES, true ) ) {
			return Validate::invalid_input();
		}
		return new WP_REST_Response( RequestRepository::list( null, $status ) );
	}

	/**
	 * POST /admin/requests/{id}/approve: teacher_id (substitute, default the proposed one), note.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function approve_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( RequestService::approve( (int) $request['id'], $request->get_params(), get_current_user_id() ) );
	}

	/**
	 * POST /admin/requests/{id}/reject: note.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function reject_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( RequestService::reject( (int) $request['id'], $request->get_params(), get_current_user_id() ) );
	}

	/**
	 * GET /admin/cancellation-reasons.
	 */
	public static function list_reasons(): WP_REST_Response {
		$locale = determine_locale();
		return new WP_REST_Response(
			array_map(
				static fn( array $r ): array => $r + [ 'label' => CancellationReasonRepository::label( $r, $locale ) ],
				CancellationReasonRepository::all()
			)
		);
	}

	/**
	 * PATCH /admin/cancellation-reasons/{id}: payroll_rule, is_active.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_reason( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( LessonService::update_reason( (int) $request['id'], $request->get_params(), get_current_user_id() ) );
	}

	/**
	 * POST /admin/lessons/{id}/payroll: payroll_status payable | non_payable for an absence waiting for a decision.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function decide_payroll( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( PayrollService::decide( (int) $request['id'], $request['payroll_status'], get_current_user_id() ) );
	}

	/**
	 * GET /admin/overview: today at a glance (UX "Přehled").
	 */
	public static function overview(): WP_REST_Response {
		$today    = wp_date( 'Y-m-d' );
		$month    = substr( $today, 0, 7 );
		$teachers = array_column( TeacherRepository::all(), null, 'id' );
		$students = array_column( StudentRepository::all(), null, 'id' );
		$lessons  = [];
		foreach ( LessonRepository::between( $today, $today ) as $lesson ) {
			$teacher   = $teachers[ $lesson['actual_teacher_id'] ] ?? null;
			$planned   = $teachers[ $lesson['scheduled_teacher_id'] ] ?? null;
			$student   = $students[ $lesson['student_id'] ] ?? null;
			$lessons[] = [
				'id'           => (int) $lesson['id'],
				'start_time'   => substr( $lesson['start_time'], 0, 5 ),
				'end_time'     => substr( $lesson['end_time'], 0, 5 ),
				'status'       => $lesson['status'],
				'teacher'      => $teacher ? $teacher['first_name'] : '',
				'planned'      => $planned ? $planned['first_name'] : '',
				'substitution' => $lesson['actual_teacher_id'] !== $lesson['scheduled_teacher_id'],
				'student'      => $student ? $student['first_name'] . ' ' . mb_substr( $student['last_name'], 0, 1 ) . '.' : '',
				'is_trial'     => (bool) (int) $lesson['is_trial'],
				'is_makeup'    => (bool) (int) $lesson['is_makeup'],
			];
		}
		$unrecorded = LessonRepository::unrecorded( gmdate( 'Y-m-d', strtotime( "$today -60 days UTC" ) ), $today, $today );
		$late       = [];
		foreach ( $unrecorded as $lesson ) {
			$late[ $lesson['actual_teacher_id'] ] = $teachers[ $lesson['actual_teacher_id'] ]['first_name'] ?? '';
		}
		$active = array_filter( $teachers, static fn( array $t ): bool => (bool) (int) $t['is_active'] );
		$feeds  = count( array_filter( $active, static fn( array $t ): bool => null !== \AcademyManager\Repositories\CalendarFeedRepository::active_for( (int) $t['id'] ) ) );
		$low    = [];
		foreach ( $students as $student ) {
			if ( (int) $student['is_active'] ) {
				$status = MakeupPolicy::student_status( $student, $today );
				if ( $status['prepaid'] && $status['prepaid']['low'] ) {
					$low[] = $student['first_name'] . ' ' . mb_substr( $student['last_name'], 0, 1 ) . '.';
				}
			}
		}
		$payroll = PayrollService::summary( $month, $today );
		return new WP_REST_Response(
			[
				'date'              => $today,
				'lessons'           => $lessons,
				'open_requests'     => count( RequestRepository::list( null, 'requested' ) ),
				'unrecorded'        => count( $unrecorded ),
				'unrecorded_by'     => array_values( array_filter( $late ) ),
				'generation_issues' => GenerationIssueRepository::open(),
				'feeds_active'      => $feeds,
				'teachers_active'   => count( $active ),
				'low_prepaid'       => $low,
				'payroll'           => [
					'month'        => $month,
					'status'       => $payroll['status'],
					'lessons'      => $payroll['lessons'],
					'amount_minor' => $payroll['amount_minor'],
					'currency'     => $payroll['currency'],
				],
				'notifications'     => NotificationService::list( 'admin', 0 )['unread'],
			]
		);
	}

	/**
	 * GET /admin/settings.
	 */
	public static function get_settings(): WP_REST_Response {
		return new WP_REST_Response( Settings::all() + [ 'supported_locales' => Locales::supported() ] );
	}

	/**
	 * PATCH /admin/settings: known keys with the right type and range only.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_settings( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$old     = Settings::all();
		$new     = $old;
		$changes = array_intersect_key( $request->get_params(), array_flip( [ 'region_code', 'generation_horizon_months', 'currency', 'notify_admin_email', 'ics_show_cancelled', 'session_days', 'fallback_locale' ] ) );
		foreach ( $changes as $key => $value ) {
			$valid = match ( $key ) {
				'region_code'               => is_string( $value ) && preg_match( '/^[A-Z]{2}(-[A-Z0-9]{1,3})?$/', $value ),
				'currency'                  => is_string( $value ) && preg_match( '/^[A-Z]{3}$/', $value ),
				'generation_horizon_months' => null !== Validate::count( $value, 1, 24 ),
				'session_days'              => null !== Validate::count( $value, 1, (int) $old['session_max_days'] ),
				'fallback_locale'           => in_array( $value, Locales::supported(), true ),
				default                     => null !== rest_sanitize_boolean( $value ),
			};
			if ( ! $valid ) {
				return Validate::invalid_input();
			}
			$new[ $key ] = match ( $key ) {
				'generation_horizon_months', 'session_days' => (int) $value,
				'notify_admin_email', 'ics_show_cancelled'  => rest_sanitize_boolean( $value ),
				default                                     => $value,
			};
		}
		update_option( Settings::OPTION, Settings::merge( $new ) );
		\AcademyManager\Audit\AuditLog::record(
			'admin',
			get_current_user_id(),
			'settings_changed',
			'settings',
			null,
			[
				'old' => array_intersect_key( $old, $changes ),
				'new' => array_intersect_key( $new, $changes ),
			]
		);
		return self::get_settings();
	}

	/**
	 * GET /admin/audit-log?entity_type&entity_id&action&page.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function audit_log( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			\AcademyManager\Audit\AuditLog::search(
				$request['entity_type'] ? sanitize_key( $request['entity_type'] ) : null,
				$request['entity_id'] ? (int) $request['entity_id'] : null,
				$request['action'] ? sanitize_key( $request['action'] ) : null,
				max( 1, (int) $request['page'] )
			)
		);
	}

	/**
	 * POST /admin/teachers/{id}/sessions/revoke: signs the teacher out on all devices.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function revoke_sessions( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		if ( ! TeacherRepository::find( $id ) ) {
			return Validate::not_found();
		}
		\AcademyManager\Auth\SessionManager::revoke_all( $id );
		\AcademyManager\Audit\AuditLog::record( 'admin', get_current_user_id(), 'sessions_revoked', 'teacher', $id );
		return self::respond( true );
	}

	/**
	 * POST /admin/teachers/{id}/calendar-feed/revoke.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function revoke_calendar_feed( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$id = (int) $request['id'];
		if ( ! TeacherRepository::find( $id ) ) {
			return Validate::not_found();
		}
		\AcademyManager\Services\CalendarFeedService::revoke( $id, 'admin', get_current_user_id() );
		return self::respond( true );
	}

	/**
	 * GET /admin/notifications: notifications for all admins (recipient id 0).
	 */
	public static function notifications(): WP_REST_Response {
		return new WP_REST_Response( NotificationService::list( 'admin', 0 ) );
	}

	/**
	 * POST /admin/notifications/read: id (one) or nothing (all).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function read_notifications( WP_REST_Request $request ): WP_REST_Response {
		\AcademyManager\Repositories\NotificationRepository::mark_read( 'admin', 0, (int) $request['id'] );
		return new WP_REST_Response( [ 'ok' => true ] );
	}

	/**
	 * GET /admin/rates?date=Y-m-d: rate of every teacher valid on the date (default today).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function list_rates( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$date = $request['date'] ? Validate::date( $request['date'] ) : wp_date( 'Y-m-d' );
		if ( null === $date ) {
			return Validate::invalid_input();
		}
		$rows = [];
		foreach ( TeacherRepository::all() as $teacher ) {
			$rows[] = [
				'teacher' => self::teacher_fields( $teacher ),
				'rate'    => RateRepository::valid_on( (int) $teacher['id'], $date ),
			];
		}
		return new WP_REST_Response( $rows );
	}

	/**
	 * GET /admin/teachers/{id}/rates: rate history.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function teacher_rates( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( RateRepository::for_teacher( (int) $request['id'] ) );
	}

	/**
	 * POST /admin/teachers/{id}/rates: price_30_minor, price_45_minor, price_60_minor, price_trial_minor, valid_from, note.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_rate( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( RateService::create( (int) $request['id'], $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * GET /admin/semesters.
	 */
	public static function list_semesters(): WP_REST_Response {
		return new WP_REST_Response( SemesterRepository::all() );
	}

	/**
	 * POST /admin/semesters: school_year, name, date_from, date_to.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_semester( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( StudentPlanService::create_semester( $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * GET /admin/students/status: makeups and prepaid lessons of every active student.
	 */
	public static function students_status(): WP_REST_Response {
		$today = wp_date( 'Y-m-d' );
		$rows  = [];
		foreach ( StudentRepository::all() as $student ) {
			if ( (int) $student['is_active'] ) {
				$rows[] = [
					'id'         => (int) $student['id'],
					'first_name' => $student['first_name'],
					'last_name'  => $student['last_name'],
					'mode'       => $student['mode'],
					'status'     => MakeupPolicy::student_status( $student, $today ),
				];
			}
		}
		return new WP_REST_Response( $rows );
	}

	/**
	 * GET /admin/students/{id}/packages.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function student_packages( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( PackageRepository::for_student( (int) $request['id'] ) );
	}

	/**
	 * POST /admin/students/{id}/packages: lessons_total, semester_id or date_from (+ date_to), note.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_package( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( StudentPlanService::create_package( (int) $request['id'], $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * GET /admin/payroll/{month}: per-teacher totals, paid cancellations, what blocks closing.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function payroll_summary( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month = Validate::month( $request['month'] );
		return $month ? new WP_REST_Response( PayrollService::summary( $month, wp_date( 'Y-m-d' ) ) ) : Validate::invalid_input();
	}

	/**
	 * GET /admin/payroll/{month}/teachers/{id}: one teacher's report by day.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function payroll_teacher( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month = Validate::month( $request['month'] );
		if ( ! $month ) {
			return Validate::invalid_input();
		}
		$report         = PayrollService::lines( $month, (int) $request['id'] );
		$report['rate'] = RateRepository::valid_on( (int) $request['id'], PayrollService::range( $month )[1] );
		return new WP_REST_Response( $report );
	}

	/**
	 * POST /admin/payroll/{month}/close.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function payroll_close( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month = Validate::month( $request['month'] );
		return self::respond( $month ? PayrollService::close( $month, get_current_user_id(), wp_date( 'Y-m-d' ) ) : Validate::invalid_input() );
	}

	/**
	 * POST /admin/payroll/{month}/unlock.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function payroll_unlock( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month = Validate::month( $request['month'] );
		return self::respond( $month ? PayrollService::unlock( $month, get_current_user_id() ) : Validate::invalid_input() );
	}

	/**
	 * GET /admin/payroll/{month}/export: CSV of a closed month.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function payroll_export( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$month  = Validate::month( $request['month'] );
		$format = 'xlsx' === $request['format'] ? 'xlsx' : 'csv';
		$file   = $month ? PayrollService::export( $month, $format, $request['teacher_id'] ? (int) $request['teacher_id'] : null ) : Validate::invalid_input();
		if ( $file instanceof WP_Error ) {
			return $file;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary file in JSON.
		$file['body'] = base64_encode( $file['body'] );
		return new WP_REST_Response( $file );
	}

	/**
	 * Teacher fields for admin lists (never the password hash).
	 *
	 * @param array<string,mixed> $teacher Teacher row.
	 * @return array<string,mixed>
	 */
	private static function teacher_fields( array $teacher ): array {
		return [
			'id'         => (int) $teacher['id'],
			'username'   => $teacher['username'],
			'first_name' => $teacher['first_name'],
			'last_name'  => $teacher['last_name'],
			'locale'     => $teacher['locale'],
			'is_active'  => (bool) (int) $teacher['is_active'],
		];
	}

	/**
	 * Service result to REST response.
	 *
	 * @param int|bool|WP_Error $result New id, true, or error.
	 * @param int               $status Status for a created id.
	 */
	private static function respond( int|bool|WP_Error $result, int $status = 200 ): WP_REST_Response|WP_Error {
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		return is_int( $result )
			? new WP_REST_Response( [ 'id' => $result ], $status )
			: new WP_REST_Response( [ 'ok' => true ] );
	}
}
