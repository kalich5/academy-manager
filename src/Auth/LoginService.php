<?php
/**
 * Teacher login: rate limit, password check, session creation. Errors never reveal whether a username exists.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Auth;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Settings;
use WP_Error;

/**
 * Login use case.
 */
final class LoginService {

	/**
	 * Hash of a random throwaway password, verified for unknown usernames so timing does not reveal them.
	 */
	private const DUMMY_HASH = '$2y$10$xjV6MiC82LlNg2RlJrkAKO.r3qpJddGnxvkDnvD3sMRNUZJLY9yMy';

	/**
	 * Attempts a login.
	 *
	 * @param string $username   Submitted username.
	 * @param string $password   Submitted password.
	 * @param string $ip         Client IP (REMOTE_ADDR).
	 * @param string $user_agent Client user agent.
	 * @param int    $now        Unix time.
	 * @return array{teacher: array<string,mixed>, token: string}|WP_Error
	 */
	public static function login( string $username, string $password, string $ip, string $user_agent, int $now ): array|WP_Error {
		$username = trim( $username );
		$settings = Settings::all();
		$window   = $settings['login_window_minutes'] * 60;
		$user_key = RateLimiter::key( 'user', strtolower( $username ) );
		$ip_key   = RateLimiter::key( 'ip', $ip );

		if ( RateLimiter::is_locked( $user_key, $now ) || RateLimiter::is_locked( $ip_key, $now ) ) {
			return new WP_Error( 'am_login_locked', __( 'Too many failed attempts. Please try again later.', 'academy-manager' ), [ 'status' => 429 ] );
		}

		$teacher  = '' === $username ? null : TeacherRepository::find_by_username( $username );
		$verified = password_verify( $password, $teacher['password_hash'] ?? self::DUMMY_HASH );

		if ( ! $teacher || ! $verified || ! (int) $teacher['is_active'] ) {
			$user_locked = RateLimiter::record_failure( $user_key, $settings['login_max_failures_user'], $window, $now );
			$ip_locked   = RateLimiter::record_failure( $ip_key, $settings['login_max_failures_ip'], $window, $now );
			if ( $user_locked || $ip_locked ) {
				AuditLog::record( 'system', null, 'login_locked', 'teacher', $teacher ? (int) $teacher['id'] : null, [ 'by' => $user_locked ? 'username' : 'ip' ] );
			}
			return new WP_Error( 'am_invalid_login', __( 'Invalid username or password.', 'academy-manager' ), [ 'status' => 401 ] );
		}

		RateLimiter::reset( $user_key );
		$teacher_id = (int) $teacher['id'];
		if ( password_needs_rehash( $teacher['password_hash'], PASSWORD_DEFAULT ) ) {
			TeacherRepository::update( $teacher_id, [ 'password_hash' => password_hash( $password, PASSWORD_DEFAULT ) ] );
		}

		$token = SessionManager::create( $teacher_id, $user_agent, $now );
		AuditLog::record( 'teacher', $teacher_id, 'login', 'teacher', $teacher_id );

		return [
			'teacher' => $teacher,
			'token'   => $token,
		];
	}
}
