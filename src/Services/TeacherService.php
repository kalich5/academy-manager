<?php
/**
 * Teacher management (admin) and own password change (teacher).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Auth\SessionManager;
use AcademyManager\Locales;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Settings;
use WP_Error;

/**
 * Teacher use cases.
 */
final class TeacherService {

	/**
	 * Creates a teacher.
	 *
	 * @param array<string,mixed> $data     username, password, first_name, last_name, locale (optional).
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function create( array $data, int $admin_id ): int|WP_Error {
		$username = Validate::username( $data['username'] ?? null );
		$password = Validate::password( $data['password'] ?? null );
		$first    = Validate::name( $data['first_name'] ?? null );
		$last     = Validate::name( $data['last_name'] ?? null );
		$locale   = $data['locale'] ?? Settings::get( 'fallback_locale' );
		if ( ! $username || ! $password || ! $first || ! $last || ! in_array( $locale, Locales::supported(), true ) ) {
			return Validate::invalid_input();
		}
		if ( TeacherRepository::find_by_username( $username ) ) {
			return new WP_Error( 'am_username_taken', __( 'This username is already taken.', 'academy-manager' ), [ 'status' => 409 ] );
		}

		$id = TeacherRepository::insert( $username, password_hash( $password, PASSWORD_DEFAULT ), $first, $last, $locale );
		AuditLog::record(
			'admin',
			$admin_id,
			'teacher_created',
			'teacher',
			$id,
			[
				'username' => $username,
				'locale'   => $locale,
			]
		);
		return $id;
	}

	/**
	 * Updates names, locale or active state. Deactivation ends all sessions immediately.
	 *
	 * @param int                 $id       Teacher id.
	 * @param array<string,mixed> $data     Any of first_name, last_name, locale, is_active.
	 * @param int                 $admin_id Acting WP user.
	 */
	public static function update( int $id, array $data, int $admin_id ): true|WP_Error {
		$teacher = TeacherRepository::find( $id );
		if ( ! $teacher ) {
			return Validate::not_found();
		}

		$changes = [];
		foreach ( [ 'first_name', 'last_name' ] as $field ) {
			if ( array_key_exists( $field, $data ) ) {
				$changes[ $field ] = Validate::name( $data[ $field ] );
				if ( null === $changes[ $field ] ) {
					return Validate::invalid_input();
				}
			}
		}
		if ( array_key_exists( 'locale', $data ) ) {
			if ( ! in_array( $data['locale'], Locales::supported(), true ) ) {
				return Validate::invalid_input();
			}
			$changes['locale'] = $data['locale'];
		}
		if ( array_key_exists( 'is_active', $data ) ) {
			$changes['is_active'] = $data['is_active'] ? 1 : 0;
		}
		if ( ! $changes ) {
			return true;
		}

		TeacherRepository::update( $id, $changes );
		if ( isset( $changes['is_active'] ) && 0 === $changes['is_active'] ) {
			SessionManager::revoke_all( $id );
			// A reactivated teacher must not get the old calendar link back.
			\AcademyManager\Repositories\CalendarFeedRepository::revoke_all( $id );
		}
		AuditLog::record(
			'admin',
			$admin_id,
			'teacher_updated',
			'teacher',
			$id,
			[
				'old' => array_intersect_key( $teacher, $changes ),
				'new' => $changes,
			]
		);
		return true;
	}

	/**
	 * Admin sets a new password (no e-mail reset in V1); all sessions end.
	 *
	 * @param int    $id       Teacher id.
	 * @param mixed  $password New password.
	 * @param int    $admin_id Acting WP user.
	 */
	public static function reset_password( int $id, mixed $password, int $admin_id ): true|WP_Error {
		if ( ! TeacherRepository::find( $id ) ) {
			return Validate::not_found();
		}
		$password = Validate::password( $password );
		if ( null === $password ) {
			return Validate::invalid_input();
		}
		TeacherRepository::update( $id, [ 'password_hash' => password_hash( $password, PASSWORD_DEFAULT ) ] );
		SessionManager::revoke_all( $id );
		AuditLog::record( 'admin', $admin_id, 'password_reset', 'teacher', $id );
		return true;
	}

	/**
	 * Teacher changes their own password; other devices are logged out, this one stays.
	 *
	 * @param int    $teacher_id    Authenticated teacher.
	 * @param mixed  $current       Current password.
	 * @param mixed  $new_password  New password.
	 * @param string $session_token Raw token of the current session (kept).
	 */
	public static function change_own_password( int $teacher_id, mixed $current, mixed $new_password, string $session_token ): true|WP_Error {
		$teacher = TeacherRepository::find( $teacher_id );
		if ( ! $teacher || ! is_string( $current ) || ! password_verify( $current, $teacher['password_hash'] ) ) {
			return new WP_Error( 'am_wrong_password', __( 'The current password is not correct.', 'academy-manager' ), [ 'status' => 403 ] );
		}
		$new_password = Validate::password( $new_password );
		if ( null === $new_password ) {
			return Validate::invalid_input();
		}
		TeacherRepository::update( $teacher_id, [ 'password_hash' => password_hash( $new_password, PASSWORD_DEFAULT ) ] );
		SessionManager::revoke_all( $teacher_id, $session_token );
		AuditLog::record( 'teacher', $teacher_id, 'password_changed', 'teacher', $teacher_id );
		return true;
	}

	/**
	 * Teacher picks their app language (Profile screen); the admin can change it too.
	 *
	 * @param int   $teacher_id Authenticated teacher.
	 * @param mixed $locale     One of the supported locales.
	 */
	public static function set_own_locale( int $teacher_id, mixed $locale ): true|WP_Error {
		if ( ! in_array( $locale, Locales::supported(), true ) ) {
			return Validate::invalid_input();
		}
		$teacher = TeacherRepository::find( $teacher_id );
		TeacherRepository::update( $teacher_id, [ 'locale' => $locale ] );
		AuditLog::record(
			'teacher',
			$teacher_id,
			'locale_changed',
			'teacher',
			$teacher_id,
			[
				'old' => $teacher['locale'] ?? null,
				'new' => $locale,
			]
		);
		return true;
	}
}
