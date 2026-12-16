<?php
/**
 * Recurring lesson date arithmetic.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Scheduling\Occurrences;
use AcademyManager\Services\Validate;
use PHPUnit\Framework\TestCase;

/**
 * Occurrences unit tests.
 */
final class OccurrencesTest extends TestCase {

	public function test_mondays_in_range(): void {
		// 2027-01-04 is a Monday.
		$this->assertSame( [ '2027-01-04', '2027-01-11', '2027-01-18' ], Occurrences::dates( 1, '2027-01-01', '2027-01-18' ) );
		$this->assertSame( [ '2027-01-10' ], Occurrences::dates( 7, '2027-01-10', '2027-01-16' ) );
		$this->assertSame( [], Occurrences::dates( 3, '2027-01-04', '2027-01-05' ) );
	}

	public function test_dst_changes_do_not_shift_dates(): void {
		// Europe switches on 2027-03-28 and 2027-10-31 (Sundays); every Monday must still appear once.
		$dates = Occurrences::dates( 1, '2027-03-01', '2027-11-30' );
		$this->assertContains( '2027-03-29', $dates );
		$this->assertContains( '2027-11-01', $dates );
		foreach ( $dates as $date ) {
			$this->assertSame( '1', gmdate( 'N', strtotime( $date . ' UTC' ) ) );
		}
		$this->assertCount( 40, $dates );
	}

	public function test_no_teaching_ranges_are_skipped_inclusively(): void {
		$closed = [ [ '2027-01-11', '2027-01-11' ], [ '2027-01-25', '2027-02-07' ] ];
		$this->assertSame( [ '2027-01-04', '2027-01-18', '2027-02-08' ], Occurrences::dates( 1, '2027-01-01', '2027-02-08', $closed ) );
	}

	public function test_minutes_and_horizon(): void {
		$this->assertSame( 45, Occurrences::minutes( '16:00:00', '16:45:00' ) );
		$this->assertSame( -15, Occurrences::minutes( '16:15:00', '16:00:00' ) );
		$this->assertSame( '2027-12-15', Occurrences::horizon_end( '2026-12-16', 12 ) );
	}

	public function test_time_validation(): void {
		$this->assertSame( '16:00:00', Validate::time( '16:00' ) );
		$this->assertSame( '07:05:30', Validate::time( '07:05:30' ) );
		$this->assertNull( Validate::time( '24:00' ) );
		$this->assertNull( Validate::time( '7:00' ) );
		$this->assertNull( Validate::time( 1600 ) );
	}
}
