<?php
/**
 * Substitution and other teacher requests, makeup lessons (phase 6).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Integration;

use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\RequestRepository;
use AcademyManager\Services\LessonService;
use AcademyManager\Services\RequestService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use WP_UnitTestCase;

/**
 * Anna teaches Emma on Monday 2027-01-04 16:00–16:45; Petr and Maria are colleagues.
 */
final class RequestTest extends WP_UnitTestCase {

	private const ADMIN  = 1;
	private const BEFORE = '2027-01-04 08:00:00';

	private int $anna;
	private int $petr;
	private int $maria;
	private int $emma;
	private int $lesson;

	public function set_up(): void {
		parent::set_up();
		$this->anna   = $this->teacher( 'anna' );
		$this->petr   = $this->teacher( 'petr' );
		$this->maria  = $this->teacher( 'maria' );
		$this->emma   = $this->student( 'Emma' );
		$this->lesson = $this->lesson( $this->anna, $this->emma );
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
			self::ADMIN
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
				'last_name'  => 'K',
			],
			self::ADMIN
		);
	}

	/**
	 * One-off lesson on 2027-01-04 at 16:00.
	 *
	 * @param int $teacher Teacher.
	 * @param int $student Student.
	 */
	private function lesson( int $teacher, int $student ): int {
		return LessonService::create(
			[
				'teacher_id'  => $teacher,
				'student_id'  => $student,
				'lesson_date' => '2027-01-04',
				'start_time'  => '16:00',
				'end_time'    => '16:45',
			],
			self::ADMIN
		);
	}

	/**
	 * Anna asks for a substitute.
	 *
	 * @param int $proposed Proposed colleague (0 = none).
	 */
	private function ask( int $proposed = 0 ): int|\WP_Error {
		return RequestService::create(
			$this->anna,
			[
				'type'                => 'substitution',
				'lesson_id'           => $this->lesson,
				'proposed_teacher_id' => $proposed,
				'message'             => 'Sick',
			],
			self::BEFORE
		);
	}

	public function test_only_approval_hands_the_lesson_to_the_substitute(): void {
		$id = $this->ask( $this->petr );
		$this->assertIsInt( $id );
		$this->assertSame( (string) $this->anna, (string) LessonRepository::find( $this->lesson )['actual_teacher_id'], 'still Anna until approved' );
		$this->assertSame( 'am_request_exists', $this->ask()->get_error_code() );

		$this->assertTrue( RequestService::approve( $id, [], self::ADMIN ) );
		$lesson = LessonRepository::find( $this->lesson );
		$this->assertSame( (string) $this->petr, (string) $lesson['actual_teacher_id'] );
		$this->assertSame( (string) $this->anna, (string) $lesson['scheduled_teacher_id'], 'planned teacher stays in history' );
		$this->assertSame( '1', (string) $lesson['ics_sequence'] );
		$this->assertNotNull( LessonService::own_lesson( $this->petr, $this->lesson ) );
		$this->assertNull( LessonService::own_lesson( $this->anna, $this->lesson ) );

		$request = RequestRepository::find( $id );
		$this->assertSame( 'approved', $request['status'] );
		$this->assertSame( (string) $this->petr, (string) $request['assigned_teacher_id'] );
		$this->assertSame( 'am_request_resolved', RequestService::approve( $id, [], self::ADMIN )->get_error_code() );
	}

	public function test_admin_may_choose_another_substitute_but_not_a_colliding_one(): void {
		$this->lesson( $this->petr, $this->student( 'Luka' ) );
		$id = $this->ask( $this->petr );

		$this->assertSame( 'am_lesson_collision', RequestService::approve( $id, [], self::ADMIN )->get_error_code() );
		$this->assertSame( 'requested', RequestRepository::find( $id )['status'] );
		$this->assertSame( (string) $this->anna, (string) LessonRepository::find( $this->lesson )['actual_teacher_id'] );

		$this->assertSame( 'am_invalid_input', RequestService::approve( $id, [ 'teacher_id' => $this->anna ], self::ADMIN )->get_error_code() );
		$this->assertTrue( RequestService::approve( $id, [ 'teacher_id' => $this->maria ], self::ADMIN ) );
		$this->assertSame( (string) $this->maria, (string) LessonRepository::find( $this->lesson )['actual_teacher_id'] );
	}

	public function test_without_a_proposal_the_admin_must_choose(): void {
		$id = $this->ask();
		$this->assertSame( 'am_invalid_input', RequestService::approve( $id, [], self::ADMIN )->get_error_code() );
	}

	public function test_rejection_and_withdrawal_leave_the_lesson_alone(): void {
		$id = $this->ask( $this->petr );
		$this->assertTrue( RequestService::reject( $id, [ 'note' => 'Find another day' ], self::ADMIN ) );
		$this->assertSame( 'rejected', RequestRepository::find( $id )['status'] );
		$this->assertSame( 'Find another day', RequestRepository::find( $id )['resolution_note'] );
		$this->assertSame( 'am_request_resolved', RequestService::approve( $id, [], self::ADMIN )->get_error_code() );

		$again = $this->ask( $this->petr );
		$this->assertSame( 'am_not_found', RequestService::withdraw( $this->petr, $again )->get_error_code() );
		$this->assertTrue( RequestService::withdraw( $this->anna, $again ) );
		$this->assertSame( 'cancelled', RequestRepository::find( $again )['status'] );
		$this->assertSame( (string) $this->anna, (string) LessonRepository::find( $this->lesson )['actual_teacher_id'] );
	}

	public function test_teacher_can_only_ask_about_own_future_lessons(): void {
		$started = RequestService::create(
			$this->anna,
			[
				'type'      => 'substitution',
				'lesson_id' => $this->lesson,
			],
			'2027-01-04 16:10:00'
		);
		$this->assertSame( 'am_lesson_processed', $started->get_error_code() );
		$foreign = RequestService::create(
			$this->petr,
			[
				'type'      => 'substitution',
				'lesson_id' => $this->lesson,
			],
			self::BEFORE
		);
		$this->assertSame( 'am_not_found', $foreign->get_error_code() );
		$this->assertSame( 'am_invalid_input', $this->ask( $this->anna )->get_error_code(), 'cannot propose yourself' );
		$this->assertSame( 'am_invalid_input', RequestService::create( $this->anna, [ 'type' => 'substitution' ], self::BEFORE )->get_error_code() );
		$this->assertIsInt(
			RequestService::create(
				$this->anna,
				[
					'type'    => 'other',
					'message' => 'New keyboard?',
				],
				self::BEFORE
			)
		);
	}

	public function test_cancel_and_make_up_later_keeps_the_original(): void {
		$id = RequestService::create(
			$this->anna,
			[
				'type'      => 'cancel_reschedule',
				'lesson_id' => $this->lesson,
			],
			self::BEFORE
		);
		$this->assertTrue( RequestService::approve( $id, [], self::ADMIN ) );
		$original = LessonRepository::find( $this->lesson );
		$this->assertSame( 'cancelled', $original['status'] );
		$this->assertSame( 'teacher', $original['cancellation_source'] );
		$this->assertSame( 'non_payable', $original['payroll_status'] );

		$slot   = [
			'lesson_date' => '2027-01-06',
			'start_time'  => '16:00',
			'end_time'    => '16:45',
		];
		$makeup = LessonService::create_makeup( $this->lesson, $slot, self::ADMIN );
		$this->assertIsInt( $makeup );
		$row = LessonRepository::find( $makeup );
		$this->assertSame( '1', (string) $row['is_makeup'] );
		$this->assertSame( (string) $this->lesson, (string) $row['replacement_for_lesson_id'] );
		$this->assertSame( (string) $this->anna, (string) $row['actual_teacher_id'] );
		$this->assertSame( (string) $this->emma, (string) $row['student_id'] );
		$this->assertSame( 'cancelled', LessonRepository::find( $this->lesson )['status'], 'original untouched' );

		$this->assertSame( 'am_makeup_exists', LessonService::create_makeup( $this->lesson, $slot, self::ADMIN )->get_error_code() );
		$this->assertSame( 'am_makeup_not_needed', LessonService::create_makeup( $makeup, $slot, self::ADMIN )->get_error_code() );
	}
}
