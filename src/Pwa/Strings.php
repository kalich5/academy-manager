<?php
/**
 * Every text of the teacher PWA, through gettext, so translations live in languages/*.po like the rest of the plugin.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Pwa;

/**
 * Key => translated text for the current locale. "%s" is filled in by app.js.
 */
final class Strings {

	/**
	 * All strings.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		return [
			'login_title'            => __( 'Sign in', 'academy-manager' ),
			'login_subtitle'         => __( 'Academy Manager for teachers', 'academy-manager' ),
			'username'               => __( 'Username', 'academy-manager' ),
			'password'               => __( 'Password', 'academy-manager' ),
			'sign_in'                => __( 'Sign in', 'academy-manager' ),
			'login_hint'             => __( 'After signing in, the app switches to your language (Czech, Polish, Slovak, German or English). You do not need a WordPress account.', 'academy-manager' ),
			/* translators: %s: teacher's first name. */
			'hello'                  => __( 'Hello, %s', 'academy-manager' ),
			'nav_today'              => __( 'Today', 'academy-manager' ),
			'nav_week'               => __( 'Week', 'academy-manager' ),
			'nav_substitute'         => __( 'Substitute', 'academy-manager' ),
			'nav_calendar'           => __( 'Calendar', 'academy-manager' ),
			'nav_profile'            => __( 'Profile', 'academy-manager' ),
			'status_scheduled'       => __( 'Scheduled', 'academy-manager' ),
			'status_completed'       => __( 'Taught', 'academy-manager' ),
			'status_not_attended'    => __( 'Not taught', 'academy-manager' ),
			'status_cancelled'       => __( 'Cancelled', 'academy-manager' ),
			'status_now'             => __( 'Right now', 'academy-manager' ),
			'status_to_mark'         => __( 'To record', 'academy-manager' ),
			'trial'                  => __( 'Trial lesson', 'academy-manager' ),
			'makeup'                 => __( 'Makeup lesson', 'academy-manager' ),
			'taught'                 => __( 'Taught', 'academy-manager' ),
			'not_taught'             => __( 'Not taught', 'academy-manager' ),
			'cannot_teach'           => __( 'I cannot teach / request a substitute', 'academy-manager' ),
			'no_lessons_today'       => __( 'No lessons today.', 'academy-manager' ),
			'no_lessons_week'        => __( 'No lessons this week.', 'academy-manager' ),
			'back'                   => __( 'Back', 'academy-manager' ),
			'today'                  => __( 'Today', 'academy-manager' ),
			'why_not_taught'         => __( 'Why was there no lesson?', 'academy-manager' ),
			'note_optional'          => __( 'Note (optional)', 'academy-manager' ),
			'save'                   => __( 'Save', 'academy-manager' ),
			'attendance_hint'        => __( 'Whether the lesson is paid is decided by the admin according to the configured rules.', 'academy-manager' ),
			'choose_reason'          => __( 'Choose a reason.', 'academy-manager' ),
			'recorded'               => __( 'Recorded', 'academy-manager' ),
			'lesson_note_optional'   => __( 'Lesson note (optional)', 'academy-manager' ),
			'back_to_today'          => __( 'Back to today', 'academy-manager' ),
			'done_hint'              => __( 'The lesson is counted automatically. You do not need to fill in or send anything.', 'academy-manager' ),
			'my_week'                => __( 'My week', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'lessons_count'          => __( 'Lessons: %s', 'academy-manager' ),
			'previous_week'          => __( 'Previous week', 'academy-manager' ),
			'next_week'              => __( 'Next week', 'academy-manager' ),
			'lesson_detail'          => __( 'Lesson detail', 'academy-manager' ),
			'previous_note'          => __( 'Note from the previous lesson', 'academy-manager' ),
			'add_note'               => __( 'Add a lesson note', 'academy-manager' ),
			'edit_note'              => __( 'Edit the lesson note', 'academy-manager' ),
			'notes'                  => __( 'Notes', 'academy-manager' ),
			'this_lesson_note'       => __( 'Note for this lesson', 'academy-manager' ),
			'save_note'              => __( 'Save note', 'academy-manager' ),
			'previous_notes'         => __( 'Previous notes', 'academy-manager' ),
			'notes_hint'             => __( 'Only you and the admin see notes. They have nothing to do with pay.', 'academy-manager' ),
			'profile'                => __( 'Profile', 'academy-manager' ),
			/* translators: %s: username. */
			'user_label'             => __( 'user %s', 'academy-manager' ),
			'app_language'           => __( 'App language', 'academy-manager' ),
			'my_students'            => __( 'My students', 'academy-manager' ),
			'my_students_hint'       => __( 'The admin assigns students to you.', 'academy-manager' ),
			'open'                   => __( 'Open', 'academy-manager' ),
			'mode_school_studio'     => __( 'School / studio', 'academy-manager' ),
			'mode_home'              => __( 'At home', 'academy-manager' ),
			'change_password'        => __( 'Change password', 'academy-manager' ),
			'current_password'       => __( 'Current password', 'academy-manager' ),
			'new_password'           => __( 'New password (at least 10 characters)', 'academy-manager' ),
			'password_changed'       => __( 'Password changed. Your other devices were signed out.', 'academy-manager' ),
			'sign_out'               => __( 'Sign out', 'academy-manager' ),
			'substitute_title'       => __( 'I cannot teach', 'academy-manager' ),
			'calendar_title'         => __( 'My calendar', 'academy-manager' ),
			'find_substitute'        => __( 'Find a substitute', 'academy-manager' ),
			'cancel_reschedule'      => __( 'Cancel, make up another time', 'academy-manager' ),
			'who_proposed'           => __( 'Whom do you suggest?', 'academy-manager' ),
			'dont_know'              => __( 'I don\'t know', 'academy-manager' ),
			'message_for_admin'      => __( 'Message for the admin', 'academy-manager' ),
			'send_request'           => __( 'Send request', 'academy-manager' ),
			'substitute_hint'        => __( 'The admin must confirm the substitute. Until then the lesson stays yours.', 'academy-manager' ),
			'reschedule_hint'        => __( 'The admin cancels the lesson and arranges a makeup lesson with you.', 'academy-manager' ),
			'request_sent'           => __( 'Request sent', 'academy-manager' ),
			'my_requests'            => __( 'My requests', 'academy-manager' ),
			'upcoming_lessons'       => __( 'Upcoming lessons', 'academy-manager' ),
			'no_requests'            => __( 'No requests yet.', 'academy-manager' ),
			'no_upcoming'            => __( 'No upcoming lessons in the next two weeks.', 'academy-manager' ),
			'request_requested'      => __( 'Waiting for the admin', 'academy-manager' ),
			'request_approved'       => __( 'Approved', 'academy-manager' ),
			'request_rejected'       => __( 'Rejected', 'academy-manager' ),
			'request_cancelled'      => __( 'Withdrawn', 'academy-manager' ),
			'type_substitution'      => __( 'Substitute', 'academy-manager' ),
			'type_cancel_reschedule' => __( 'Cancel and make up', 'academy-manager' ),
			'type_lesson_issue'      => __( 'Lesson issue', 'academy-manager' ),
			'type_schedule_change'   => __( 'Schedule change', 'academy-manager' ),
			'type_other'             => __( 'Other request', 'academy-manager' ),
			'withdraw'               => __( 'Withdraw', 'academy-manager' ),
			'request_pending'        => __( 'Your request is waiting for the admin.', 'academy-manager' ),
			/* translators: %s: name of the substitute teacher. */
			'substitute_by'          => __( 'Substitute: %s', 'academy-manager' ),
			'my_hours'               => __( 'My hours', 'academy-manager' ),
			'stat_lessons'           => __( 'lessons', 'academy-manager' ),
			'stat_time'              => __( 'time', 'academy-manager' ),
			'stat_total'             => __( 'total', 'academy-manager' ),
			'total'                  => __( 'Total', 'academy-manager' ),
			'my_rates'               => __( 'My rates:', 'academy-manager' ),
			'paid_cancelled'         => __( 'Paid cancellation', 'academy-manager' ),
			/* translators: %s: first name of the teacher who was replaced. */
			'substitute_for'         => __( 'Substitute for %s', 'academy-manager' ),
			'no_hours'               => __( 'No recorded lessons this month.', 'academy-manager' ),
			'previous_month'         => __( 'Previous month', 'academy-manager' ),
			'next_month'             => __( 'Next month', 'academy-manager' ),
			'makeups_semester'       => __( 'Makeups this semester', 'academy-manager' ),
			/* translators: 1: makeups used, 2: makeups in the semester. */
			'makeups_used'           => __( '%1$s of %2$s used', 'academy-manager' ),
			/* translators: 1: makeups used, 2: makeups in the semester. */
			'makeups_exhausted'      => __( '%1$s of %2$s, used up', 'academy-manager' ),
			'by_agreement'           => __( 'by agreement', 'academy-manager' ),
			'prepaid_lessons'        => __( 'Prepaid lessons', 'academy-manager' ),
			/* translators: 1: prepaid lessons left, 2: lessons in the package. */
			'prepaid_left'           => __( '%1$s of %2$s', 'academy-manager' ),
			'prepaid_low'            => __( 'low', 'academy-manager' ),
			'makeup_status_hint'     => __( 'Here you can check who still has a makeup lesson.', 'academy-manager' ),
			'notifications'          => __( 'Notifications', 'academy-manager' ),
			'no_notifications'       => __( 'No notifications.', 'academy-manager' ),
			/* translators: %s: number of unread notifications. */
			'new_notifications'      => __( 'New notifications: %s', 'academy-manager' ),
			'calendar_subtitle'      => __( 'Your lessons right in your phone', 'academy-manager' ),
			'feed_active'            => __( 'The link is active', 'academy-manager' ),
			'feed_inactive'          => __( 'You do not have a calendar link yet.', 'academy-manager' ),
			'status_active'          => __( 'Active', 'academy-manager' ),
			'create_link'            => __( 'Create link', 'academy-manager' ),
			'add_to_calendar'        => __( 'Add to calendar', 'academy-manager' ),
			'copy_link'              => __( 'Copy link', 'academy-manager' ),
			'link_copied'            => __( 'Link copied', 'academy-manager' ),
			'regenerate_link'        => __( 'Generate a new link', 'academy-manager' ),
			'regenerate_confirm'     => __( 'The old link will stop working. Continue?', 'academy-manager' ),
			'revoke_link'            => __( 'Turn off the link', 'academy-manager' ),
			'ics_apple'              => __( 'Tap Add to calendar and confirm the subscription.', 'academy-manager' ),
			'ics_google'             => __( 'On a computer open Google Calendar, choose Other calendars → From URL and paste the link. Google refreshes it about once a day.', 'academy-manager' ),
			'ics_outlook'            => __( 'In Outlook choose Add calendar → Subscribe from web and paste the link.', 'academy-manager' ),
			'ics_hint'               => __( 'Substitutions and changes update in the calendar by themselves. Keep the link private.', 'academy-manager' ),
			'saved'                  => __( 'Saved', 'academy-manager' ),
			'error_generic'          => __( 'Something went wrong. Please try again.', 'academy-manager' ),
			'error_offline'          => __( 'No connection. Check the internet and try again.', 'academy-manager' ),
		];
	}
}
