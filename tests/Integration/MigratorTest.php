<?php
/**
 * Migrations against a real WordPress test database.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Integration;

use AcademyManager\Database\Migrator;
use AcademyManager\Database\Schema;
use WP_UnitTestCase;

/**
 * Migrator integration tests. The plugin is loaded on muplugins_loaded, so boot() has already migrated.
 */
final class MigratorTest extends WP_UnitTestCase {

	public function test_all_tables_exist(): void {
		global $wpdb;
		foreach ( Schema::names() as $name ) {
			$table = Schema::table( $wpdb->prefix, $name );
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ), "Missing table $table" );
		}
	}

	public function test_version_is_stored(): void {
		$this->assertSame( Migrator::VERSION, (int) get_option( Migrator::OPTION ) );
	}

	public function test_second_migration_changes_nothing(): void {
		// A non-empty result means the schema text and the real table differ, so every upgrade would ALTER.
		$this->assertSame( [], Migrator::migrate() );
	}

	public function test_maybe_migrate_runs_when_stored_version_is_behind(): void {
		update_option( Migrator::OPTION, 0 );
		Migrator::maybe_migrate();
		$this->assertSame( Migrator::VERSION, (int) get_option( Migrator::OPTION ) );
	}

	public function test_same_schedule_occurrence_cannot_be_inserted_twice(): void {
		global $wpdb;
		$table = Schema::table( $wpdb->prefix, 'lessons' );
		$row   = [
			'schedule_id'          => 7,
			'occurrence_date'      => '2027-01-04',
			'student_id'           => 1,
			'scheduled_teacher_id' => 1,
			'actual_teacher_id'    => 1,
			'lesson_date'          => '2027-01-04',
			'start_time'           => '16:00:00',
			'end_time'             => '16:45:00',
			'status'               => 'scheduled',
			'payroll_status'       => 'pending',
			'created_at'           => '2026-12-16 10:00:00',
			'updated_at'           => '2026-12-16 10:00:00',
		];

		$this->assertSame( 1, $wpdb->insert( $table, $row ) );

		$suppress = $wpdb->suppress_errors( true );
		$moved    = array_merge( $row, [ 'lesson_date' => '2027-01-07' ] );
		$second   = $wpdb->insert( $table, $moved );
		$wpdb->suppress_errors( $suppress );

		$this->assertFalse( $second, 'A moved lesson with the same original occurrence must not be inserted again' );
	}
}
