<?php
/**
 * Calendar feed tokens (only hashes for lookup; see CalendarFeedService).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * calendar_feeds access.
 */
final class CalendarFeedRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'calendar_feeds';
	}

	/**
	 * Feeds have only created_at.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * Active feed of a teacher.
	 *
	 * @param int $teacher_id Teacher.
	 * @return array<string,mixed>|null
	 */
	public static function active_for( int $teacher_id ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE teacher_id = %d AND is_active = 1 ORDER BY id DESC LIMIT 1", $teacher_id ), ARRAY_A );
	}

	/**
	 * Active feed by token hash.
	 *
	 * @param string $hash SHA-256 hex.
	 * @return array<string,mixed>|null
	 */
	public static function by_hash( string $hash ): ?array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE token_hash = %s AND is_active = 1", $hash ), ARRAY_A );
	}

	/**
	 * Revokes every active feed of a teacher.
	 *
	 * @param int $teacher_id Teacher.
	 */
	public static function revoke_all( int $teacher_id ): void {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "UPDATE $table SET is_active = 0, revoked_at = %s WHERE teacher_id = %d AND is_active = 1", gmdate( 'Y-m-d H:i:s' ), $teacher_id ) );
	}

	/**
	 * Records use, at most once an hour (calendar clients poll often).
	 *
	 * @param array<string,mixed> $feed Feed row.
	 */
	public static function touch( array $feed ): void {
		if ( empty( $feed['last_used_at'] ) || strtotime( $feed['last_used_at'] . ' UTC' ) < time() - HOUR_IN_SECONDS ) {
			self::update( (int) $feed['id'], [ 'last_used_at' => gmdate( 'Y-m-d H:i:s' ) ] );
		}
	}
}
