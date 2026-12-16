<?php
/**
 * Generates concrete lessons from recurring rules: idempotent, holiday- and collision-aware.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Audit\AuditLog;
use AcademyManager\Repositories\GenerationIssueRepository;
use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\NoTeachingDayRepository;
use AcademyManager\Repositories\ScheduleRepository;
use AcademyManager\Scheduling\Occurrences;
use AcademyManager\Settings;
use WP_Error;

/**
 * Runs daily by WP-Cron and on demand from the admin ("Run now"), because WP-Cron may be unreliable on the host.
 */
final class GenerationService {

	public const CRON_HOOK = 'academy_manager_generate_lessons';

	private const LOCK   = 'academy_manager_generation_lock';
	private const RESULT = 'academy_manager_last_generation';

	/**
	 * Generates lessons from today to the horizon. Never changes lessons that already exist.
	 *
	 * @param string   $today      Y-m-d in the site timezone.
	 * @param int      $months     Horizon.
	 * @param string   $actor_type admin | system.
	 * @param int|null $actor_id   WP user id for admin.
	 * @return array{created:int,issues:int,from:string,to:string}|WP_Error
	 */
	public static function run( string $today, int $months, string $actor_type = 'system', ?int $actor_id = null ): array|WP_Error {
		if ( ! self::lock() ) {
			return new WP_Error( 'am_generation_running', __( 'Lesson generation is already running. Try again in a minute.', 'academy-manager' ), [ 'status' => 409 ] );
		}
		try {
			$end     = Occurrences::horizon_end( $today, $months );
			$closed  = NoTeachingDayRepository::ranges( Settings::get( 'region_code' ), $today, $end );
			$created = 0;
			$issues  = 0;
			foreach ( ScheduleRepository::active_between( $today, $end ) as $rule ) {
				$from = max( $today, $rule['valid_from'] );
				$to   = min( $end, $rule['valid_to'] ?? $end );
				$done = LessonRepository::generated_dates( (int) $rule['id'], $from, $to );
				foreach ( Occurrences::dates( (int) $rule['weekday'], $from, $to, $closed ) as $date ) {
					if ( isset( $done[ $date ] ) ) {
						continue;
					}
					$conflict = LessonRepository::collision( (int) $rule['teacher_id'], (int) $rule['student_id'], $date, $rule['start_time'], $rule['end_time'] );
					if ( $conflict ) {
						$kind = (int) $conflict['actual_teacher_id'] === (int) $rule['teacher_id'] ? 'teacher_collision' : 'student_collision';
						GenerationIssueRepository::record( (int) $rule['id'], $date, $kind, (int) $conflict['id'] );
						++$issues;
						continue;
					}
					$created += (int) LessonRepository::insert_generated( $rule, $date );
				}
			}
			$result = [
				'created' => $created,
				'issues'  => $issues,
				'from'    => $today,
				'to'      => $end,
			];
			update_option( self::RESULT, $result + [ 'finished_at' => gmdate( 'c' ) ], false );
			AuditLog::record( $actor_type, $actor_id, 'lessons_generated', 'generation', null, $result );
			return $result;
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * WP-Cron callback.
	 */
	public static function run_scheduled(): void {
		self::run( wp_date( 'Y-m-d' ), (int) Settings::get( 'generation_horizon_months' ) );
	}

	/**
	 * Schedules the daily run if missing (activation and every boot: cheap, cron array is autoloaded).
	 */
	public static function ensure_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Removes the daily run (deactivation).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Atomic lock: add_option fails if the row exists. A lock older than 10 minutes is a crashed run.
	 */
	private static function lock(): bool {
		$since = (int) get_option( self::LOCK, 0 );
		if ( $since && $since < time() - 10 * MINUTE_IN_SECONDS ) {
			delete_option( self::LOCK );
		}
		return add_option( self::LOCK, time(), '', false );
	}
}
