<?php
/**
 * Permission callback for teacher routes: session cookie + CSRF header on writes.
 *
 * @package AcademyManager
 */

namespace AcademyManager\REST;

use AcademyManager\Auth\SessionManager;
use AcademyManager\Locales;
use AcademyManager\Settings;
use LogicException;
use WP_Error;
use WP_REST_Request;

/**
 * Resolves the current teacher. Teacher identity comes only from here, never from request parameters.
 */
final class TeacherAuth {

	public const CSRF_HEADER = 'X-AM-CSRF';

	/**
	 * Teacher of the current request.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $teacher = null;

	/**
	 * Raw session token of the current request.
	 *
	 * @var string
	 */
	private static string $token = '';

	/**
	 * Whether permission() loaded the teacher's translations.
	 *
	 * @var bool
	 */
	private static bool $switched = false;

	/**
	 * Use as permission_callback on every teacher route.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function permission( WP_REST_Request $request ): bool|WP_Error {
		self::$teacher = null;
		self::$token   = '';

		// The token is only compared as a hash; find_valid() rejects anything that is not 64 hex chars.
		$token = isset( $_COOKIE[ SessionManager::COOKIE ] ) && is_string( $_COOKIE[ SessionManager::COOKIE ] )
			? sanitize_text_field( wp_unslash( $_COOKIE[ SessionManager::COOKIE ] ) )
			: '';
		$found = SessionManager::find_valid( $token, time() );
		if ( ! $found ) {
			return new WP_Error( 'am_not_authenticated', __( 'Please log in.', 'academy-manager' ), [ 'status' => 401 ] );
		}

		$is_read = in_array( $request->get_method(), [ 'GET', 'HEAD' ], true );
		if ( ! $is_read && ! hash_equals( SessionManager::csrf_token( $token ), (string) $request->get_header( self::CSRF_HEADER ) ) ) {
			return new WP_Error( 'am_csrf_invalid', __( 'Your session has expired. Please reload the app.', 'academy-manager' ), [ 'status' => 403 ] );
		}

		self::$teacher = $found['teacher'];
		self::$token   = $token;
		// Messages in teacher responses use the teacher's language, not the site's.
		Locales::use_for_plugin( Locales::resolve( (string) $found['teacher']['locale'], Locales::supported(), Settings::get( 'fallback_locale' ) ) );
		self::$switched = true;
		return true;
	}

	/**
	 * The authenticated teacher. Only valid inside a route guarded by permission().
	 *
	 * @return array<string,mixed>
	 * @throws LogicException When called outside an authenticated request.
	 */
	public static function teacher(): array {
		if ( null === self::$teacher ) {
			throw new LogicException( 'No authenticated teacher.' );
		}
		return self::$teacher;
	}

	/**
	 * Restores the site locale after a teacher response (Api::private_headers).
	 */
	public static function restore_locale(): void {
		if ( self::$switched ) {
			Locales::reset_plugin();
			self::$switched = false;
		}
	}

	/**
	 * Raw session token of the authenticated request (for logout).
	 */
	public static function token(): string {
		return self::$token;
	}
}
