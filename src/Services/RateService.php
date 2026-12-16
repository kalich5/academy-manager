<?php
/**
 * Teacher rates: a new rate applies from a chosen date; closed months keep their snapshot.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\RateRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Settings;
use WP_Error;

/**
 * Create rates (history is never edited, a change is a new row).
 */
final class RateService {

	public const PRICES = [ 'price_30_minor', 'price_45_minor', 'price_60_minor', 'price_trial_minor' ];

	/**
	 * Adds a rate valid from a date.
	 *
	 * @param int                 $teacher_id Teacher.
	 * @param array<string,mixed> $data       price_30_minor, price_45_minor, price_60_minor, price_trial_minor (minor units), valid_from, note.
	 * @param int                 $admin_id   Acting WP user.
	 */
	public static function create( int $teacher_id, array $data, int $admin_id ): int|WP_Error {
		if ( ! TeacherRepository::find( $teacher_id ) ) {
			return Validate::not_found();
		}
		$row = [
			'teacher_id' => $teacher_id,
			'valid_from' => Validate::date( $data['valid_from'] ?? null ),
			'currency'   => Settings::get( 'currency' ),
			'note'       => isset( $data['note'] ) ? sanitize_textarea_field( (string) $data['note'] ) : null,
		];
		foreach ( self::PRICES as $key ) {
			$row[ $key ] = Validate::minor( $data[ $key ] ?? null );
		}
		if ( in_array( null, array_intersect_key( $row, array_flip( [ 'valid_from', ...self::PRICES ] ) ), true ) ) {
			return Validate::invalid_input();
		}
		$old = RateRepository::valid_on( $teacher_id, $row['valid_from'] );
		$id  = RateRepository::insert_row( $row );
		AuditLog::record(
			'admin',
			$admin_id,
			'rate_created',
			'teacher',
			$teacher_id,
			[
				'old' => $old ? array_intersect_key( $old, array_flip( [ 'valid_from', ...self::PRICES ] ) ) : null,
				'new' => $row,
			]
		);
		return $id;
	}
}
