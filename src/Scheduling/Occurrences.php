<?php
/**
 * Date and time arithmetic for recurring lessons. Pure PHP (no WordPress), unit-tested.
 *
 * Works on local dates and local wall-clock times only, so DST never shifts a lesson.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Scheduling;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Occurrence helpers.
 */
final class Occurrences {

	/**
	 * Allowed lesson lengths in minutes (UX handoff decision 7).
	 */
	public const LENGTHS = [ 30, 45, 60 ];

	/**
	 * Dates in [from, to] falling on the ISO weekday, minus no-teaching ranges.
	 *
	 * @param int                                 $weekday 1 = Monday … 7 = Sunday.
	 * @param string                              $from    Y-m-d.
	 * @param string                              $to      Y-m-d (inclusive).
	 * @param array<int,array{0:string,1:string}> $closed  Inclusive [from, to] no-teaching ranges.
	 * @return string[] Y-m-d dates.
	 */
	public static function dates( int $weekday, string $from, string $to, array $closed = [] ): array {
		// UTC midnight arithmetic: days are always 24 h, so +7 days never drifts.
		$utc   = new DateTimeZone( 'UTC' );
		$day   = new DateTimeImmutable( $from, $utc );
		$end   = new DateTimeImmutable( $to, $utc );
		$shift = ( $weekday - (int) $day->format( 'N' ) + 7 ) % 7;
		$dates = [];
		for ( $day = $day->modify( "+{$shift} days" ); $day <= $end; $day = $day->modify( '+7 days' ) ) {
			$date = $day->format( 'Y-m-d' );
			if ( ! self::is_closed( $date, $closed ) ) {
				$dates[] = $date;
			}
		}
		return $dates;
	}

	/**
	 * Whether a date lies in any inclusive range.
	 *
	 * @param string                              $date   Y-m-d.
	 * @param array<int,array{0:string,1:string}> $closed Ranges.
	 */
	public static function is_closed( string $date, array $closed ): bool {
		foreach ( $closed as [ $from, $to ] ) {
			if ( $date >= $from && $date <= $to ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Minutes between two H:i:s times on the same day (negative when end is earlier).
	 *
	 * @param string $start H:i:s.
	 * @param string $end   H:i:s.
	 */
	public static function minutes( string $start, string $end ): int {
		return intdiv( strtotime( "1970-01-01 $end UTC" ) - strtotime( "1970-01-01 $start UTC" ), 60 );
	}

	/**
	 * Last day of the generation horizon: today + months − 1 day.
	 *
	 * @param string $today  Y-m-d.
	 * @param int    $months Horizon in months.
	 */
	public static function horizon_end( string $today, int $months ): string {
		return ( new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) ) )->modify( "+{$months} months -1 day" )->format( 'Y-m-d' );
	}
}
