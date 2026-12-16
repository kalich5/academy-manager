<?php
/**
 * Teacher sessions. The raw token lives only in the cookie; the database stores its SHA-256 hash.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Auth;

use AcademyManager\Database\Schema;
use AcademyManager\Settings;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; sessions must never be cached.

/**
 * Session lifecycle.
 */
final class SessionManager {

	public const COOKIE = 'am_session';

	private const DAY = 86400;

	/**
	 * Seconds between last_seen_at updates, so not every request writes.
	 */
	private const TOUCH_INTERVAL = 900;

	/**
	 * Table name.
	 */
	private static function table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, 'sessions' );
	}

	/**
	 * Creates a session and returns the raw token for the cookie.
	 *
	 * @param int    $teacher_id Teacher id.
	 * @param string $user_agent Browser user agent (informational).
	 * @param int    $now        Unix time.
	 */
	public static function create( int $teacher_id, string $user_agent, int $now ): string {
		global $wpdb;
		$token = bin2hex( random_bytes( 32 ) );
		$wpdb->insert(
			self::table(),
			[
				'teacher_id'   => $teacher_id,
				'token_hash'   => self::hash( $token ),
				'created_at'   => gmdate( 'Y-m-d H:i:s', $now ),
				'last_seen_at' => gmdate( 'Y-m-d H:i:s', $now ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', self::expiry( $now, $now, Settings::get( 'session_days' ), Settings::get( 'session_max_days' ) ) ),
				'user_agent'   => substr( $user_agent, 0, 255 ),
			]
		);
		return $token;
	}

	/**
	 * Valid session + its active teacher, or null. Extends a sliding session at most every 15 minutes.
	 *
	 * @param string $token Raw token from the cookie.
	 * @param int    $now   Unix time.
	 * @return array{session: array<string,mixed>, teacher: array<string,mixed>}|null
	 */
	public static function find_valid( string $token, int $now ): ?array {
		global $wpdb;
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			return null;
		}
		$sessions = self::table();
		$teachers = Schema::table( $wpdb->prefix, 'teachers' );
		$row      = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.
				"SELECT s.*, t.is_active AS teacher_active FROM $sessions s JOIN $teachers t ON t.id = s.teacher_id WHERE s.token_hash = %s",
				self::hash( $token )
			),
			ARRAY_A
		);
		if ( ! $row || null !== $row['revoked_at'] || ! (int) $row['teacher_active'] || self::to_time( $row['expires_at'] ) <= $now ) {
			return null;
		}

		if ( $now - self::to_time( $row['last_seen_at'] ) >= self::TOUCH_INTERVAL ) {
			$expires = self::expiry( self::to_time( $row['created_at'] ), $now, Settings::get( 'session_days' ), Settings::get( 'session_max_days' ) );
			$wpdb->update(
				$sessions,
				[
					'last_seen_at' => gmdate( 'Y-m-d H:i:s', $now ),
					'expires_at'   => gmdate( 'Y-m-d H:i:s', $expires ),
				],
				[ 'id' => $row['id'] ]
			);
		}

		$teacher = $wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
			$wpdb->prepare( "SELECT * FROM $teachers WHERE id = %d", $row['teacher_id'] ),
			ARRAY_A
		);
		return [
			'session' => $row,
			'teacher' => $teacher,
		];
	}

	/**
	 * Revokes one session.
	 *
	 * @param string $token Raw token.
	 */
	public static function revoke( string $token ): void {
		global $wpdb;
		$wpdb->update( self::table(), [ 'revoked_at' => gmdate( 'Y-m-d H:i:s' ) ], [ 'token_hash' => self::hash( $token ) ] );
	}

	/**
	 * Revokes all sessions of a teacher (deactivation, password reset), optionally keeping one.
	 *
	 * @param int    $teacher_id   Teacher id.
	 * @param string $except_token Raw token of a session to keep (the teacher's own after a password change).
	 */
	public static function revoke_all( int $teacher_id, string $except_token = '' ): void {
		global $wpdb;
		$table = self::table();
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
				"UPDATE $table SET revoked_at = %s WHERE teacher_id = %d AND revoked_at IS NULL AND token_hash <> %s",
				gmdate( 'Y-m-d H:i:s' ),
				$teacher_id,
				'' === $except_token ? '' : self::hash( $except_token )
			)
		);
	}

	/**
	 * CSRF token bound to the session token. Recomputable from the cookie, so nothing extra is stored.
	 *
	 * @param string $token Raw session token.
	 */
	public static function csrf_token( string $token ): string {
		return hash_hmac( 'sha256', 'csrf|' . $token, wp_salt( 'nonce' ) );
	}

	/**
	 * New expiry for a sliding session: now + lifetime, never past created + maximum.
	 *
	 * @param int $created  Session creation (Unix time).
	 * @param int $now      Unix time.
	 * @param int $days     Sliding lifetime in days.
	 * @param int $max_days Absolute maximum in days.
	 */
	public static function expiry( int $created, int $now, int $days, int $max_days ): int {
		return min( $now + $days * self::DAY, $created + $max_days * self::DAY );
	}

	/**
	 * Hash stored in the database.
	 *
	 * @param string $token Raw token.
	 */
	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * UTC DATETIME string to Unix time.
	 *
	 * @param string $datetime Y-m-d H:i:s in UTC.
	 */
	private static function to_time( string $datetime ): int {
		return (int) strtotime( $datetime . ' UTC' );
	}
}
