<?php
/**
 * Teachers, students and assignments services against the WordPress test database.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Integration;

use AcademyManager\Auth\SessionManager;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Services\AssignmentService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use WP_Error;
use WP_UnitTestCase;

/**
 * Phase 3 service tests.
 */
final class PeopleTest extends WP_UnitTestCase {

	private const ADMIN = 1;

	/**
	 * Creates a valid teacher.
	 *
	 * @param string $username Username.
	 */
	private function teacher( string $username = 'anna' ): int {
		$id = TeacherService::create(
			[
				'username'   => $username,
				'password'   => 'long password 1',
				'first_name' => 'Anna',
				'last_name'  => 'Nováková',
				'locale'     => 'pl_PL',
			],
			self::ADMIN
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Creates a valid student.
	 *
	 * @param string $mode Student mode.
	 */
	private function student( string $mode = 'school_studio' ): int {
		$id = StudentService::create(
			[
				'first_name' => 'Emma',
				'last_name'  => 'K',
				'mode'       => $mode,
			],
			self::ADMIN
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * Assignment data.
	 *
	 * @param int         $teacher Teacher id.
	 * @param int         $student Student id.
	 * @param string      $from    Y-m-d.
	 * @param string|null $to      Y-m-d or null.
	 * @return array<string,mixed>
	 */
	private function assignment( int $teacher, int $student, string $from, ?string $to ): array {
		return [
			'teacher_id' => $teacher,
			'student_id' => $student,
			'valid_from' => $from,
			'valid_to'   => $to,
		];
	}

	public function test_create_teacher_hashes_password_and_keeps_locale(): void {
		$teacher = TeacherRepository::find( $this->teacher() );
		$this->assertTrue( password_verify( 'long password 1', $teacher['password_hash'] ) );
		$this->assertSame( 'pl_PL', $teacher['locale'] );
	}

	public function test_create_teacher_rejects_invalid_input_and_duplicate_username(): void {
		$this->teacher( 'anna' );
		$base = [
			'username'   => 'other',
			'password'   => 'long password 1',
			'first_name' => 'A',
			'last_name'  => 'B',
		];
		$this->assertSame( 'am_invalid_input', TeacherService::create( [ 'password' => 'short' ] + $base, self::ADMIN )->get_error_code() );
		$this->assertSame( 'am_invalid_input', TeacherService::create( [ 'locale' => 'fr_FR' ] + $base, self::ADMIN )->get_error_code() );
		$this->assertSame( 'am_username_taken', TeacherService::create( [ 'username' => 'ANNA' ] + $base, self::ADMIN )->get_error_code() );
	}

	public function test_deactivating_a_teacher_ends_their_sessions(): void {
		$id    = $this->teacher();
		$token = SessionManager::create( $id, '', time() );
		$this->assertTrue( TeacherService::update( $id, [ 'is_active' => false ], self::ADMIN ) );
		$this->assertNull( SessionManager::find_valid( $token, time() ) );
	}

	public function test_admin_password_reset_ends_sessions(): void {
		$id    = $this->teacher();
		$token = SessionManager::create( $id, '', time() );
		$this->assertTrue( TeacherService::reset_password( $id, 'brand new password', self::ADMIN ) );
		$this->assertNull( SessionManager::find_valid( $token, time() ) );
		$this->assertTrue( password_verify( 'brand new password', TeacherRepository::find( $id )['password_hash'] ) );
	}

	public function test_own_password_change_keeps_this_session_and_ends_others(): void {
		$id      = $this->teacher();
		$current = SessionManager::create( $id, '', time() );
		$other   = SessionManager::create( $id, '', time() );

		$wrong = TeacherService::change_own_password( $id, 'not it', 'brand new password', $current );
		$this->assertSame( 'am_wrong_password', $wrong->get_error_code() );

		$this->assertTrue( TeacherService::change_own_password( $id, 'long password 1', 'brand new password', $current ) );
		$this->assertNotNull( SessionManager::find_valid( $current, time() ) );
		$this->assertNull( SessionManager::find_valid( $other, time() ) );
	}

	public function test_student_mode_is_validated(): void {
		$this->assertSame( 'home', StudentRepository::find( $this->student( 'home' ) )['mode'] );
		$bad = StudentService::create(
			[
				'first_name' => 'A',
				'last_name'  => 'B',
				'mode'       => 'online',
			],
			self::ADMIN
		);
		$this->assertInstanceOf( WP_Error::class, $bad );
	}

	public function test_assignment_dates_and_overlap(): void {
		$teacher = $this->teacher();
		$student = $this->student();
		$id      = AssignmentService::create( $this->assignment( $teacher, $student, '2027-01-01', '2027-06-30' ), self::ADMIN );
		$this->assertIsInt( $id );

		$overlap = AssignmentService::create( $this->assignment( $teacher, $student, '2027-06-30', null ), self::ADMIN );
		$this->assertSame( 'am_assignment_overlap', $overlap->get_error_code() );
		$this->assertIsInt( AssignmentService::create( $this->assignment( $teacher, $student, '2027-07-01', null ), self::ADMIN ) );

		$backwards = AssignmentService::create( $this->assignment( $teacher, $student, '2027-01-01', '2026-12-31' ), self::ADMIN );
		$this->assertSame( 'am_invalid_input', $backwards->get_error_code() );
		$no_student = AssignmentService::create( $this->assignment( $teacher, 999999, '2028-01-01', null ), self::ADMIN );
		$this->assertSame( 'am_invalid_input', $no_student->get_error_code() );

		// Opening the first period would overlap the second one.
		$this->assertSame( 'am_assignment_overlap', AssignmentService::set_end( $id, '', self::ADMIN )->get_error_code() );
		$this->assertTrue( AssignmentService::set_end( $id, '2027-03-31', self::ADMIN ) );
	}

	public function test_teacher_students_follow_assignment_dates(): void {
		$teacher = $this->teacher();
		$student = $this->student();
		AssignmentService::create( $this->assignment( $teacher, $student, '2027-01-01', '2027-01-31' ), self::ADMIN );

		$this->assertCount( 0, StudentRepository::for_teacher( $teacher, '2026-12-31' ) );
		$this->assertCount( 1, StudentRepository::for_teacher( $teacher, '2027-01-15' ) );
		$this->assertCount( 0, StudentRepository::for_teacher( $teacher, '2027-02-01' ) );

		StudentService::update( $student, [ 'is_active' => false ], self::ADMIN );
		$this->assertCount( 0, StudentRepository::for_teacher( $teacher, '2027-01-15' ), 'inactive students are hidden' );
	}
}
