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
}
