<?php
/**
 * Makeup entitlement and prepaid lessons per student (UX decisions 4–6), read from the lesson history.
 *
 * Nothing is stored: the n-th student-caused absence in a semester is made up while n <= weekly lessons,
 * so the answer is always reproducible from the lessons themselves.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Payroll;

use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\PackageRepository;
use AcademyManager\Repositories\ScheduleRepository;
use AcademyManager\Repositories\SemesterRepository;

/**
 * Effective payroll status of absences; student status for admin and teacher screens.
 */
final class MakeupPolicy {

	/**
	 * Per-request cache: "student|semester" => [ absence lesson ids in order, entitlement ].
	 *
	 * @var array<string,array{0:int[],1:int}>
	 */
	private static array $cache = [];

	/**
	 * Forgets cached semesters (after lessons change within one request, e.g. in tests).
	 */
	public static function flush(): void {
		self::$cache = [];
	}

	/**
	 * Payroll status a processed lesson has now: payable, non_payable or pending (admin must decide).
	 *
	 * @param array<string,mixed> $lesson LessonRepository::processed() row (needs mode and payroll_rule).
	 */
	public static function effective_status( array $lesson ): string {
		if ( 'completed' === $lesson['status'] ) {
			return 'payable';
		}
		if ( 'pending' !== $lesson['payroll_status'] || 'threshold' !== ( $lesson['payroll_rule'] ?? null ) ) {
			return $lesson['payroll_status'];
		}
		$semester = SemesterRepository::containing( $lesson['lesson_date'] );
		if ( ! $semester ) {
			return Calculator::threshold_status( (string) $lesson['mode'], null, 0 );
		}
		[ $absences, $entitlement ] = self::semester( (int) $lesson['student_id'], $semester );
		$position                   = array_search( (int) $lesson['id'], $absences, true );
		return Calculator::threshold_status( (string) $lesson['mode'], false === $position ? null : $position, $entitlement );
	}

	/**
	 * Status shown on Students / My students: makeups in the current semester and prepaid lessons. No amounts.
	 *
	 * @param array<string,mixed> $student Student row.
	 * @param string              $date    Y-m-d (today).
	 * @return array<string,mixed>
	 */
	public static function student_status( array $student, string $date ): array {
		$id       = (int) $student['id'];
		$semester = SemesterRepository::containing( $date );
		$makeups  = null;
		if ( 'home' !== $student['mode'] && $semester ) {
			[ $absences, $entitlement ] = self::semester( $id, $semester );
			$makeups                    = [
				'used'      => min( count( $absences ), $entitlement ),
				'total'     => $entitlement,
				'exhausted' => count( $absences ) >= $entitlement,
			];
		}
		$package = PackageRepository::current( $id, $date );
		$prepaid = null;
		if ( $package ) {
			$used    = self::consumed( $id, $package['date_from'], $package['date_to'] ?? '9999-12-31' );
			$prepaid = [
				'total'     => (int) $package['lessons_total'],
				'remaining' => max( 0, (int) $package['lessons_total'] - $used ),
				'low'       => (int) $package['lessons_total'] - $used <= 2,
			];
		}
		return [
			'semester' => $semester ? $semester['name'] : null,
			'makeups'  => $makeups,
			'prepaid'  => $prepaid,
		];
	}

	/**
	 * Prepaid lessons used in [from, to]: taught lessons plus absences that are paid (forfeited).
	 *
	 * @param int    $student_id Student.
	 * @param string $from       Y-m-d.
	 * @param string $to         Y-m-d.
	 */
	private static function consumed( int $student_id, string $from, string $to ): int {
		$used = 0;
		foreach ( LessonRepository::processed( $from, $to, null, $student_id ) as $lesson ) {
			if ( 'payable' === self::effective_status( $lesson ) ) {
				++$used;
			}
		}
		return $used;
	}

	/**
	 * Student-caused absences of a semester in order, and the entitlement.
	 *
	 * @param int                 $student_id Student.
	 * @param array<string,mixed> $semester   Semester row.
	 * @return array{0:int[],1:int}
	 */
	private static function semester( int $student_id, array $semester ): array {
		$key = $student_id . '|' . $semester['id'];
		if ( ! isset( self::$cache[ $key ] ) ) {
			$absences = [];
			foreach ( LessonRepository::processed( $semester['date_from'], $semester['date_to'], null, $student_id ) as $lesson ) {
				if ( 'threshold' === $lesson['payroll_rule'] && 'completed' !== $lesson['status'] ) {
					$absences[] = (int) $lesson['id'];
				}
			}
			self::$cache[ $key ] = [ $absences, ScheduleRepository::weekly_count( $student_id, $semester['date_from'], $semester['date_to'] ) ];
		}
		return self::$cache[ $key ];
	}
}
