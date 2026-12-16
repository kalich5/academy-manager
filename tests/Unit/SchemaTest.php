<?php
/**
 * Schema format checks that catch dbDelta pitfalls without a database.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Unit;

use AcademyManager\Database\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Schema unit tests.
 */
final class SchemaTest extends TestCase {

	/**
	 * Statements for a test prefix.
	 *
	 * @return string[]
	 */
	private function statements(): array {
		return Schema::create_statements( 'wptest_', 'DEFAULT CHARACTER SET utf8mb4' );
	}

	public function test_one_statement_per_table_with_prefix(): void {
		$statements = $this->statements();
		$this->assertCount( count( Schema::names() ), $statements );
		foreach ( Schema::names() as $i => $name ) {
			$this->assertStringStartsWith( "CREATE TABLE wptest_am_{$name} (\n", $statements[ $i ] );
		}
	}

	public function test_statements_follow_dbdelta_format(): void {
		foreach ( $this->statements() as $sql ) {
			$this->assertStringContainsString( 'PRIMARY KEY  (id)', $sql, 'dbDelta needs two spaces after PRIMARY KEY' );
			$this->assertDoesNotMatchRegularExpression( '/\bINDEX\b/', $sql, 'dbDelta needs KEY, not INDEX' );
			$this->assertStringEndsWith( ') DEFAULT CHARACTER SET utf8mb4;', $sql );

			$lines = explode( "\n", $sql );
			$body  = array_slice( $lines, 1, -1 );
			foreach ( array_slice( $body, 0, -1 ) as $line ) {
				$this->assertStringEndsWith( ',', $line, "Missing comma in: $line" );
			}
			$this->assertStringEndsNotWith( ',', end( $body ) );
		}
	}

	public function test_lessons_are_unique_per_schedule_occurrence(): void {
		$lessons = $this->statements()[ array_search( 'lessons', Schema::names(), true ) ];
		$this->assertStringContainsString( 'UNIQUE KEY schedule_occurrence (schedule_id,occurrence_date)', $lessons );
		$this->assertStringContainsString( 'scheduled_teacher_id bigint(20) unsigned NOT NULL', $lessons );
		$this->assertStringContainsString( 'actual_teacher_id bigint(20) unsigned NOT NULL', $lessons );
	}

	public function test_secrets_are_stored_only_as_hashes(): void {
		$sql = implode( "\n", $this->statements() );
		$this->assertDoesNotMatchRegularExpression( '/^(password|token|session_token) /m', $sql );
		$this->assertStringContainsString( 'password_hash varchar(255)', $sql );
	}
}
