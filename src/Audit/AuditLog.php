<?php
/**
 * Append-only audit log.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Audit;

use AcademyManager\Database\Schema;

/**
 * Audit log writer. Never pass passwords, raw tokens or session ids in $metadata.
 */
final class AuditLog {

	/**
	 * Records one action.
	 *
	 * @param string              $actor_type  admin|teacher|system.
	 * @param int|null            $actor_id    WP user id (admin) or teacher id.
	 * @param string              $action      e.g. login_locked.
	 * @param string              $entity_type e.g. teacher.
	 * @param int|null            $entity_id   Entity id.
	 * @param array<string,mixed> $metadata    Structured details.
	 */
	public static function record( string $actor_type, ?int $actor_id, string $action, string $entity_type, ?int $entity_id = null, array $metadata = [] ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table, append-only.
		$wpdb->insert(
			Schema::table( $wpdb->prefix, 'audit_log' ),
			[
				'actor_type'  => $actor_type,
				'actor_id'    => $actor_id,
				'action'      => $action,
				'entity_type' => $entity_type,
				'entity_id'   => $entity_id,
				'metadata'    => $metadata ? wp_json_encode( $metadata ) : null,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			]
		);
	}

	/**
	 * Newest entries, optionally for one entity or action; 50 per page.
	 *
	 * @param string|null $entity_type Entity type.
	 * @param int|null    $entity_id   Entity id.
	 * @param string|null $action      Action.
	 * @param int         $page        1-based page.
	 * @return array<int,array<string,mixed>>
	 */
	public static function search( ?string $entity_type, ?int $entity_id, ?string $action, int $page = 1 ): array {
		global $wpdb;
		$table = Schema::table( $wpdb->prefix, 'audit_log' );
		$where = '1 = 1';
		if ( $entity_type ) {
			$where .= $wpdb->prepare( ' AND entity_type = %s', $entity_type );
		}
		if ( $entity_id ) {
			$where .= $wpdb->prepare( ' AND entity_id = %d', $entity_id );
		}
		if ( $action ) {
			$where .= $wpdb->prepare( ' AND action = %s', $action );
		}
		$offset = 50 * ( max( 1, $page ) - 1 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- table name from code, conditions prepared above.
		$rows = $wpdb->get_results( "SELECT * FROM $table WHERE $where ORDER BY id DESC LIMIT 50 OFFSET $offset", ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['metadata'] = $row['metadata'] ? json_decode( $row['metadata'], true ) : null;
		}
		return $rows;
	}
}
