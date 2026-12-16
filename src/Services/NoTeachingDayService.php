<?php
/**
 * Holidays, school vacations and closures, entered by the admin (open question Q9: manual entry first).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\NoTeachingDayRepository;
use AcademyManager\Settings;
use WP_Error;

/**
 * No teaching on these days: no lesson is generated, and untouched future lessons are removed.
 */
final class NoTeachingDayService {

	public const KINDS = [ 'public_holiday', 'school_vacation', 'closure' ];

	/**
	 * Adds a range for the configured region.
	 *
	 * @param array<string,mixed> $data     name, kind, date_from, date_to (optional = one day), school_year (optional "2026/2027").
	 * @param int                 $admin_id Acting WP user.
	 * @param string              $today    Y-m-d in the site timezone.
	 */
	public static function create( array $data, int $admin_id, string $today ): int|WP_Error {
		$name = Validate::name( $data['name'] ?? null );
		$kind = $data['kind'] ?? null;
		$from = Validate::date( $data['date_from'] ?? null );
		$to   = Validate::optional_date( $data['date_to'] ?? null );
		$year = $data['school_year'] ?? null;
		$to   = null === $to ? $from : $to;
		if ( ! $name || ! in_array( $kind, self::KINDS, true ) || ! $from || ! $to || $to < $from
			|| ( null !== $year && '' !== $year && ! ( is_string( $year ) && preg_match( '/^\d{4}\/\d{4}$/', $year ) ) ) ) {
			return Validate::invalid_input();
		}

		$id      = NoTeachingDayRepository::insert_row(
			[
				'region_code' => Settings::get( 'region_code' ),
				'kind'        => $kind,
				'name'        => $name,
				'date_from'   => $from,
				'date_to'     => $to,
				'school_year' => $year ? $year : null,
				'source'      => 'manual',
			]
		);
		$removed = $to >= $today ? LessonRepository::delete_untouched( max( $today, $from ), $to ) : 0;
		AuditLog::record(
			'admin',
			$admin_id,
			'no_teaching_day_created',
			'no_teaching_day',
			$id,
			[
				'kind'            => $kind,
				'name'            => $name,
				'date_from'       => $from,
				'date_to'         => $to,
				'lessons_removed' => $removed,
			]
		);
		return $id;
	}

	/**
	 * Removes a range. The next generation run fills in the lessons.
	 *
	 * @param int $id       Row id.
	 * @param int $admin_id Acting WP user.
	 */
	public static function delete( int $id, int $admin_id ): true|WP_Error {
		$row = NoTeachingDayRepository::find( $id );
		if ( ! $row ) {
			return Validate::not_found();
		}
		NoTeachingDayRepository::delete( $id );
		AuditLog::record( 'admin', $admin_id, 'no_teaching_day_deleted', 'no_teaching_day', $id, $row );
		return true;
	}
}
