<?php
/**
 * RFC 5545 helpers.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Calendar\Ics;
use AcademyManager\Payroll\Xlsx;
use PHPUnit\Framework\TestCase;

/**
 * Escaping, folding, DST-safe UTC times.
 */
final class IcsTest extends TestCase {

	public function test_escape(): void {
		$this->assertSame( 'a\\, b\\; c\\\\ d\\ne', Ics::escape( "a, b; c\\ d\ne" ) );
	}

	public function test_fold_keeps_utf8_characters_whole(): void {
		$line   = 'SUMMARY:' . str_repeat( 'ž', 60 );
		$folded = Ics::fold( $line );
		foreach ( explode( "\r\n", $folded ) as $part ) {
			$this->assertLessThanOrEqual( 75, strlen( $part ) );
			$this->assertTrue( mb_check_encoding( ltrim( $part, ' ' ), 'UTF-8' ) );
		}
		$this->assertSame( $line, str_replace( "\r\n ", '', $folded ) );
	}

	public function test_local_time_stays_local_across_dst(): void {
		$zurich = new \DateTimeZone( 'Europe/Zurich' );
		$this->assertSame( '20260325T150000Z', Ics::utc( '2026-03-25', '16:00', $zurich ), 'winter: UTC+1' );
		$this->assertSame( '20260401T140000Z', Ics::utc( '2026-04-01', '16:00', $zurich ), 'summer: UTC+2' );
	}

	public function test_calendar_has_crlf_and_events(): void {
		$ics = Ics::calendar(
			'Lessons',
			[
				[
					'uid'      => 'lesson-1@example.org',
					'sequence' => '2',
					'start'    => '20260401T140000Z',
					'end'      => '20260401T144500Z',
					'summary'  => 'Emma K.',
					'status'   => 'CANCELLED',
				],
			],
			'20260101T000000Z'
		);
		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $ics );
		$this->assertStringContainsString( "UID:lesson-1@example.org\r\nSEQUENCE:2\r\n", $ics );
		$this->assertStringContainsString( "STATUS:CANCELLED\r\n", $ics );
		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $ics );
	}

	public function test_xlsx_columns(): void {
		$this->assertSame( [ 'A', 'Z', 'AA', 'AZ', 'BA' ], array_map( [ Xlsx::class, 'column' ], [ 0, 25, 26, 51, 52 ] ) );
	}
}
