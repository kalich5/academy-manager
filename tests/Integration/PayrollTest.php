<?php
/**
 * Rates, semesters, makeup limit, prepaid lessons and monthly payroll (phase 8).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Integration;

use AcademyManager\Payroll\MakeupPolicy;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\PayrollPeriodRepository;
use AcademyManager\Repositories\ScheduleRepository;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Services\LessonService;
use AcademyManager\Services\PayrollService;
use AcademyManager\Services\RateService;
use AcademyManager\Services\StudentPlanService;
use AcademyManager\Services\StudentService;
use AcademyManager\Services\TeacherService;
use WP_UnitTestCase;

/**
 * November 2026: Anna teaches Emma (school/studio, 1× weekly) and Mia (home); semester HS 2026.
 */
final class PayrollTest extends WP_UnitTestCase {

	private const ADMIN = 1;
	private const TODAY = '2026-12-17';

	private int $anna;
	private int $emma;
	private int $mia;
	private int $semester;

	public function set_up(): void {
		parent::set_up();
		MakeupPolicy::flush();
		$this->anna     = TeacherService::create(
			[
				'username'   => 'anna',
				'password'   => 'long password 1',
				'first_name' => 'Anna',
				'last_name'  => 'X',
			],
			self::ADMIN
		);
		$this->emma     = StudentService::create(
			[
				'first_name' => 'Emma',
				'last_name'  => 'K',
			],
			self::ADMIN
		);
		$this->mia      = StudentService::create(
			[
				'first_name' => 'Mia',
				'last_name'  => 'S',
				'mode'       => 'home',
			],
			self::ADMIN
		);
		$this->semester = StudentPlanService::create_semester(
			[
				'school_year' => '2026/27',
				'name'        => 'HS 2026',
				'date_from'   => '2026-08-17',
				'date_to'     => '2027-01-31',
			],
			self::ADMIN
		);
		$this->rate( '2026-09-01', 4500 );
		ScheduleRepository::insert_row(
			[
				'student_id' => $this->emma,
				'teacher_id' => $this->anna,
				'weekday'    => 1,
				'start_time' => '16:00:00',
				'end_time'   => '16:45:00',
				'valid_from' => '2026-09-01',
				'is_active'  => 1,
			]
		);
	}

	/**
	 * Anna's rate from a date.
	 *
	 * @param string $from     Y-m-d.
	 * @param int    $price_45 45-minute price.
	 */
	private function rate( string $from, int $price_45 ): void {
		$this->assertIsInt(
			RateService::create(
				$this->anna,
				[
					'price_30_minor'    => 3200,
					'price_45_minor'    => $price_45,
					'price_60_minor'    => 5800,
					'price_trial_minor' => 2500,
					'valid_from'        => $from,
				],
				self::ADMIN
			)
		);
	}

	/**
	 * Lesson with Anna at 16:00, recorded with a status.
	 *
	 * @param int    $student Student.
	 * @param string $date    Y-m-d.
	 * @param string $status  completed | not_attended.
	 * @param string $end     End time.
	 * @param bool   $trial   Trial lesson.
	 */
	private function lesson( int $student, string $date, string $status, string $end = '16:45', bool $trial = false ): int {
		$id = LessonService::create(
			[
				'teacher_id'  => $this->anna,
				'student_id'  => $student,
				'lesson_date' => $date,
				'start_time'  => '16:00',
				'end_time'    => $end,
				'is_trial'    => $trial,
			],
			self::ADMIN
		);
		$this->assertIsInt( $id );
		$data = [ 'status' => $status ] + ( 'not_attended' === $status ? [ 'reason' => 'child_absent' ] : [] );
		$this->assertTrue( LessonService::admin_update( $id, $data, self::ADMIN ) );
		return $id;
	}

	public function test_makeup_limit_trial_price_and_closing(): void {
		$this->lesson( $this->emma, '2026-11-02', 'completed' );
		$made_up = $this->lesson( $this->emma, '2026-11-09', 'not_attended' );
		$paid    = $this->lesson( $this->emma, '2026-11-16', 'not_attended' );
		$this->lesson( $this->emma, '2026-11-23', 'completed', '16:30', true );
		$home = $this->lesson( $this->mia, '2026-11-04', 'not_attended' );

		$summary = PayrollService::summary( '2026-11', self::TODAY );
		$this->assertSame( [ $home ], $summary['problems']['undecided'], 'home absence waits for the admin' );
		$this->assertSame( [ $paid ], array_column( $summary['paid_cancelled'], 'lesson_id' ), 'first absence is made up, the second is paid' );
		$this->assertSame( 4500 + 4500 + 2500, $summary['amount_minor'], 'trial lesson has its own price' );
		$this->assertSame( 'am_payroll_incomplete', PayrollService::close( '2026-11', self::ADMIN, self::TODAY )->get_error_code() );

		$this->assertTrue( PayrollService::decide( $home, 'payable', self::ADMIN ) );
		$this->assertTrue( PayrollService::close( '2026-11', self::ADMIN, self::TODAY ) );
		$this->assertSame( 'non_payable', LessonRepository::find( $made_up )['payroll_status'], 'decision is fixed on close' );
		$this->assertSame( 'payable', LessonRepository::find( $paid )['payroll_status'] );
		$this->assertTrue( PayrollPeriodRepository::is_locked( '2026-11-30' ) );
		$this->assertSame( 'am_payroll_locked', LessonService::admin_update( $made_up, [ 'status' => 'completed' ], self::ADMIN )->get_error_code() );

		// A later rate change does not touch the closed month.
		$this->rate( '2026-11-01', 9900 );
		$this->assertSame( 4500 * 3 + 2500, PayrollService::summary( '2026-11', self::TODAY )['amount_minor'] );
		$csv = PayrollService::export( '2026-11' )['body'];
		if ( \AcademyManager\Payroll\Xlsx::available() ) {
			$xlsx = PayrollService::export( '2026-11', 'xlsx' );
			$this->assertSame( 'PK', substr( $xlsx['body'], 0, 2 ), 'xlsx is a zip' );
			$this->assertStringEndsWith( '.xlsx', $xlsx['filename'] );
		}
		$this->assertStringContainsString( '"paid_cancelled"', $csv );
		$this->assertStringContainsString( '"45.00"', $csv );

		$this->assertTrue( PayrollService::unlock( '2026-11', self::ADMIN ) );
		$this->assertSame( 'open', PayrollService::summary( '2026-11', self::TODAY )['status'] );
		$this->assertSame( 9900 * 3 + 2500, PayrollService::summary( '2026-11', self::TODAY )['amount_minor'], 'unlocked month is computed live again' );
		$this->assertSame( 'am_payroll_not_closed', PayrollService::export( '2026-11' )->get_error_code() );
	}

	public function test_running_month_and_missing_rate_block_closing(): void {
		$this->assertSame( 'am_payroll_month_running', PayrollService::close( '2026-12', self::ADMIN, self::TODAY )->get_error_code() );
		$id = $this->lesson( $this->emma, '2026-08-31', 'completed' );
		$this->assertSame( [ $id ], PayrollService::summary( '2026-08', self::TODAY )['problems']['missing_rate'] );
		$this->assertSame( 'am_payroll_incomplete', PayrollService::close( '2026-08', self::ADMIN, self::TODAY )->get_error_code() );
	}

	public function test_student_status_counts_makeups_and_prepaid_lessons(): void {
		$package = [
			'lessons_total' => 3,
			'semester_id'   => $this->semester,
		];
		$this->assertIsInt( StudentPlanService::create_package( $this->emma, $package, self::ADMIN ) );
		$this->assertSame( 'am_invalid_input', StudentPlanService::create_package( $this->emma, [ 'lessons_total' => 0 ] + $package, self::ADMIN )->get_error_code() );
		$this->lesson( $this->emma, '2026-11-02', 'completed' );
		$this->lesson( $this->emma, '2026-11-09', 'not_attended' );

		$status = MakeupPolicy::student_status( StudentRepository::find( $this->emma ), self::TODAY );
		$this->assertSame(
			[
				'used'      => 1,
				'total'     => 1,
				'exhausted' => true,
			],
			$status['makeups']
		);
		$this->assertSame( 2, $status['prepaid']['remaining'], 'a made-up absence does not use a prepaid lesson' );
		$this->assertTrue( $status['prepaid']['low'] );
		$this->assertNull( MakeupPolicy::student_status( StudentRepository::find( $this->mia ), self::TODAY )['makeups'], 'home: by agreement' );
	}

	public function test_semesters_do_not_overlap_and_rates_validate(): void {
		$overlap = [
			'school_year' => '2026/27',
			'name'        => 'FS 2027',
			'date_from'   => '2027-01-15',
			'date_to'     => '2027-07-10',
		];
		$this->assertSame( 'am_semester_overlap', StudentPlanService::create_semester( $overlap, self::ADMIN )->get_error_code() );
		$bad_rate = [
			'price_30_minor' => -1,
			'valid_from'     => '2026-09-01',
		];
		$this->assertSame( 'am_invalid_input', RateService::create( $this->anna, $bad_rate, self::ADMIN )->get_error_code() );
	}
}
