<?php
/**
 * Recurring rules, no-teaching days and lesson generation against the WordPress test database.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Integration;

use AcademyManager\Database\Schema;
use AcademyManager\Repositories\GenerationIssueRepository;
use AcademyManager\Services\AssignmentService;
use AcademyManager\Services\GenerationService;
use AcademyManager\Services\NoTeachingDayService;
use AcademyManager\Services\ScheduleService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use WP_UnitTestCase;

/**
 * Phase 4 tests. "Today" is Monday 2027-01-04; a 1-month horizon ends 2027-02-03 (5 Mondays).
 */
final class ScheduleGenerationTest extends WP_UnitTestCase {

	private const TODAY = '2027-01-04';
	private const ADMIN = 1;

	private int $anna;
	private int $petr;
	private int $emma;

	public function set_up(): void {
		parent::set_up();
		$this->anna = $this->teacher( 'anna' );
		$this->petr = $this->teacher( 'petr' );
		$this->emma = StudentService::create(
			[
				'first_name' => 'Emma',
				'last_name'  => 'K',
			],
			self::ADMIN
		);
		foreach ( [ $this->anna, $this->petr ] as $teacher ) {
			AssignmentService::create(
				[
					'teacher_id' => $teacher,
					'student_id' => $this->emma,
					'valid_from' => '2026-09-01',
				],
				self::ADMIN
			);
		}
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
	 * Creates a Monday rule, returning id or error.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 * @return int|\WP_Error
	 */
	private function rule( array $overrides = [] ) {
		return ScheduleService::create(
			$overrides + [
				'teacher_id' => $this->anna,
				'student_id' => $this->emma,
				'weekday'    => '1',
				'start_time' => '16:00',
				'end_time'   => '16:45',
				'valid_from' => '2027-01-01',
			],
			self::ADMIN
		);
	}

	/**
	 * Generated lessons of a rule.
	 *
	 * @param int $schedule_id Rule id.
	 * @return array<int,array<string,mixed>>
	 */
	private function lessons( int $schedule_id ): array {
		global $wpdb;
		$table = Schema::table( $wpdb->prefix, 'lessons' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE schedule_id = %d ORDER BY lesson_date", $schedule_id ), ARRAY_A );
	}

	public function test_rule_validation(): void {
		$this->assertSame( 'am_invalid_input', $this->rule( [ 'end_time' => '16:50' ] )->get_error_code(), 'only 30/45/60 minutes' );
		$this->assertSame( 'am_invalid_input', $this->rule( [ 'weekday' => 8 ] )->get_error_code() );
		$this->assertSame( 'am_invalid_input', $this->rule( [ 'valid_to' => '2026-12-31' ] )->get_error_code() );

		$karel = StudentService::create(
			[
				'first_name' => 'Karel',
				'last_name'  => 'B',
			],
			self::ADMIN
		);
		$this->assertSame( 'am_not_assigned', $this->rule( [ 'student_id' => $karel ] )->get_error_code() );
	}

	public function test_rule_collisions_for_teacher_and_student(): void {
		$this->assertIsInt( $this->rule() );
		$same_teacher = $this->rule(
			[
				'start_time' => '16:30',
				'end_time'   => '17:00',
			]
		);
		$this->assertSame( 'am_schedule_collision', $same_teacher->get_error_code() );
		$this->assertSame( 'am_schedule_collision', $this->rule( [ 'teacher_id' => $this->petr ] )->get_error_code(), 'same student' );
		$back_to_back = $this->rule(
			[
				'start_time' => '16:45',
				'end_time'   => '17:15',
			]
		);
		$this->assertIsInt( $back_to_back );
		$this->assertIsInt( $this->rule( [ 'weekday' => 2 ] ), 'other day is fine' );
	}

	public function test_generation_is_idempotent_and_skips_no_teaching_days(): void {
		$id = $this->rule();
		NoTeachingDayService::create(
			[
				'name'      => 'Sportferien',
				'kind'      => 'school_vacation',
				'date_from' => '2027-01-18',
				'date_to'   => '2027-01-22',
			],
			self::ADMIN,
			self::TODAY
		);

		$first = GenerationService::run( self::TODAY, 1 );
		$this->assertSame( 4, $first['created'] );
		$this->assertSame( [ '2027-01-04', '2027-01-11', '2027-01-25', '2027-02-01' ], array_column( $this->lessons( $id ), 'lesson_date' ) );

		$lesson = $this->lessons( $id )[0];
		$this->assertSame( '16:00:00', $lesson['start_time'] );
		$this->assertSame( (string) $this->anna, (string) $lesson['scheduled_teacher_id'] );
		$this->assertSame( (string) $this->anna, (string) $lesson['actual_teacher_id'] );
		$this->assertSame( 'scheduled', $lesson['status'] );

		$this->assertSame( 0, GenerationService::run( self::TODAY, 1 )['created'], 'second run creates nothing' );
		$this->assertCount( 4, $this->lessons( $id ) );
	}

	public function test_new_holiday_removes_only_untouched_future_lessons(): void {
		global $wpdb;
		$id = $this->rule();
		GenerationService::run( self::TODAY, 1 );
		$lessons = $this->lessons( $id );
		$wpdb->update( Schema::table( $wpdb->prefix, 'lessons' ), [ 'status' => 'completed' ], [ 'id' => $lessons[2]['id'] ] );

		NoTeachingDayService::create(
			[
				'name'      => 'Closure',
				'kind'      => 'closure',
				'date_from' => '2027-01-01',
				'date_to'   => '2027-01-31',
			],
			self::ADMIN,
			'2027-01-05'
		);
		$this->assertSame( [ '2027-01-04', '2027-01-18', '2027-02-01' ], array_column( $this->lessons( $id ), 'lesson_date' ), 'past and processed lessons stay' );
	}

	public function test_ending_or_deactivating_a_rule_removes_later_untouched_lessons(): void {
		$id = $this->rule();
		GenerationService::run( self::TODAY, 1 );

		$this->assertTrue( ScheduleService::update( $id, [ 'valid_to' => '2027-01-11' ], self::ADMIN, self::TODAY ) );
		$this->assertSame( [ '2027-01-04', '2027-01-11' ], array_column( $this->lessons( $id ), 'lesson_date' ) );

		$this->assertTrue( ScheduleService::update( $id, [ 'is_active' => false ], self::ADMIN, '2027-01-08' ) );
		$this->assertSame( [ '2027-01-04' ], array_column( $this->lessons( $id ), 'lesson_date' ) );
	}

	public function test_generation_records_collision_instead_of_creating_it(): void {
		global $wpdb;
		$id = $this->rule();
		// A one-off lesson of Petr with Emma already sits in the slot on 2027-01-11.
		$wpdb->insert(
			Schema::table( $wpdb->prefix, 'lessons' ),
			[
				'student_id'           => $this->emma,
				'scheduled_teacher_id' => $this->petr,
				'actual_teacher_id'    => $this->petr,
				'lesson_date'          => '2027-01-11',
				'start_time'           => '16:30:00',
				'end_time'             => '17:00:00',
				'status'               => 'scheduled',
				'payroll_status'       => 'pending',
				'created_at'           => '2027-01-01 00:00:00',
				'updated_at'           => '2027-01-01 00:00:00',
			]
		);

		$result = GenerationService::run( self::TODAY, 1 );
		$this->assertSame( 4, $result['created'] );
		$this->assertSame( 1, $result['issues'] );
		$this->assertNotContains( '2027-01-11', array_column( $this->lessons( $id ), 'lesson_date' ) );

		$issues = GenerationIssueRepository::open();
		$this->assertCount( 1, $issues );
		$this->assertSame( 'student_collision', $issues[0]['issue'] );

		GenerationService::run( self::TODAY, 1 );
		$this->assertCount( 1, GenerationIssueRepository::open(), 'rerun does not duplicate the issue' );
	}
}
