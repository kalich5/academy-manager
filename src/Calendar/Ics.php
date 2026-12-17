<?php
/**
 * RFC 5545 text helpers (no WordPress, unit tested).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Calendar;

/**
 * Builds VCALENDAR text.
 */
final class Ics {

	/**
	 * Escapes a TEXT value: backslash, semicolon, comma, newline.
	 *
	 * @param string $text Raw text.
	 */
	public static function escape( string $text ): string {
		return str_replace( [ '\\', ';', ',', "\r\n", "\n", "\r" ], [ '\\\\', '\\;', '\\,', '\\n', '\\n', '\\n' ], $text );
	}

	/**
	 * Folds a content line at 75 octets without splitting a UTF-8 character; continuation lines start with a space.
	 *
	 * @param string $line One content line.
	 */
	public static function fold( string $line ): string {
		$out   = '';
		$limit = 75;
		$size  = strlen( $line );
		while ( $size > $limit ) {
			$cut = $limit;
			// Step back over UTF-8 continuation bytes (10xxxxxx).
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				--$cut;
			}
			$out  .= substr( $line, 0, $cut ) . "\r\n ";
			$line  = substr( $line, $cut );
			$size -= $cut;
			$limit = 74;
		}
		return $out . $line;
	}

	/**
	 * Local wall-clock date + time to an iCalendar UTC timestamp (DST-safe: converted per date).
	 *
	 * @param string        $date Y-m-d.
	 * @param string        $time H:i[:s].
	 * @param \DateTimeZone $zone Site timezone.
	 */
	public static function utc( string $date, string $time, \DateTimeZone $zone ): string {
		$local = new \DateTimeImmutable( "$date $time", $zone );
		return $local->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/**
	 * Whole calendar.
	 *
	 * @param string                          $name   Calendar name.
	 * @param array<int,array<string,string>> $events Each: uid, sequence, start, end (UTC stamps), summary, status, description (optional).
	 * @param string                          $stamp  DTSTAMP (UTC).
	 */
	public static function calendar( string $name, array $events, string $stamp ): string {
		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Academy Manager//Teacher calendar//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'X-WR-CALNAME:' . self::escape( $name ),
			'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
			'X-PUBLISHED-TTL:PT1H',
		];
		foreach ( $events as $event ) {
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . $event['uid'];
			$lines[] = 'SEQUENCE:' . (int) $event['sequence'];
			$lines[] = 'DTSTAMP:' . $stamp;
			$lines[] = 'DTSTART:' . $event['start'];
			$lines[] = 'DTEND:' . $event['end'];
			$lines[] = 'SUMMARY:' . self::escape( $event['summary'] );
			if ( ! empty( $event['description'] ) ) {
				$lines[] = 'DESCRIPTION:' . self::escape( $event['description'] );
			}
			$lines[] = 'STATUS:' . $event['status'];
			$lines[] = 'TRANSP:OPAQUE';
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( [ self::class, 'fold' ], $lines ) ) . "\r\n";
	}
}
