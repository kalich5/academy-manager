<?php
/**
 * Admin-only routes and teacher-to-teacher isolation.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Security;

use AcademyManager\Auth\SessionManager;
use AcademyManager\REST\Api;
use AcademyManager\REST\TeacherAuth;
use AcademyManager\Repositories\LessonNoteRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\RequestRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Services\RequestService;
use AcademyManager\Services\AssignmentService;
use AcademyManager\Services\LessonService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * Security regression tests (docs/15-security.md: AdminOnlyOperationsTest, TeacherIsolationTest).
 */
final class AdminIsolationTest extends WP_UnitTestCase {

	private int $anna;
	private int $petr;
	private int $emma;
	private int $karel;
	private int $anna_lesson;

	public function set_up(): void {
		parent::set_up();
		$this->anna  = $this->teacher( 'anna' );
		$this->petr  = $this->teacher( 'petr' );
		$this->emma  = $this->student( 'Emma' );
		$this->karel = $this->student( 'Karel' );
		$this->assign( $this->anna, $this->emma );
		$this->assign( $this->petr, $this->karel );
		$this->anna_lesson = LessonService::create(
			[
				'teacher_id'  => $this->anna,
				'student_id'  => $this->emma,
				'lesson_date' => wp_date( 'Y-m-d' ),
				'start_time'  => '00:00',
				'end_time'    => '00:45',
			],
			1
		);
	}

	public function tear_down(): void {
		unset( $_COOKIE[ SessionManager::COOKIE ] );
		wp_set_current_user( 0 );
		// rest_do_request() skips rest_post_dispatch, where real requests restore the locale.
		TeacherAuth::restore_locale();
		parent::tear_down();
	}

	/**
	 * Creates a teacher.
	 *
	 * @param string $username Username.
	 */
	private function teacher( string $username ): int {
		return TeacherService::create(
			[
				'username'   => $username,
				'password'   => 'long password 1',
				'first_name' => ucfirst( $username ),
				'last_name'  => 'X',
			],
			1
		);
	}

	/**
	 * Creates a student.
	 *
	 * @param string $first_name First name.
	 */
	private function student( string $first_name ): int {
		return StudentService::create(
			[
				'first_name' => $first_name,
				'last_name'  => 'Y',
			],
			1
		);
	}

	/**
	 * Assigns from today, open-ended.
	 *
	 * @param int $teacher Teacher id.
	 * @param int $student Student id.
	 */
	private function assign( int $teacher, int $student ): void {
		AssignmentService::create(
			[
				'teacher_id' => $teacher,
				'student_id' => $student,
				'valid_from' => wp_date( 'Y-m-d' ),
			],
			1
		);
	}

	/**
	 * REST call, optionally as a teacher (cookie + valid CSRF).
	 *
	 * @param string              $method     HTTP method.
	 * @param string              $route      Route below the namespace.
	 * @param int|null            $teacher_id Teacher to act as.
	 * @param array<string,mixed> $params     Params.
	 */
	private function call( string $method, string $route, ?int $teacher_id = null, array $params = [] ): WP_REST_Response {
		unset( $_COOKIE[ SessionManager::COOKIE ] );
		$request = new WP_REST_Request( $method, '/' . Api::ROUTE_NAMESPACE . $route );
		if ( null !== $teacher_id ) {
			$token                             = SessionManager::create( $teacher_id, '', time() );
			$_COOKIE[ SessionManager::COOKIE ] = $token;
			$request->set_header( TeacherAuth::CSRF_HEADER, SessionManager::csrf_token( $token ) );
		}
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	public function test_teacher_session_cannot_use_any_admin_route(): void {
		$attempts = [
			[ 'GET', '/admin/teachers' ],
			[ 'POST', '/admin/teachers' ],
			[ 'PATCH', "/admin/teachers/{$this->anna}" ],
			[ 'POST', "/admin/teachers/{$this->anna}/password" ],
			[ 'GET', '/admin/students' ],
			[ 'POST', '/admin/students' ],
			[ 'GET', '/admin/assignments' ],
			[ 'POST', '/admin/assignments' ],
			[ 'PATCH', '/admin/assignments/1' ],
			[ 'GET', '/admin/schedules' ],
			[ 'POST', '/admin/schedules' ],
			[ 'PATCH', '/admin/schedules/1' ],
			[ 'GET', '/admin/no-teaching-days' ],
			[ 'POST', '/admin/no-teaching-days' ],
			[ 'DELETE', '/admin/no-teaching-days/1' ],
			[ 'POST', '/admin/generation/run' ],
			[ 'GET', '/admin/generation-issues' ],
			[ 'GET', '/admin/lessons' ],
			[ 'POST', '/admin/lessons' ],
			[ 'PATCH', "/admin/lessons/{$this->anna_lesson}" ],
			[ 'GET', '/admin/cancellation-reasons' ],
			[ 'PATCH', '/admin/cancellation-reasons/1' ],
			[ 'POST', "/admin/lessons/{$this->anna_lesson}/makeup" ],
			[ 'GET', '/admin/requests' ],
			[ 'POST', '/admin/requests/1/approve' ],
			[ 'POST', '/admin/requests/1/reject' ],
			[ 'POST', "/admin/lessons/{$this->anna_lesson}/payroll" ],
			[ 'GET', '/admin/rates' ],
			[ 'GET', "/admin/teachers/{$this->anna}/rates" ],
			[ 'POST', "/admin/teachers/{$this->anna}/rates" ],
			[ 'GET', '/admin/semesters' ],
			[ 'POST', '/admin/semesters' ],
			[ 'GET', '/admin/students/status' ],
			[ 'GET', "/admin/students/{$this->emma}/packages" ],
			[ 'POST', "/admin/students/{$this->emma}/packages" ],
			[ 'GET', '/admin/payroll/2026-11' ],
			[ 'GET', "/admin/payroll/2026-11/teachers/{$this->anna}" ],
			[ 'POST', '/admin/payroll/2026-11/close' ],
			[ 'POST', '/admin/payroll/2026-11/unlock' ],
			[ 'GET', '/admin/payroll/2026-11/export' ],
			[ 'GET', '/admin/notifications' ],
			[ 'POST', '/admin/notifications/read' ],
			[ 'GET', '/admin/overview' ],
			[ 'GET', '/admin/settings' ],
			[ 'PATCH', '/admin/settings' ],
			[ 'GET', '/admin/audit-log' ],
			[ 'POST', "/admin/teachers/{$this->petr}/sessions/revoke" ],
			[ 'POST', "/admin/teachers/{$this->petr}/calendar-feed/revoke" ],
		];
		$params   = [
			'teacher_id' => $this->anna,
			'student_id' => $this->karel,
			'valid_from' => '2027-01-01',
		];
		foreach ( $attempts as [ $method, $route ] ) {
			$status = $this->call( $method, $route, $this->anna, $params )->get_status();
			$this->assertContains( $status, [ 401, 403 ], "$method $route returned $status" );
		}
	}

	public function test_admin_can_list_teachers_without_password_hashes(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$response = $this->call( 'GET', '/admin/teachers' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 2, $response->get_data() );
		$this->assertArrayNotHasKey( 'password_hash', $response->get_data()[0] );
	}

	public function test_editor_is_not_an_admin(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'editor' ] ) );
		$this->assertSame( 403, $this->call( 'GET', '/admin/teachers' )->get_status() );
	}

	public function test_teacher_hours_show_only_own_lessons_and_rate(): void {
		\AcademyManager\Services\RateService::create(
			$this->anna,
			[
				'price_30_minor'    => 3000,
				'price_45_minor'    => 4500,
				'price_60_minor'    => 6000,
				'price_trial_minor' => 2500,
				'valid_from'        => '2020-01-01',
			],
			1
		);
		\AcademyManager\Repositories\LessonRepository::update(
			$this->anna_lesson,
			[
				'status'         => 'completed',
				'payroll_status' => 'payable',
			]
		);
		$month = substr( wp_date( 'Y-m-d' ), 0, 7 );

		$anna = $this->call(
			'GET',
			'/me/hours',
			$this->anna,
			[
				'month'      => $month,
				'teacher_id' => $this->petr,
			]
		)->get_data();
		$this->assertCount( 1, $anna['lines'] );
		$this->assertSame( 4500, $anna['amount_minor'] );
		$this->assertSame( 4500, $anna['rate']['price_45_minor'] );

		$petr = $this->call(
			'GET',
			'/me/hours',
			$this->petr,
			[
				'month'      => $month,
				'teacher_id' => $this->anna,
			]
		)->get_data();
		$this->assertSame( [], $petr['lines'], 'never another teacher\'s lessons' );
		$this->assertNull( $petr['rate'], 'never another teacher\'s rate' );
		$this->assertSame( 400, $this->call( 'GET', '/me/hours', $this->anna, [ 'month' => '2026-13' ] )->get_status() );
	}

	public function test_teacher_sees_and_reads_only_own_notifications(): void {
		\AcademyManager\Services\NotificationService::notify( 'teacher', $this->petr, 'lesson_changed', [ 'student' => 'Karel Y.' ] );
		\AcademyManager\Services\NotificationService::notify( 'teacher', $this->anna, 'lesson_assigned', [ 'student' => 'Emma Y.' ] );
		$petr_id = \AcademyManager\Repositories\NotificationRepository::for_recipient( 'teacher', $this->petr )[0]['id'];

		$anna = $this->call( 'GET', '/me/notifications', $this->anna, [ 'teacher_id' => $this->petr ] )->get_data();
		$this->assertCount( 1, $anna['items'] );
		$this->assertSame( 'Emma Y.', $anna['items'][0]['student'] );

		$this->call( 'POST', '/me/notifications/read', $this->anna, [ 'id' => $petr_id ] );
		$this->assertSame( 1, \AcademyManager\Repositories\NotificationRepository::unread( 'teacher', $this->petr ), 'another teacher\'s notification stays unread' );
		$this->call( 'POST', '/me/notifications/read', $this->anna );
		$this->assertSame( 0, \AcademyManager\Repositories\NotificationRepository::unread( 'teacher', $this->anna ) );
	}

	public function test_calendar_feed_is_bound_to_its_token(): void {
		LessonService::create(
			[
				'teacher_id'  => $this->petr,
				'student_id'  => $this->karel,
				'lesson_date' => wp_date( 'Y-m-d' ),
				'start_time'  => '01:00',
				'end_time'    => '01:45',
			],
			1
		);
		$first = $this->call( 'POST', '/me/calendar-feed/regenerate', $this->anna )->get_data()['url'];
		$this->assertMatchesRegularExpression( '#/calendar/[a-f0-9]{64}\.ics$#', $first );
		$this->assertSame( $first, $this->call( 'GET', '/me/calendar-feed', $this->anna )->get_data()['url'], 'link can be copied again' );

		$route = '/' . strstr( substr( $first, strpos( $first, 'calendar/' ) ), '.ics', true ) . '.ics';
		$feed  = $this->call( 'GET', $route );
		$this->assertSame( 200, $feed->get_status() );
		$this->assertStringStartsWith( 'text/calendar', $feed->get_headers()['Content-Type'] );
		$this->assertStringContainsString( 'SUMMARY:Emma Y.', $feed->get_data() );
		$this->assertStringNotContainsString( 'Karel', $feed->get_data(), 'never another teacher\'s lessons' );

		$this->call( 'POST', '/me/calendar-feed/regenerate', $this->anna );
		$this->assertSame( 404, $this->call( 'GET', $route )->get_status(), 'old link stops working' );
		$this->assertSame( 404, $this->call( 'GET', '/calendar/' . str_repeat( 'a', 64 ) . '.ics' )->get_status() );

		$second = $this->call( 'GET', '/me/calendar-feed', $this->anna )->get_data()['url'];
		$route  = '/' . strstr( substr( $second, strpos( $second, 'calendar/' ) ), '.ics', true ) . '.ics';
		\AcademyManager\Services\TeacherService::update( $this->anna, [ 'is_active' => false ], 1 );
		\AcademyManager\Services\TeacherService::update( $this->anna, [ 'is_active' => true ], 1 );
		$this->assertSame( 404, $this->call( 'GET', $route )->get_status(), 'deactivation revokes the link for good' );
	}

	public function test_settings_reject_invalid_values(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		$this->assertSame( 400, $this->call( 'PATCH', '/admin/settings', null, [ 'currency' => 'chf' ] )->get_status() );
		$this->assertSame( 400, $this->call( 'PATCH', '/admin/settings', null, [ 'generation_horizon_months' => 99 ] )->get_status() );
		$this->assertSame( 'EUR', $this->call( 'PATCH', '/admin/settings', null, [ 'currency' => 'EUR' ] )->get_data()['currency'] );
	}

	public function test_teacher_sees_only_own_students_whatever_the_parameters(): void {
		$response = $this->call( 'GET', '/me/students', $this->anna, [ 'teacher_id' => $this->petr ] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ $this->emma ], array_column( $response->get_data(), 'id' ) );

		$response = $this->call( 'GET', '/me/students', $this->petr );
		$this->assertSame( [ $this->karel ], array_column( $response->get_data(), 'id' ) );
	}

	public function test_teacher_cannot_see_or_change_another_teachers_lesson(): void {
		$route = "/me/lessons/{$this->anna_lesson}";
		$this->assertSame( 404, $this->call( 'GET', $route, $this->petr )->get_status() );
		$this->assertSame( 404, $this->call( 'POST', "$route/attendance", $this->petr, [ 'status' => 'completed' ] )->get_status() );
		$this->assertSame( 404, $this->call( 'PUT', "$route/note", $this->petr, [ 'body' => 'x' ] )->get_status() );
		$this->assertSame( 'scheduled', LessonRepository::find( $this->anna_lesson )['status'] );

		$this->assertSame( [], $this->call( 'GET', '/me/lessons', $this->petr )->get_data() );
	}

	public function test_own_lessons_have_no_payroll_fields(): void {
		$response = $this->call( 'GET', '/me/lessons', $this->anna, [ 'teacher_id' => $this->petr ] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( [ $this->anna_lesson ], array_column( $response->get_data(), 'id' ) );
		$this->assertSame( [], array_intersect( [ 'payroll_status', 'amount', 'rate', 'price' ], array_keys( $response->get_data()[0] ) ) );

		$marked = $this->call( 'POST', "/me/lessons/{$this->anna_lesson}/attendance", $this->anna, [ 'status' => 'completed' ] );
		$this->assertSame( 200, $marked->get_status() );
		$this->assertSame( 'completed', $marked->get_data()['status'] );
	}

	public function test_password_change_requires_csrf(): void {
		$_COOKIE[ SessionManager::COOKIE ] = SessionManager::create( $this->anna, '', time() );
		$request                           = new WP_REST_Request( 'PATCH', '/' . Api::ROUTE_NAMESPACE . '/me' );
		$request->set_param( 'current_password', 'long password 1' );
		$request->set_param( 'new_password', 'another long one' );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_pwa_texts_are_public_and_translated(): void {
		// A Czech teacher request first: its translations must not win over the requested language.
		$this->assertSame( 200, $this->call( 'GET', '/me/students', $this->anna )->get_status() );
		$response = $this->call( 'GET', '/i18n/pl_PL' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'pl_PL', $response->get_data()['locale'] );
		$this->assertSame( 'Logowanie', $response->get_data()['strings']['login_title'] );

		$this->assertSame( 'cs_CZ', $this->call( 'GET', '/i18n/xx_XX' )->get_data()['locale'] );
		$this->assertSame( 'Sign in', $this->call( 'GET', '/i18n/en_US' )->get_data()['strings']['login_title'] );
		// The site's own translations are back afterwards.
		$this->assertSame( 'Sign in', __( 'Sign in', 'academy-manager' ) );
	}

	public function test_teacher_responses_use_the_teachers_language(): void {
		TeacherRepository::update( $this->petr, [ 'locale' => 'pl_PL' ] );
		$response = $this->call( 'GET', "/me/lessons/{$this->anna_lesson}", $this->petr );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'Nie znaleziono rekordu.', $response->get_data()['message'] );

		TeacherAuth::restore_locale();
		$this->assertSame( 'The record was not found.', __( 'The record was not found.', 'academy-manager' ) );
	}

	public function test_teacher_changes_only_own_language(): void {
		$response = $this->call( 'PATCH', '/me', $this->anna, [ 'locale' => 'de_DE' ] );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'de_DE', $response->get_data()['teacher']['locale'] );
		$this->assertSame( 'cs_CZ', TeacherRepository::find( $this->petr )['locale'] );

		$this->assertSame( 400, $this->call( 'PATCH', '/me', $this->anna, [ 'locale' => 'xx_XX' ] )->get_status() );
		$this->assertSame( 400, $this->call( 'PATCH', '/me', $this->anna )->get_status() );
	}

	public function test_previous_notes_are_only_the_teachers_own(): void {
		$this->assign( $this->petr, $this->emma );
		$today      = wp_date( 'Y-m-d' );
		$petr_today = LessonService::create(
			[
				'teacher_id'  => $this->petr,
				'student_id'  => $this->emma,
				'lesson_date' => $today,
				'start_time'  => '12:00',
				'end_time'    => '12:45',
			],
			1
		);
		$tomorrow   = LessonService::create(
			[
				'teacher_id'  => $this->anna,
				'student_id'  => $this->emma,
				'lesson_date' => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS ),
				'start_time'  => '10:00',
				'end_time'    => '10:45',
			],
			1
		);
		LessonNoteRepository::save( $this->anna_lesson, $this->anna, 'Anna note' );
		LessonNoteRepository::save( $petr_today, $this->petr, 'Petr note' );

		$data = $this->call( 'GET', "/me/lessons/$tomorrow", $this->anna )->get_data();
		$this->assertSame(
			[
				[
					'date' => $today,
					'body' => 'Anna note',
				],
			],
			$data['previous_notes']
		);
	}

	public function test_teacher_sees_and_withdraws_only_own_requests(): void {
		$id = RequestService::create(
			$this->anna,
			[
				'type'    => 'other',
				'message' => 'Private matter',
			],
			wp_date( 'Y-m-d H:i:s' )
		);
		$this->assertSame( [], $this->call( 'GET', '/me/requests', $this->petr )->get_data() );
		$this->assertSame( 404, $this->call( 'POST', "/me/requests/$id/withdraw", $this->petr )->get_status() );
		$this->assertSame( 'requested', RequestRepository::find( $id )['status'] );

		$mine = $this->call( 'GET', '/me/requests', $this->anna )->get_data();
		$this->assertSame( [ $id ], array_column( $mine, 'id' ) );
		$this->assertArrayNotHasKey( 'resolved_by', $mine[0] );
	}

	public function test_teacher_cannot_request_for_a_foreign_lesson_or_assign_the_substitute(): void {
		$response = $this->call(
			'POST',
			'/me/requests',
			$this->petr,
			[
				'type'      => 'substitution',
				'lesson_id' => $this->anna_lesson,
			]
		);
		$this->assertSame( 404, $response->get_status() );

		$colleagues = $this->call( 'GET', '/me/colleagues', $this->anna )->get_data();
		$this->assertSame( [ $this->petr ], array_column( $colleagues, 'id' ) );
		$this->assertSame( [ 'id', 'first_name', 'last_name' ], array_keys( $colleagues[0] ) );
	}
}
