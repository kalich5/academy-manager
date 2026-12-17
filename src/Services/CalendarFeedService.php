<?php
/**
 * Private per-teacher ICS feed (docs/19-calendar-ics.md, Q1–Q4, Q14).
 *
 * The token is 32 random bytes (hex). Lookup uses its SHA-256 hash; a copy encrypted with a key derived
 * from the WordPress salts lets the PWA show the link again (changing the salts breaks old links).
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Auth\SessionManager;
use AcademyManager\Calendar\Ics;
use AcademyManager\Locales;
use AcademyManager\Repositories\CalendarFeedRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\REST\Api;
use AcademyManager\Settings;

/**
 * Feed link management and ICS rendering.
 */
final class CalendarFeedService {

	/**
	 * Feed status for the PWA: active + URL (when it can be decrypted).
	 *
	 * @param int $teacher_id Teacher.
	 * @return array{active:bool,url:?string,created_at:?string,last_used_at:?string}
	 */
	public static function status( int $teacher_id ): array {
		$feed = CalendarFeedRepository::active_for( $teacher_id );
		$url  = null;
		if ( $feed ) {
			$token = self::decrypt( (string) $feed['token_encrypted'] );
			$url   = $token ? self::url( $token ) : null;
		}
		return [
			'active'       => (bool) $feed,
			'url'          => $url,
			'created_at'   => $feed['created_at'] ?? null,
			'last_used_at' => $feed['last_used_at'] ?? null,
		];
	}

	/**
	 * Revokes the current link and issues a new one; returns the new URL.
	 *
	 * @param int    $teacher_id Teacher.
	 * @param string $actor_type teacher | admin.
	 * @param int    $actor_id   Actor.
	 */
	public static function regenerate( int $teacher_id, string $actor_type, int $actor_id ): string {
		CalendarFeedRepository::revoke_all( $teacher_id );
		$token = bin2hex( random_bytes( 32 ) );
		CalendarFeedRepository::insert_row(
			[
				'teacher_id'      => $teacher_id,
				'token_hash'      => SessionManager::hash( $token ),
				'token_encrypted' => self::encrypt( $token ),
				'is_active'       => 1,
			]
		);
		AuditLog::record( $actor_type, $actor_id, 'calendar_feed_regenerated', 'teacher', $teacher_id );
		return self::url( $token );
	}

	/**
	 * Revokes the link without issuing a new one.
	 *
	 * @param int    $teacher_id Teacher.
	 * @param string $actor_type teacher | admin.
	 * @param int    $actor_id   Actor.
	 */
	public static function revoke( int $teacher_id, string $actor_type, int $actor_id ): void {
		CalendarFeedRepository::revoke_all( $teacher_id );
		AuditLog::record( $actor_type, $actor_id, 'calendar_feed_revoked', 'teacher', $teacher_id );
	}

	/**
	 * ICS text for a token, or null for an unknown/revoked token or inactive teacher (no difference visible).
	 *
	 * @param string $token Raw token from the URL.
	 * @param string $today Y-m-d (site timezone).
	 */
	public static function feed( string $token, string $today ): ?string {
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $token ) ) {
			return null;
		}
		$feed    = CalendarFeedRepository::by_hash( SessionManager::hash( $token ) );
		$teacher = $feed ? TeacherRepository::find( (int) $feed['teacher_id'] ) : null;
		if ( ! $feed || ! $teacher || ! (int) $teacher['is_active'] ) {
			return null;
		}
		CalendarFeedRepository::touch( $feed );
		Locales::use_for_plugin( Locales::resolve( (string) $teacher['locale'], Locales::supported(), (string) Settings::get( 'fallback_locale' ) ) );
		$ics = self::render( $teacher, $today );
		Locales::reset_plugin();
		return $ics;
	}

	/**
	 * ICS for one teacher: 90 days back to the generation horizon.
	 *
	 * @param array<string,mixed> $teacher Teacher row.
	 * @param string              $today   Y-m-d.
	 */
	public static function render( array $teacher, string $today ): string {
		$id      = (int) $teacher['id'];
		$zone    = wp_timezone();
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$from    = gmdate( 'Y-m-d', strtotime( "$today -90 days UTC" ) );
		$to      = gmdate( 'Y-m-d', strtotime( "$today +" . (int) Settings::get( 'generation_horizon_months' ) . ' months UTC' ) );
		$show    = (bool) Settings::get( 'ics_show_cancelled' );
		$events  = [];
		$updated = '';
		foreach ( LessonRepository::for_feed( $id, $from, $to ) as $lesson ) {
			$handed_over = (int) $lesson['actual_teacher_id'] !== $id;
			$cancelled   = 'cancelled' === $lesson['status'] || $handed_over;
			if ( $cancelled && ! $show ) {
				continue;
			}
			$summary = $lesson['first_name'] . ' ' . mb_substr( $lesson['last_name'], 0, 1 ) . '.';
			if ( $handed_over ) {
				$summary .= ' · ' . __( 'Covered by a substitute', 'academy-manager' );
			} elseif ( 'cancelled' === $lesson['status'] ) {
				$summary .= ' · ' . __( 'Cancelled', 'academy-manager' );
			} elseif ( (int) $lesson['is_trial'] ) {
				$summary .= ' · ' . __( 'Trial lesson', 'academy-manager' );
			} elseif ( (int) $lesson['is_makeup'] ) {
				$summary .= ' · ' . __( 'Makeup lesson', 'academy-manager' );
			} elseif ( (int) $lesson['scheduled_teacher_id'] !== $id ) {
				$summary .= ' · ' . __( 'Substitute', 'academy-manager' );
			}
			$events[] = [
				'uid'      => 'lesson-' . $lesson['id'] . '@' . $host,
				// The original teacher's copy changes state when handed over, so it gets a higher sequence too.
				'sequence' => (string) ( (int) $lesson['ics_sequence'] + ( $handed_over ? 1 : 0 ) ),
				'start'    => Ics::utc( $lesson['lesson_date'], $lesson['start_time'], $zone ),
				'end'      => Ics::utc( $lesson['lesson_date'], $lesson['end_time'], $zone ),
				'summary'  => $summary,
				'status'   => $cancelled ? 'CANCELLED' : 'CONFIRMED',
			];
			$updated  = max( $updated, (string) $lesson['updated_at'] );
		}
		$stamp = gmdate( 'Ymd\THis\Z', $updated ? strtotime( $updated . ' UTC' ) : 0 );
		/* translators: %s: teacher first name. */
		return Ics::calendar( sprintf( __( 'Lessons – %s', 'academy-manager' ), $teacher['first_name'] ), $events, $stamp );
	}

	/**
	 * Public feed URL (REST route, Q2).
	 *
	 * @param string $token Raw token.
	 */
	public static function url( string $token ): string {
		return rest_url( Api::ROUTE_NAMESPACE . '/calendar/' . $token . '.ics' );
	}

	/**
	 * Encryption key from the WordPress salts.
	 */
	private static function key(): string {
		return hash( 'sha256', wp_salt( 'auth' ) . '|academy-manager-ics', true );
	}

	/**
	 * Encrypts the token (AES-256-GCM); null when OpenSSL is missing (then the link is shown only once).
	 *
	 * @param string $token Raw token.
	 */
	private static function encrypt( string $token ): ?string {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return null;
		}
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $token, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary ciphertext storage.
		return false === $cipher ? null : base64_encode( $iv . $tag . $cipher );
	}

	/**
	 * Decrypts a stored token; null if it cannot be read (e.g. salts changed).
	 *
	 * @param string $stored Base64 iv|tag|cipher.
	 */
	private static function decrypt( string $stored ): ?string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary ciphertext storage.
		$raw = base64_decode( $stored, true );
		if ( ! $raw || strlen( $raw ) < 29 || ! function_exists( 'openssl_decrypt' ) ) {
			return null;
		}
		$token = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return is_string( $token ) && preg_match( '/^[a-f0-9]{64}$/', $token ) ? $token : null;
	}
}
