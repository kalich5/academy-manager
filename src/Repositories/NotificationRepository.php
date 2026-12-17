<?php
/**
 * In-app notifications for teachers and admins (recipient_type teacher | admin; admin id 0 = all admins).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from code.

/**
 * notifications access.
 */
final class NotificationRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'notifications';
	}

	/**
	 * Notifications have only created_at.
	 */
	protected static function has_updated_at(): bool {
		return false;
	}

	/**
	 * Newest notifications of a recipient.
	 *
	 * @param string $type  teacher | admin.
	 * @param int    $id    Recipient id.
	 * @param int    $limit Max rows.
	 * @return array<int,array<string,mixed>>
	 */
	public static function for_recipient( string $type, int $id, int $limit = 50 ): array {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM $table WHERE recipient_type = %s AND recipient_id = %d ORDER BY id DESC LIMIT %d", $type, $id, $limit ),
			ARRAY_A
		);
	}

	/**
	 * Unread count of a recipient.
	 *
	 * @param string $type teacher | admin.
	 * @param int    $id   Recipient id.
	 */
	public static function unread( string $type, int $id ): int {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE recipient_type = %s AND recipient_id = %d AND read_at IS NULL", $type, $id ) );
	}

	/**
	 * Marks one (id > 0) or all notifications of a recipient read. Never touches another recipient's rows.
	 *
	 * @param string $type teacher | admin.
	 * @param int    $id   Recipient id.
	 * @param int    $only Notification id, 0 = all.
	 * @return int Rows changed.
	 */
	public static function mark_read( string $type, int $id, int $only = 0 ): int {
		global $wpdb;
		$table = self::table();
		$sql   = $wpdb->prepare( "UPDATE $table SET read_at = %s WHERE recipient_type = %s AND recipient_id = %d AND read_at IS NULL", gmdate( 'Y-m-d H:i:s' ), $type, $id );
		if ( $only ) {
			$sql .= $wpdb->prepare( ' AND id = %d', $only );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		return (int) $wpdb->query( $sql );
	}
}
