<?php
/**
 * Teacher login, logout and current profile.
 *
 * @package AcademyManager
 */

namespace AcademyManager\REST;

use AcademyManager\Auth\LoginService;
use AcademyManager\Auth\SessionManager;
use AcademyManager\Locales;
use AcademyManager\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Routes: POST /auth/login, POST /auth/logout, GET /me.
 */
final class AuthController {

	/**
	 * Registers routes on rest_api_init.
	 */
	public static function register_routes(): void {
		register_rest_route(
			Api::ROUTE_NAMESPACE,
			'/auth/login',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'login' ],
				// Public by design: the login itself authenticates and is rate-limited.
				'permission_callback' => '__return_true',
				'args'                => [
					'username' => [
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 60,
					],
					'password' => [
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 200,
					],
				],
			]
		);
		register_rest_route(
			Api::ROUTE_NAMESPACE,
			'/auth/logout',
			[
				'methods'             => 'POST',
				'callback'            => [ self::class, 'logout' ],
				'permission_callback' => [ TeacherAuth::class, 'permission' ],
			]
		);
		register_rest_route(
			Api::ROUTE_NAMESPACE,
			'/me',
			[
				'methods'             => 'GET',
				'callback'            => [ self::class, 'me' ],
				'permission_callback' => [ TeacherAuth::class, 'permission' ],
			]
		);
	}

	/**
	 * POST /auth/login.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function login( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! is_ssl() && 'local' !== wp_get_environment_type() ) {
			return new WP_Error( 'am_https_required', __( 'A secure (HTTPS) connection is required.', 'academy-manager' ), [ 'status' => 403 ] );
		}

		$ip         = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$now        = time();

		$result = LoginService::login( (string) $request['username'], (string) $request['password'], $ip, $user_agent, $now );
		if ( $result instanceof WP_Error ) {
			return $result;
		}

		// The cookie lives for the maximum session length; the server decides validity on every request.
		self::set_cookie( $result['token'], $now + Settings::get( 'session_max_days' ) * DAY_IN_SECONDS );

		return new WP_REST_Response(
			[
				'teacher'    => self::public_teacher( $result['teacher'] ),
				'csrf_token' => SessionManager::csrf_token( $result['token'] ),
			]
		);
	}

	/**
	 * POST /auth/logout.
	 */
	public static function logout(): WP_REST_Response {
		SessionManager::revoke( TeacherAuth::token() );
		self::set_cookie( '', time() - HOUR_IN_SECONDS );
		return new WP_REST_Response( [ 'logged_out' => true ] );
	}

	/**
	 * GET /me: profile plus the CSRF token, so a reloaded PWA can recover it from the cookie alone.
	 */
	public static function me(): WP_REST_Response {
		return new WP_REST_Response(
			[
				'teacher'    => self::public_teacher( TeacherAuth::teacher() ),
				'csrf_token' => SessionManager::csrf_token( TeacherAuth::token() ),
			]
		);
	}

	/**
	 * Fields a teacher may see about themselves (never the password hash).
	 *
	 * @param array<string,mixed> $teacher Teacher row.
	 * @return array<string,mixed>
	 */
	public static function public_teacher( array $teacher ): array {
		return [
			'id'         => (int) $teacher['id'],
			'username'   => $teacher['username'],
			'first_name' => $teacher['first_name'],
			'last_name'  => $teacher['last_name'],
			'locale'     => Locales::resolve( (string) $teacher['locale'], Locales::supported(), Settings::get( 'fallback_locale' ) ),
		];
	}

	/**
	 * Sets or clears the session cookie.
	 *
	 * @param string $value   Token, or '' to clear.
	 * @param int    $expires Unix time.
	 */
	private static function set_cookie( string $value, int $expires ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			SessionManager::COOKIE,
			$value,
			[
				'expires'  => $expires,
				'path'     => '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			]
		);
	}
}
