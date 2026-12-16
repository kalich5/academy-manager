<?php
/**
 * Shared single-table access by id.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

use AcademyManager\Database\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.

/**
 * Base for repositories of one custom table.
 */
abstract class BaseRepository {

	/**
	 * Short table name, e.g. "students".
	 */
	abstract protected static function name(): string;

	/**
	 * Whether the table has an updated_at column.
	 */
	protected static function has_updated_at(): bool {
		return true;
	}

	/**
	 * Full table name.
	 */
	protected static function table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, static::name() );
	}

	/**
	 * Row by id.
	 *
	 * @param int $id Row id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = static::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ), ARRAY_A );
	}

	/**
	 * Inserts a row with timestamps and returns its id.
	 *
	 * @param array<string,mixed> $row Column => value.
	 */
	public static function insert_row( array $row ): int {
		global $wpdb;
		$now               = gmdate( 'Y-m-d H:i:s' );
		$row['created_at'] = $now;
		if ( static::has_updated_at() ) {
			$row['updated_at'] = $now;
		}
		$wpdb->insert( static::table(), $row );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates columns of one row.
	 *
	 * @param int                 $id      Row id.
	 * @param array<string,mixed> $columns Column => value.
	 */
	public static function update( int $id, array $columns ): void {
		global $wpdb;
		if ( static::has_updated_at() ) {
			$columns['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		}
		$wpdb->update( static::table(), $columns, [ 'id' => $id ] );
	}
}
