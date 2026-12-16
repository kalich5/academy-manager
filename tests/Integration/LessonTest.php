<?php
/**
 * Attendance, notes, moving and one-off lessons against the WordPress test database.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Integration;

use AcademyManager\Database\Schema;
use AcademyManager\Repositories\CancellationReasonRepository;
use AcademyManager\Repositories\LessonNoteRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\ScheduleRepository;
use AcademyManager\Services\AssignmentService;
use AcademyManager\Services\GenerationService;
use AcademyManager\Services\LessonService;
use AcademyManager\Services\NoTeachingDayService;
use AcademyManager\Services\ScheduleService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use WP_UnitTestCase;

/**
 * Phase 5 tests. The lesson is Monday 2027-01-04 16:00–16:45, taught by Anna.
 */
final class LessonTest extends WP_UnitTestCase {

	private const ADMIN = 1;
	private const AFTER = '2027-01-04 16:50:00';

	private int $anna;
	private int $petr;
	private int $emma;
	private int $lesson;

	public function set_up(): void {
		parent::set_up();
		$this->anna   = $this->teacher( 'anna' );
		$this->petr   = $this->teacher( 'petr' );
		$this->emma   = StudentService::create(
			[
				'first_name' => 'Emma',
				'last_name'  => 'K',
			],
			self::ADMIN
		);
		$this->lesson = LessonService::create( $this->slot(), self::ADMIN );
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
	 * Lesson input for Anna and Emma.
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 * @return array<string,mixed>
	 */
	private function slot( array $overrides = [] ): array {
		return $overrides + [
			'teacher_id'  => $this->anna,
			'student_id'  => $this->emma,
			'lesson_date' => '2027-01-04',
			'start_time'  => '16:00',
			'end_time'    => '16:45',
		];
	}

	/**
	 * Current lesson row.
	 *
	 * @return array<string,mixed>
	 */
	private function row(): array {
		return LessonRepository::find( $this->lesson );
	}

	public function test_default_reasons_are_seeded(): void {
		$this->assertSame( array_keys( CancellationReasonRepository::DEFAULTS ), array_column( CancellationReasonRepository::all(), 'code' ) );
	}

	public function test_attendance_only_after_start_and_sets_payroll_status(): void {
		$early = LessonService::mark_attendance( $this->anna, $this->lesson, 'completed', null, '2027-01-04 15:59:00' );
		$this->assertSame( 'am_lesson_not_started', $early->get_error_code() );

		$this->assertTrue( LessonService::mark_attendance( $this->anna, $this->lesson, 'completed', null, self::AFTER ) );
		$this->assertSame( 'completed', $this->row()['status'] );
		$this->assertSame( 'payable', $this->row()['payroll_status'] );

		$no_reason = LessonService::mark_attendance( $this->anna, $this->lesson, 'not_attended', null, self::AFTER );
		$this->assertSame( 'am_invalid_input', $no_reason->get_error_code() );

		$this->assertTrue( LessonService::mark_attendance( $this->anna, $this->lesson, 'not_attended', 'child_absent', self::AFTER ) );
		$this->assertSame( 'not_attended', $this->row()['status'] );
		$this->assertSame( 'pending', $this->row()['payroll_status'], 'makeup limit decided by payroll' );

		$this->assertTrue( LessonService::mark_attendance( $this->anna, $this->lesson, 'not_attended', 'cancelled_by_teacher', self::AFTER ) );
		$this->assertSame( 'non_payable', $this->row()['payroll_status'] );
		$this->assertSame( '3', (string) $this->row()['ics_sequence'] );
	}

	public function test_attendance_is_audited_with_old_and_new_values(): void {
		global $wpdb;
		LessonService::mark_attendance( $this->anna, $this->lesson, 'completed', null, self::AFTER );
		$table = Schema::table( $wpdb->prefix, 'audit_log' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		$row = $wpdb->get_row( "SELECT * FROM $table WHERE action = 'lesson_status_changed' ORDER BY id DESC LIMIT 1", ARRAY_A );
		$this->assertSame( 'teacher', $row['actor_type'] );
		$this->assertSame( (string) $this->anna, (string) $row['actor_id'] );
		$this->assertStringContainsString( '"scheduled"', $row['metadata'] );
		$this->assertStringContainsString( '"completed"', $row['metadata'] );
	}

	public function test_other_teacher_cannot_touch_the_lesson(): void {
		$this->assertSame( 'am_not_found', LessonService::mark_attendance( $this->petr, $this->lesson, 'completed', null, self::AFTER )->get_error_code() );
		$this->assertSame( 'am_not_found', LessonService::save_note( $this->petr, $this->lesson, 'hi' )->get_error_code() );
		$this->assertSame( 'scheduled', $this->row()['status'] );
	}

	public function test_cancelled_and_locked_lessons_are_read_only(): void {
		global $wpdb;
		$cancel = [
			'status' => 'cancelled',
			'reason' => 'other',
			'source' => 'school',
		];
		$this->assertTrue( LessonService::admin_update( $this->lesson, $cancel, self::ADMIN ) );
		$this->assertSame( 'school', $this->row()['cancellation_source'] );
		$this->assertSame( 'am_lesson_cancelled', LessonService::mark_attendance( $this->anna, $this->lesson, 'completed', null, self::AFTER )->get_error_code() );

		$wpdb->insert(
			Schema::table( $wpdb->prefix, 'payroll_periods' ),
			[
				'period'     => '2027-01',
				'status'     => 'locked',
				'created_at' => '2027-02-01 00:00:00',
			]
		);
		$locked = LessonService::admin_update( $this->lesson, [ 'status' => 'scheduled' ], self::ADMIN );
		$this->assertSame( 'am_payroll_locked', $locked->get_error_code() );
	}

	public function test_note_create_update_delete(): void {
		$this->assertTrue( LessonService::save_note( $this->anna, $this->lesson, 'Scales' ) );
		$this->assertTrue( LessonService::save_note( $this->anna, $this->lesson, 'Scales, homework p. 12' ) );
		$this->assertSame( 'Scales, homework p. 12', LessonNoteRepository::find_for( $this->lesson, $this->anna )['body'] );
		$this->assertSame( 'am_invalid_input', LessonService::save_note( $this->anna, $this->lesson, str_repeat( 'x', 2001 ) )->get_error_code() );
		$this->assertTrue( LessonService::save_note( $this->anna, $this->lesson, '' ) );
		$this->assertNull( LessonNoteRepository::find_for( $this->lesson, $this->anna ) );
	}

	public function test_admin_moves_one_occurrence_without_touching_the_rule(): void {
		AssignmentService::create(
			[
				'teacher_id' => $this->anna,
				'student_id' => $this->emma,
				'valid_from' => '2027-01-01',
			],
			self::ADMIN
		);
		$rule = ScheduleService::create(
			[
				'teacher_id' => $this->anna,
				'student_id' => $this->emma,
				'weekday'    => 1,
				'start_time' => '17:00',
				'end_time'   => '17:30',
				'valid_from' => '2027-01-01',
			],
			self::ADMIN
		);
		GenerationService::run( '2027-01-04', 1 );
		$id = (int) LessonRepository::between( '2027-01-11', '2027-01-11' )[0]['id'];

		$collision = LessonService::admin_update( $id, [ 'lesson_date' => '2027-01-04' ], self::ADMIN );
		$this->assertSame( 'am_lesson_collision', $collision->get_error_code(), '17:00 on Jan 4 is taken by the rule itself' );
		$this->assertSame( 'am_invalid_input', LessonService::admin_update( $id, [ 'end_time' => '17:20' ], self::ADMIN )->get_error_code() );

		NoTeachingDayService::create(
			[
				'name'      => 'Closure',
				'kind'      => 'closure',
				'date_from' => '2027-01-13',
			],
			self::ADMIN,
			'2027-01-04'
		);
		$this->assertSame( 'am_no_teaching_day', LessonService::admin_update( $id, [ 'lesson_date' => '2027-01-13' ], self::ADMIN )->get_error_code() );

		$this->assertTrue( LessonService::admin_update( $id, [ 'lesson_date' => '2027-01-14' ], self::ADMIN ) );
		$moved = LessonRepository::find( $id );
		$this->assertSame( '2027-01-14', $moved['lesson_date'] );
		$this->assertSame( '17:00:00', $moved['start_time'] );
		$this->assertSame( '2027-01-11', $moved['occurrence_date'] );
		$this->assertSame( '1', (string) $moved['ics_sequence'] );

		$this->assertSame( 0, GenerationService::run( '2027-01-04', 1 )['created'], 'the moved occurrence is not generated again' );
		$this->assertSame( '1', (string) ScheduleRepository::find( $rule )['weekday'], 'rule unchanged' );
	}

	public function test_trial_lesson_and_configurable_reason_rule(): void {
		$trial = LessonService::create(
			$this->slot(
				[
					'lesson_date' => '2027-01-05',
					'is_trial'    => true,
				]
			),
			self::ADMIN
		);
		$this->assertSame( '1', (string) LessonRepository::find( $trial )['is_trial'] );

		$reason = array_values( array_filter( CancellationReasonRepository::all(), static fn( $r ) => 'child_absent' === $r['code'] ) )[0];
		$this->assertTrue( LessonService::update_reason( (int) $reason['id'], [ 'payroll_rule' => 'payable' ], self::ADMIN ) );
		LessonService::mark_attendance( $this->anna, $this->lesson, 'not_attended', 'child_absent', self::AFTER );
		$this->assertSame( 'payable', $this->row()['payroll_status'] );

		LessonService::update_reason( (int) $reason['id'], [ 'is_active' => false ], self::ADMIN );
		$inactive = LessonService::mark_attendance( $this->anna, $this->lesson, 'not_attended', 'child_absent', self::AFTER );
		$this->assertSame( 'am_invalid_input', $inactive->get_error_code() );
	}
}
