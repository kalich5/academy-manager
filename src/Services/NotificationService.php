<?php
/**
 * In-app notifications (phase 9). Stored as event + params, rendered when read, so the text is
 * in the reader's language (teacher requests run in the teacher's locale). Admins also get an e-mail
 * for new teacher requests. Web Push can later be added as another channel in notify().
 *
 * @package AcademyManager
 */

namespace AcademyManager\Services;

use AcademyManager\Repositories\LessonRepository;
use AcademyManager\Repositories\NotificationRepository;
use AcademyManager\Repositories\StudentRepository;
use AcademyManager\Repositories\TeacherRepository;
use AcademyManager\Settings;

/**
 * Create, list and read notifications.
 */
final class NotificationService {

	public const EVENTS = [ 'request_created', 'request_approved', 'request_rejected', 'lesson_assigned', 'lesson_changed', 'lesson_cancelled', 'schedule_changed' ];

	/**
	 * Notifies a recipient. Admin recipient id 0 = all admins.
	 *
	 * @param string              $type   teacher | admin.
	 * @param int                 $id     Recipient id.
	 * @param string              $event  One of EVENTS.
	 * @param array<string,mixed> $params Data for the text (no secrets, minimal personal data).
	 */
	public static function notify( string $type, int $id, string $event, array $params = [] ): void {
		NotificationRepository::insert_row(
			[
				'recipient_type' => $type,
				'recipient_id'   => $id,
				'event'          => $event,
				'params'         => wp_json_encode( $params ),
			]
		);
		if ( 'admin' === $type && 'request_created' === $event && Settings::get( 'notify_admin_email' ) ) {
			$item = self::render(
				[
					'event'  => $event,
					'params' => wp_json_encode( $params ),
				]
			);
			$line = implode( ' · ', array_filter( [ $item['student'], $item['date'], $item['time'] ] ) );
			wp_mail(
				(string) get_option( 'admin_email' ),
				'[Academy Manager] ' . $item['title'],
				$item['title'] . "\n" . $line . "\n" . ( $item['note'] ?? '' ) . "\n\n" . admin_url( 'admin.php?page=academy-manager-requests' )
			);
		}
	}

	/**
	 * Lesson facts for a notification: date, time, student first name + initial.
	 *
	 * @param int $lesson_id Lesson.
	 * @return array<string,string>
	 */
	public static function lesson_params( int $lesson_id ): array {
		$lesson = LessonRepository::find( $lesson_id );
		if ( ! $lesson ) {
			return [];
		}
		$student = StudentRepository::find( (int) $lesson['student_id'] );
		return [
			'lesson_id' => (string) $lesson_id,
			'date'      => $lesson['lesson_date'],
			'time'      => substr( $lesson['start_time'], 0, 5 ),
			'student'   => $student ? $student['first_name'] . ' ' . mb_substr( $student['last_name'], 0, 1 ) . '.' : '',
		];
	}

	/**
	 * Notifies the actual teacher of a lesson.
	 *
	 * @param int                  $lesson_id Lesson.
	 * @param string               $event     Event.
	 * @param array<string,string> $extra     More params.
	 */
	public static function lesson_teacher( int $lesson_id, string $event, array $extra = [] ): void {
		$lesson = LessonRepository::find( $lesson_id );
		if ( $lesson ) {
			self::notify( 'teacher', (int) $lesson['actual_teacher_id'], $event, self::lesson_params( $lesson_id ) + $extra );
		}
	}

	/**
	 * A recipient's notifications rendered in the current language, and the unread count.
	 *
	 * @param string $type teacher | admin.
	 * @param int    $id   Recipient id.
	 * @return array{items:array<int,array<string,mixed>>,unread:int}
	 */
	public static function list( string $type, int $id ): array {
		return [
			'items'  => array_map( [ self::class, 'render' ], NotificationRepository::for_recipient( $type, $id ) ),
			'unread' => NotificationRepository::unread( $type, $id ),
		];
	}

	/**
	 * One notification as API data.
	 *
	 * @param array<string,mixed> $row Notification row.
	 * @return array<string,mixed>
	 */
	public static function render( array $row ): array {
		$p      = json_decode( (string) ( $row['params'] ?? '' ), true );
		$p      = is_array( $p ) ? $p : [];
		$titles = [
			/* translators: %s: teacher name. */
			'request_created'  => sprintf( __( '%s sent a request', 'academy-manager' ), $p['teacher'] ?? '' ),
			'request_approved' => __( 'Your request was approved', 'academy-manager' ),
			'request_rejected' => __( 'Your request was rejected', 'academy-manager' ),
			'lesson_assigned'  => __( 'You have a new lesson', 'academy-manager' ),
			'lesson_changed'   => __( 'Your lesson was changed', 'academy-manager' ),
			'lesson_cancelled' => __( 'Your lesson was cancelled', 'academy-manager' ),
			'schedule_changed' => __( 'Your schedule was changed', 'academy-manager' ),
		];
		return [
			'id'         => (int) ( $row['id'] ?? 0 ),
			'event'      => $row['event'],
			'title'      => $titles[ $row['event'] ] ?? $row['event'],
			'student'    => $p['student'] ?? null,
			'date'       => $p['date'] ?? null,
			'time'       => $p['time'] ?? null,
			'weekday'    => isset( $p['weekday'] ) ? (int) $p['weekday'] : null,
			'lesson_id'  => isset( $p['lesson_id'] ) ? (int) $p['lesson_id'] : null,
			'request_id' => isset( $p['request_id'] ) ? (int) $p['request_id'] : null,
			'note'       => $p['note'] ?? null,
			'read'       => ! empty( $row['read_at'] ),
			'created_at' => $row['created_at'] ?? null,
		];
	}

	/**
	 * Teacher display name for params.
	 *
	 * @param int $teacher_id Teacher.
	 */
	public static function teacher_name( int $teacher_id ): string {
		$teacher = TeacherRepository::find( $teacher_id );
		return $teacher ? $teacher['first_name'] . ' ' . $teacher['last_name'] : '';
	}
}
