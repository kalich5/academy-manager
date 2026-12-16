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
use AcademyManager\Services\PayrollService;
use AcademyManager\Services\RateService;
use AcademyManager\Services\StudentPlanService;
use AcademyManager\Services\RequestService;
use AcademyManager\Services\ScheduleService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use AcademyManager\Services\Validate;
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
		return self::respond( ScheduleService::create( $request->get_params(), get_current_user_id() ), 201 );
	}

	/**
	 * PATCH /admin/schedules/{id} (valid_to, is_active; time changes = end + new rule).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_schedule( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( ScheduleService::update( (int) $request['id'], $request->get_params(), get_current_user_id(), wp_date( 'Y-m-d' ) ) );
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
		return self::respond( LessonService::admin_update( (int) $request['id'], $request->get_params(), get_current_user_id() ) );
	}

	/**
	 * POST /admin/lessons/{id}/makeup: new lesson for one that did not take place (lesson_date, start_time, end_time, teacher_id).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function create_makeup( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return self::respond( LessonService::create_makeup( (int) $request['id'], $request->get_params(), get_current_user_id() ), 201 );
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
		return new WP_REST_Response( CancellationReasonRepository::all() );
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
		$month = Validate::month( $request['month'] );
		$csv   = $month ? PayrollService::export( $month ) : Validate::invalid_input();
		if ( $csv instanceof WP_Error ) {
			return $csv;
		}
		return new WP_REST_Response(
			[
				'filename' => "payroll-$month.csv",
				'csv'      => $csv,
			]
		);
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
