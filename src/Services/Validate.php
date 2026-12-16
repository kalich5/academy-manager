<?php
/**
 * Small input validators shared by services. Pure PHP, unit-tested.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

/**
 * Validators return the normalized value, or null when invalid.
 */
final class Validate {

	/**
	 * Trimmed person name, 1–100 characters.
	 *
	 * @param mixed $value Input.
	 */
	public static function name( mixed $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value  = trim( $value );
		$length = mb_strlen( $value );
		return $length >= 1 && $length <= 100 ? $value : null;
	}

	/**
	 * Username: 3–60 of letters, digits, dot, dash, underscore.
	 *
	 * @param mixed $value Input.
	 */
	public static function username( mixed $value ): ?string {
		return is_string( $value ) && preg_match( '/^[A-Za-z0-9._-]{3,60}$/', $value ) ? $value : null;
	}

	/**
	 * Password: 10–200 characters (bcrypt uses the first 72 bytes).
	 *
	 * @param mixed $value Input.
	 */
	public static function password( mixed $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$length = mb_strlen( $value );
		return $length >= 10 && $length <= 200 ? $value : null;
	}

	/**
	 * Calendar date in Y-m-d that really exists (rejects 2026-02-30).
	 *
	 * @param mixed $value Input.
	 */
	public static function date( mixed $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return $date && $date->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * Optional date: null for empty input, the date when valid, false when invalid.
	 *
	 * @param mixed $value Input.
	 */
	public static function optional_date( mixed $value ): string|null|false {
		if ( null === $value || '' === $value ) {
			return null;
		}
		return self::date( $value ) ?? false;
	}

	/**
	 * Local wall-clock time "H:i" or "H:i:s", normalized to H:i:s.
	 *
	 * @param mixed $value Input.
	 */
	public static function time( mixed $value ): ?string {
		return is_string( $value ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value )
			? substr( $value . ':00', 0, 8 )
			: null;
	}

	/**
	 * Money in minor units (e.g. rappen): a whole number 0..10 000 000, as int or digit string.
	 *
	 * @param mixed $value Input.
	 */
	public static function minor( mixed $value ): ?int {
		if ( is_string( $value ) && preg_match( '/^\d{1,8}$/', $value ) ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value >= 0 && $value <= 10000000 ? $value : null;
	}

	/**
	 * Month "YYYY-MM".
	 *
	 * @param mixed $value Input.
	 */
	public static function month( mixed $value ): ?string {
		return is_string( $value ) && preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $value ) ? $value : null;
	}

	/**
	 * Whole number in [min, max], as int or digit string.
	 *
	 * @param mixed $value Input.
	 * @param int   $min   Lowest.
	 * @param int   $max   Highest.
	 */
	public static function count( mixed $value, int $min, int $max ): ?int {
		if ( is_string( $value ) && preg_match( '/^\d{1,6}$/', $value ) ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value >= $min && $value <= $max ? $value : null;
	}

	/**
	 * 400 error for input that failed validation.
	 */
	public static function invalid_input(): \WP_Error {
		return new \WP_Error( 'am_invalid_input', __( 'Some fields are missing or invalid.', 'academy-manager' ), [ 'status' => 400 ] );
	}

	/**
	 * 404 error for a missing record.
	 */
	public static function not_found(): \WP_Error {
		return new \WP_Error( 'am_not_found', __( 'The record was not found.', 'academy-manager' ), [ 'status' => 404 ] );
	}
}
