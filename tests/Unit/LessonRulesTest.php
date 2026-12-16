<?php
/**
 * Lesson state rules.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Lessons\Rules;
use PHPUnit\Framework\TestCase;

/**
 * Rules unit tests.
 */
final class LessonRulesTest extends TestCase {

	public function test_payroll_status_follows_status_and_reason_rule(): void {
		$this->assertSame( 'payable', Rules::payroll_status( 'completed', null ) );
		$this->assertSame( 'pending', Rules::payroll_status( 'scheduled', 'payable' ) );
		$this->assertSame( 'non_payable', Rules::payroll_status( 'not_attended', 'non_payable' ) );
		$this->assertSame( 'payable', Rules::payroll_status( 'cancelled', 'payable' ) );
		$this->assertSame( 'pending', Rules::payroll_status( 'not_attended', 'threshold' ), 'decided by payroll with the makeup limit' );
	}

	public function test_has_started_uses_local_wall_clock(): void {
		$this->assertFalse( Rules::has_started( '2027-01-04', '16:00:00', '2027-01-04 15:59:59' ) );
		$this->assertTrue( Rules::has_started( '2027-01-04', '16:00:00', '2027-01-04 16:00:00' ) );
		$this->assertTrue( Rules::has_started( '2027-01-04', '16:00:00', '2027-01-05 08:00:00' ) );
	}

	public function test_note(): void {
		$this->assertSame( 'Scales, homework p. 12', Rules::note( "  Scales, homework p. 12\n" ) );
		$this->assertSame( '', Rules::note( '   ' ) );
		$this->assertNull( Rules::note( str_repeat( 'x', 2001 ) ) );
		$this->assertNull( Rules::note( [ 'x' ] ) );
	}
}
