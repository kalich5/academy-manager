<?php
/**
 * Failed-login counter per key (username or IP), stored in a table because object caches may evict.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Auth;

use AcademyManager\Database\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom table; must not be cached.

/**
 * Login rate limiting.
 */
final class RateLimiter {

	/**
	 * Stored key for a kind + value; raw usernames and IPs are not stored.
	 *
	 * @param string $kind  user|ip.
	 * @param string $value Username or IP.
	 */
	public static function key( string $kind, string $value ): string {
		return hash( 'sha256', $kind . '|' . $value );
	}

	/**
	 * Whether the key is locked now.
	 *
	 * @param string $key Key from key().
	 * @param int    $now Unix time.
	 */
	public static function is_locked( string $key, int $now ): bool {
		$row = self::row( $key );
		return null !== $row && null !== $row['locked_until'] && self::to_time( $row['locked_until'] ) > $now;
	}

	/**
	 * Counts a failure; returns true when the key is locked after it.
	 *
	 * @param string $key            Key from key().
	 * @param int    $max_failures   Failures allowed per window.
	 * @param int    $window_seconds Window and lock length.
	 * @param int    $now            Unix time.
	 */
	public static function record_failure( string $key, int $max_failures, int $window_seconds, int $now ): bool {
		global $wpdb;
		$row      = self::row( $key );
		$previous = $row ? [
			'failures'          => (int) $row['failures'],
			'window_started_at' => self::to_time( $row['window_started_at'] ),
		] : null;
		$state    = self::next_state( $previous, $max_failures, $window_seconds, $now );
		$columns  = [
			'failures'          => $state['failures'],
			'window_started_at' => gmdate( 'Y-m-d H:i:s', $state['window_started_at'] ),
			'locked_until'      => null === $state['locked_until'] ? null : gmdate( 'Y-m-d H:i:s', $state['locked_until'] ),
		];
		$table    = Schema::table( $wpdb->prefix, 'login_attempts' );
		if ( $row ) {
			$wpdb->update( $table, $columns, [ 'key_hash' => $key ] );
		} else {
			$wpdb->insert( $table, [ 'key_hash' => $key ] + $columns );
		}
		return null !== $state['locked_until'];
	}

	/**
	 * Clears the counter after a successful login.
	 *
	 * @param string $key Key from key().
	 */
	public static function reset( string $key ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( $wpdb->prefix, 'login_attempts' ), [ 'key_hash' => $key ] );
	}

	/**
	 * Counter state after one more failure. A failure outside the window starts a new window.
	 *
	 * @param array{failures:int, window_started_at:int}|null $previous       Current state or null.
	 * @param int                                             $max_failures   Failures allowed per window.
	 * @param int                                             $window_seconds Window and lock length.
	 * @param int                                             $now            Unix time.
	 * @return array{failures:int, window_started_at:int, locked_until:int|null}
	 */
	public static function next_state( ?array $previous, int $max_failures, int $window_seconds, int $now ): array {
		if ( null === $previous || $now - $previous['window_started_at'] >= $window_seconds ) {
			$failures = 1;
			$started  = $now;
		} else {
			$failures = $previous['failures'] + 1;
			$started  = $previous['window_started_at'];
		}
		return [
			'failures'          => $failures,
			'window_started_at' => $started,
			'locked_until'      => $failures >= $max_failures ? $now + $window_seconds : null,
		];
	}

	/**
	 * Stored row for a key.
	 *
	 * @param string $key Key from key().
	 * @return array<string,mixed>|null
	 */
	private static function row( string $key ): ?array {
		global $wpdb;
		$table = Schema::table( $wpdb->prefix, 'login_attempts' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE key_hash = %s", $key ), ARRAY_A );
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
