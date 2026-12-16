<?php
/**
 * Teacher login against the WordPress test database.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Tests\Integration;

use AcademyManager\Auth\LoginService;
use AcademyManager\Auth\SessionManager;
use AcademyManager\Database\Schema;
use AcademyManager\Repositories\TeacherRepository;
use WP_Error;
use WP_UnitTestCase;

/**
 * LoginService integration tests.
 */
final class LoginTest extends WP_UnitTestCase {

	private const PASSWORD = 'correct horse battery';

	private int $teacher_id;

	public function set_up(): void {
		parent::set_up();
		$this->teacher_id = TeacherRepository::insert( 'anna', password_hash( self::PASSWORD, PASSWORD_DEFAULT ), 'Anna', 'Nováková', 'cs_CZ' );
	}

	/**
	 * Login shortcut.
	 *
	 * @param string $username Username.
	 * @param string $password Password.
	 * @param int    $now      Unix time.
	 * @param string $ip       Client IP.
	 */
	private function login( string $username, string $password, int $now, string $ip = '10.0.0.1' ): array|WP_Error {
		return LoginService::login( $username, $password, $ip, 'phpunit', $now );
	}

	public function test_valid_login_creates_a_session_storing_only_the_token_hash(): void {
		global $wpdb;
		$result = $this->login( 'anna', self::PASSWORD, time() );

		$this->assertIsArray( $result );
		$this->assertSame( $this->teacher_id, (int) $result['teacher']['id'] );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', $result['token'] );

		$table = Schema::table( $wpdb->prefix, 'sessions' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( "SELECT * FROM $table", ARRAY_A );
		$this->assertSame( SessionManager::hash( $result['token'] ), $row['token_hash'] );
		$this->assertStringNotContainsString( $result['token'], implode( '|', array_map( 'strval', $row ) ) );
	}

	public function test_username_is_case_insensitive(): void {
		$this->assertIsArray( $this->login( 'ANNA', self::PASSWORD, time() ) );
	}

	public function test_wrong_password_unknown_user_and_inactive_account_look_identical(): void {
		$wrong   = $this->login( 'anna', 'nope', time() );
		$unknown = $this->login( 'nobody', self::PASSWORD, time() );
		TeacherRepository::update( $this->teacher_id, [ 'is_active' => 0 ] );
		$inactive = $this->login( 'anna', self::PASSWORD, time() );

		foreach ( [ $wrong, $unknown, $inactive ] as $error ) {
			$this->assertInstanceOf( WP_Error::class, $error );
			$this->assertSame( 'am_invalid_login', $error->get_error_code() );
			$this->assertSame( $wrong->get_error_message(), $error->get_error_message() );
			$this->assertSame( 401, $error->get_error_data()['status'] );
		}
	}

	public function test_username_is_locked_after_five_failures_even_with_the_right_password(): void {
		$now = time();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->login( 'anna', 'nope', $now, "10.0.1.$i" );
		}
		$locked = $this->login( 'anna', self::PASSWORD, $now, '10.0.2.1' );
		$this->assertInstanceOf( WP_Error::class, $locked );
		$this->assertSame( 'am_login_locked', $locked->get_error_code() );
		$this->assertSame( 429, $locked->get_error_data()['status'] );
	}

	public function test_lock_ends_after_the_window(): void {
		$now = time();
		for ( $i = 0; $i < 5; $i++ ) {
			$this->login( 'anna', 'nope', $now );
		}
		$this->assertIsArray( $this->login( 'anna', self::PASSWORD, $now + 15 * MINUTE_IN_SECONDS + 1 ) );
	}

	public function test_ip_is_locked_after_twenty_failures_across_usernames(): void {
		$now = time();
		for ( $i = 0; $i < 20; $i++ ) {
			$this->login( "user$i", 'nope', $now, '10.9.9.9' );
		}
		$this->assertSame( 'am_login_locked', $this->login( 'anna', self::PASSWORD, $now, '10.9.9.9' )->get_error_code() );
		$this->assertIsArray( $this->login( 'anna', self::PASSWORD, $now, '10.9.9.10' ) );
	}

	public function test_successful_login_resets_the_username_counter(): void {
		$now = time();
		for ( $i = 0; $i < 4; $i++ ) {
			$this->login( 'anna', 'nope', $now );
		}
		$this->assertIsArray( $this->login( 'anna', self::PASSWORD, $now ) );
		for ( $i = 0; $i < 4; $i++ ) {
			$this->login( 'anna', 'nope', $now );
		}
		$this->assertIsArray( $this->login( 'anna', self::PASSWORD, $now ) );
	}

	public function test_lockout_is_audited_without_the_password(): void {
		global $wpdb;
		for ( $i = 0; $i < 5; $i++ ) {
			$this->login( 'anna', 'secret-guess', time() );
		}
		$table = Schema::table( $wpdb->prefix, 'audit_log' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT * FROM $table WHERE action = 'login_locked'", ARRAY_A );
		$this->assertCount( 1, $rows );
		$this->assertStringNotContainsString( 'secret-guess', implode( '|', array_map( 'strval', $rows[0] ) ) );
	}
}
