<?php
/**
 * Teacher accounts (not WordPress users).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

use AcademyManager\Database\Schema;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.

/**
 * Teacher table access.
 */
final class TeacherRepository {

	/**
	 * Table name.
	 */
	private static function table(): string {
		global $wpdb;
		return Schema::table( $wpdb->prefix, 'teachers' );
	}

	/**
	 * Teacher by id.
	 *
	 * @param int $id Teacher id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ), ARRAY_A );
	}

	/**
	 * Teacher by username (case-insensitive through the table collation).
	 *
	 * @param string $username Username.
	 * @return array<string,mixed>|null
	 */
	public static function find_by_username( string $username ): ?array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE username = %s", $username ), ARRAY_A );
	}

	/**
	 * Creates a teacher and returns the id.
	 *
	 * @param string $username      Username.
	 * @param string $password_hash Result of password_hash().
	 * @param string $first_name    First name.
	 * @param string $last_name     Last name.
	 * @param string $locale        Locale, e.g. cs_CZ.
	 */
	public static function insert( string $username, string $password_hash, string $first_name, string $last_name, string $locale ): int {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert(
			self::table(),
			[
				'username'      => $username,
				'password_hash' => $password_hash,
				'first_name'    => $first_name,
				'last_name'     => $last_name,
				'locale'        => $locale,
				'is_active'     => 1,
				'created_at'    => $now,
				'updated_at'    => $now,
			]
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Updates columns of one teacher.
	 *
	 * @param int                 $id      Teacher id.
	 * @param array<string,mixed> $columns Column => value.
	 */
	public static function update( int $id, array $columns ): void {
		global $wpdb;
		$columns['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		$wpdb->update( self::table(), $columns, [ 'id' => $id ] );
	}
}
