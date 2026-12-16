<?php
/**
 * Teacher accounts (not WordPress users).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Repositories;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- custom tables; nothing to cache at this scale.

/**
 * Teacher table access.
 */
final class TeacherRepository extends BaseRepository {

	/**
	 * Short table name.
	 */
	protected static function name(): string {
		return 'teachers';
	}

	/**
	 * Full table name (for joins).
	 */
	public static function table_name(): string {
		return self::table();
	}

	/**
	 * All teachers, active first, by name.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all(): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from code.
		return $wpdb->get_results( "SELECT * FROM $table ORDER BY is_active DESC, last_name, first_name", ARRAY_A );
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
	 * Creates an active teacher and returns the id.
	 *
	 * @param string $username      Username.
	 * @param string $password_hash Result of password_hash().
	 * @param string $first_name    First name.
	 * @param string $last_name     Last name.
	 * @param string $locale        Locale, e.g. cs_CZ.
	 */
	public static function insert( string $username, string $password_hash, string $first_name, string $last_name, string $locale ): int {
		return self::insert_row(
			[
				'username'      => $username,
				'password_hash' => $password_hash,
				'first_name'    => $first_name,
				'last_name'     => $last_name,
				'locale'        => $locale,
				'is_active'     => 1,
			]
		);
	}
}
