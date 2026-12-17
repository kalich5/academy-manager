<?php
/**
 * Monthly payroll from concrete lessons: report, close (snapshot + lock), audited unlock, export.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Payroll\Calculator;
use AcademyManager\Payroll\MakeupPolicy;
use AcademyManager\Payroll\Xlsx;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\PayrollItemRepository;
use AcademyManager\Repositories\PayrollPeriodRepository;
use AcademyManager\Repositories\RateRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Scheduling\Occurrences;
use AcademyManager\Settings;
use WP_Error;

/**
 * Payroll for one month ("YYYY-MM").
 */
final class PayrollService {

	/**
	 * Lines of a month: locked months from the snapshot, open months computed live.
	 *
	 * Each line: lesson_id, teacher_id, date, start_time, end_time, minutes, student {first_name,last_name},
	 * type, amount_minor (null = undecided or no rate), decided, reason, substitute_for.
	 *
	 * @param string   $month      YYYY-MM.
	 * @param int|null $teacher_id Only this (actual) teacher.
	 * @return array{status:string,currency:string,lines:array<int,array<string,mixed>>}
	 */
	public static function lines( string $month, ?int $teacher_id = null ): array {
		MakeupPolicy::flush();
		$period = PayrollPeriodRepository::find_by_period( $month );
		if ( $period && 'locked' === $period['status'] ) {
			$items = PayrollItemRepository::for_period( (int) $period['id'], $teacher_id );
			return [
				'status'   => 'locked',
				'currency' => $items ? (string) $items[0]['currency'] : Settings::get( 'currency' ),
				'lines'    => array_map( static fn( array $item ): array => self::line( $item, $item['basis'], (int) $item['amount_minor'], true ), $items ),
			];
		}
		[ $from, $to ] = self::range( $month );
		$rates         = [];
		$lines         = [];
		foreach ( LessonRepository::processed( $from, $to, $teacher_id ) as $lesson ) {
			$status = MakeupPolicy::effective_status( $lesson );
			if ( 'non_payable' === $status ) {
				continue;
			}
			$teacher                                       = (int) $lesson['actual_teacher_id'];
			$rates[ $teacher ][ $lesson['lesson_date'] ] ??= RateRepository::valid_on( $teacher, $lesson['lesson_date'] );
			$decided                                       = 'payable' === $status;
			$amount                                        = $decided ? Calculator::amount( $lesson, $rates[ $teacher ][ $lesson['lesson_date'] ] ) : null;
			$lines[]                                       = self::line( $lesson, Calculator::type( $lesson ), $amount, $decided );
		}
		return [
			'status'   => 'open',
			'currency' => Settings::get( 'currency' ),
			'lines'    => $lines,
		];
	}

	/**
	 * Admin overview: per-teacher totals, paid cancellations with their reason, and what blocks closing.
	 *
	 * @param string $month YYYY-MM.
	 * @param string $today Y-m-d.
	 * @return array<string,mixed>
	 */
	public static function summary( string $month, string $today ): array {
		$report   = self::lines( $month );
		$teachers = [];
		foreach ( TeacherRepository::all() as $teacher ) {
			$teachers[ (int) $teacher['id'] ] = [
				'teacher_id'   => (int) $teacher['id'],
				'first_name'   => $teacher['first_name'],
				'last_name'    => $teacher['last_name'],
				'counts'       => array_fill_keys( Calculator::TYPES, 0 ),
				'lessons'      => 0,
				'amount_minor' => 0,
			];
		}
		foreach ( $report['lines'] as $line ) {
			$row = &$teachers[ $line['teacher_id'] ];
			++$row['counts'][ $line['type'] ];
			++$row['lessons'];
			$row['amount_minor'] += (int) $line['amount_minor'];
			unset( $row );
		}
		$teachers = array_values( array_filter( $teachers, static fn( array $t ): bool => $t['lessons'] > 0 ) );
		return [
			'month'          => $month,
			'status'         => $report['status'],
			'currency'       => $report['currency'],
			'teachers'       => $teachers,
			'lessons'        => array_sum( array_column( $teachers, 'lessons' ) ),
			'amount_minor'   => array_sum( array_column( $teachers, 'amount_minor' ) ),
			'paid_cancelled' => array_values( array_filter( $report['lines'], static fn( array $l ): bool => 'paid_cancelled' === $l['type'] && $l['decided'] ) ),
			'problems'       => 'locked' === $report['status'] ? self::no_problems() : self::problems( $month, $report['lines'], $today ),
		];
	}

	/**
	 * Closes a finished month: checks it, writes the snapshot, fixes lesson payroll statuses, locks it.
	 *
	 * @param string $month    YYYY-MM.
	 * @param int    $admin_id Acting WP user.
	 * @param string $today    Y-m-d.
	 */
	public static function close( string $month, int $admin_id, string $today ): true|WP_Error {
		[ $from, $to ] = self::range( $month );
		if ( $to >= $today ) {
			return LessonService::conflict( 'am_payroll_month_running', __( 'A month can be closed only after it has ended.', 'academy-manager' ) );
		}
		$period = PayrollPeriodRepository::find_by_period( $month );
		if ( $period && 'locked' === $period['status'] ) {
			return LessonService::conflict( 'am_payroll_locked', __( 'This month is closed for payroll and can no longer be changed.', 'academy-manager' ) );
		}
		$report   = self::lines( $month );
		$problems = self::problems( $month, $report['lines'], $today );
		if ( array_filter( $problems ) ) {
			return new WP_Error(
				'am_payroll_incomplete',
				__( 'The month still has unrecorded lessons, undecided absences or teachers without a rate.', 'academy-manager' ),
				[
					'status'   => 409,
					'problems' => $problems,
				]
			);
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( $period ) {
			PayrollPeriodRepository::update(
				(int) $period['id'],
				[
					'status'    => 'locked',
					'locked_at' => $now,
					'locked_by' => $admin_id,
				]
			);
			$period_id = (int) $period['id'];
		} else {
			$period_id = PayrollPeriodRepository::insert_row(
				[
					'period'    => $month,
					'status'    => 'locked',
					'locked_at' => $now,
					'locked_by' => $admin_id,
				]
			);
		}
		// Absences decided by the makeup limit keep that decision even if history changes after an unlock.
		foreach ( LessonRepository::processed( $from, $to ) as $lesson ) {
			$status = MakeupPolicy::effective_status( $lesson );
			if ( $status !== $lesson['payroll_status'] ) {
				LessonRepository::update( (int) $lesson['id'], [ 'payroll_status' => $status ] );
			}
		}
		$total = 0;
		foreach ( $report['lines'] as $line ) {
			$rate = RateRepository::valid_on( $line['teacher_id'], $line['date'] );
			PayrollItemRepository::insert_row(
				[
					'payroll_period_id' => $period_id,
					'lesson_id'         => $line['lesson_id'],
					'teacher_id'        => $line['teacher_id'],
					'duration_minutes'  => $line['minutes'],
					'rate_minor'        => (int) $line['amount_minor'],
					'amount_minor'      => (int) $line['amount_minor'],
					'currency'          => $rate ? $rate['currency'] : Settings::get( 'currency' ),
					'basis'             => $line['type'],
				]
			);
			$total += (int) $line['amount_minor'];
		}
		AuditLog::record(
			'admin',
			$admin_id,
			'payroll_closed',
			'payroll_period',
			$period_id,
			[
				'month'        => $month,
				'items'        => count( $report['lines'] ),
				'amount_minor' => $total,
			]
		);
		return true;
	}

	/**
	 * Admin decision on an absence that waits for one (home mode, or no semester): paid or not.
	 *
	 * @param int    $lesson_id Lesson.
	 * @param mixed  $status    payable | non_payable.
	 * @param int    $admin_id  Acting WP user.
	 */
	public static function decide( int $lesson_id, mixed $status, int $admin_id ): true|WP_Error {
		$lesson = LessonRepository::find( $lesson_id );
		if ( ! $lesson ) {
			return Validate::not_found();
		}
		if ( ! in_array( $status, [ 'payable', 'non_payable' ], true ) || in_array( $lesson['status'], [ 'scheduled', 'completed' ], true ) ) {
			return Validate::invalid_input();
		}
		if ( PayrollPeriodRepository::is_locked( $lesson['lesson_date'] ) ) {
			return LessonService::conflict( 'am_payroll_locked', __( 'This month is closed for payroll and can no longer be changed.', 'academy-manager' ) );
		}
		LessonRepository::update( $lesson_id, [ 'payroll_status' => $status ] );
		AuditLog::record(
			'admin',
			$admin_id,
			'lesson_payroll_decided',
			'lesson',
			$lesson_id,
			[
				'old' => $lesson['payroll_status'],
				'new' => $status,
			]
		);
		return true;
	}

	/**
	 * Explicit, audited unlock: the snapshot is dropped and the month is computed live again.
	 *
	 * @param string $month    YYYY-MM.
	 * @param int    $admin_id Acting WP user.
	 */
	public static function unlock( string $month, int $admin_id ): true|WP_Error {
		$period = PayrollPeriodRepository::find_by_period( $month );
		if ( ! $period || 'locked' !== $period['status'] ) {
			return LessonService::conflict( 'am_payroll_not_closed', __( 'This month is not closed.', 'academy-manager' ) );
		}
		PayrollItemRepository::delete_period( (int) $period['id'] );
		PayrollPeriodRepository::update(
			(int) $period['id'],
			[
				'status'      => 'open',
				'unlocked_at' => gmdate( 'Y-m-d H:i:s' ),
				'unlocked_by' => $admin_id,
			]
		);
		AuditLog::record( 'admin', $admin_id, 'payroll_unlocked', 'payroll_period', (int) $period['id'], [ 'month' => $month ] );
		return true;
	}

	/**
	 * Export: the whole month (only when closed, for payroll) or one teacher's report (any month).
	 *
	 * @param string   $month      YYYY-MM.
	 * @param string   $format     csv | xlsx.
	 * @param int|null $teacher_id One teacher.
	 * @return array{filename:string,mime:string,body:string}|WP_Error
	 */
	public static function export( string $month, string $format = 'csv', ?int $teacher_id = null ): array|WP_Error {
		$report = self::lines( $month, $teacher_id );
		if ( null === $teacher_id && 'locked' !== $report['status'] ) {
			return LessonService::conflict( 'am_payroll_not_closed', __( 'This month is not closed.', 'academy-manager' ) );
		}
		$names = [];
		foreach ( TeacherRepository::all() as $teacher ) {
			$names[ (int) $teacher['id'] ] = $teacher['first_name'] . ' ' . $teacher['last_name'];
		}
		$xlsx = 'xlsx' === $format && Xlsx::available();
		$rows = [ [ 'teacher', 'date', 'start', 'end', 'minutes', 'student', 'type', 'reason', 'amount', 'currency' ] ];
		foreach ( $report['lines'] as $line ) {
			if ( ! $line['decided'] ) {
				continue;
			}
			$amount = (int) $line['amount_minor'] / 100;
			$rows[] = [
				$names[ $line['teacher_id'] ] ?? '',
				$line['date'],
				$line['start_time'],
				$line['end_time'],
				$line['minutes'],
				$line['student']['first_name'] . ' ' . $line['student']['last_name'],
				$line['type'],
				(string) $line['reason'],
				$xlsx ? $amount : number_format( $amount, 2, '.', '' ),
				$report['currency'],
			];
		}
		$name = 'payroll-' . $month . ( $teacher_id ? '-teacher-' . $teacher_id : '' );
		if ( $xlsx ) {
			return [
				'filename' => $name . '.xlsx',
				'mime'     => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'body'     => Xlsx::build( $month, $rows ),
			];
		}
		return [
			'filename' => $name . '.csv',
			'mime'     => 'text/csv',
			// BOM so Excel reads UTF-8 names correctly.
			'body'     => "\xEF\xBB\xBF" . implode( "\r\n", array_map( [ self::class, 'csv_row' ], $rows ) ) . "\r\n",
		];
	}

	/**
	 * First and last day of a month.
	 *
	 * @param string $month YYYY-MM.
	 * @return array{0:string,1:string}
	 */
	public static function range( string $month ): array {
		return [ "$month-01", gmdate( 'Y-m-t', strtotime( "$month-01 UTC" ) ) ];
	}

	/**
	 * What blocks closing: unrecorded lessons, absences waiting for an admin decision, lines without a rate.
	 *
	 * @param string                           $month YYYY-MM.
	 * @param array<int,array<string,mixed>>   $lines Live lines.
	 * @param string                           $today Y-m-d.
	 * @return array{unrecorded:int[],undecided:int[],missing_rate:int[]}
	 */
	private static function problems( string $month, array $lines, string $today ): array {
		[ $from, $to ] = self::range( $month );
		return [
			'unrecorded'   => array_map( 'intval', array_column( LessonRepository::unrecorded( $from, $to, $today ), 'id' ) ),
			'undecided'    => array_column( array_filter( $lines, static fn( array $l ): bool => ! $l['decided'] ), 'lesson_id' ),
			'missing_rate' => array_column( array_filter( $lines, static fn( array $l ): bool => $l['decided'] && null === $l['amount_minor'] ), 'lesson_id' ),
		];
	}

	/**
	 * Empty problem list.
	 *
	 * @return array{unrecorded:int[],undecided:int[],missing_rate:int[]}
	 */
	private static function no_problems(): array {
		return [
			'unrecorded'   => [],
			'undecided'    => [],
			'missing_rate' => [],
		];
	}

	/**
	 * One report line.
	 *
	 * @param array<string,mixed> $row     Lesson (or snapshot item joined with its lesson).
	 * @param string              $type    Calculator type.
	 * @param int|null            $amount  Minor units.
	 * @param bool                $decided Whether the lesson is decided payable.
	 * @return array<string,mixed>
	 */
	private static function line( array $row, string $type, ?int $amount, bool $decided ): array {
		return [
			'lesson_id'      => (int) ( $row['lesson_id'] ?? $row['id'] ),
			'teacher_id'     => (int) ( $row['teacher_id'] ?? $row['actual_teacher_id'] ),
			'date'           => $row['lesson_date'],
			'start_time'     => substr( $row['start_time'], 0, 5 ),
			'end_time'       => substr( $row['end_time'], 0, 5 ),
			'minutes'        => Occurrences::minutes( $row['start_time'], $row['end_time'] ),
			'student'        => [
				'first_name' => $row['first_name'],
				'last_name'  => $row['last_name'],
			],
			'type'           => $type,
			'amount_minor'   => $amount,
			'decided'        => $decided,
			'reason'         => $row['reason_code'] ?? null,
			'substitute_for' => 'substitution' === $type ? ( $row['scheduled_first_name'] ?? null ) : null,
		];
	}

	/**
	 * CSV line with quoting (and a guard against spreadsheet formulas).
	 *
	 * @param array<int,mixed> $fields Values.
	 */
	private static function csv_row( array $fields ): string {
		return implode(
			',',
			array_map(
				static function ( $value ): string {
					$value = (string) $value;
					if ( '' !== $value && in_array( $value[0], [ '=', '+', '-', '@' ], true ) && ! is_numeric( $value ) ) {
						$value = "'" . $value;
					}
					return '"' . str_replace( '"', '""', $value ) . '"';
				},
				$fields
			)
		);
	}
}
