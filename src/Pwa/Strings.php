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
			'login_title'          => __( 'Sign in', 'academy-manager' ),
			'login_subtitle'       => __( 'Academy Manager for teachers', 'academy-manager' ),
			'username'             => __( 'Username', 'academy-manager' ),
			'password'             => __( 'Password', 'academy-manager' ),
			'sign_in'              => __( 'Sign in', 'academy-manager' ),
			'login_hint'           => __( 'After signing in, the app switches to your language (Czech, Polish, Slovak, German or English). You do not need a WordPress account.', 'academy-manager' ),
			/* translators: %s: teacher's first name. */
			'hello'                => __( 'Hello, %s', 'academy-manager' ),
			'nav_today'            => __( 'Today', 'academy-manager' ),
			'nav_week'             => __( 'Week', 'academy-manager' ),
			'nav_substitute'       => __( 'Substitute', 'academy-manager' ),
			'nav_calendar'         => __( 'Calendar', 'academy-manager' ),
			'nav_profile'          => __( 'Profile', 'academy-manager' ),
			'status_scheduled'     => __( 'Scheduled', 'academy-manager' ),
			'status_completed'     => __( 'Taught', 'academy-manager' ),
			'status_not_attended'  => __( 'Not taught', 'academy-manager' ),
			'status_cancelled'     => __( 'Cancelled', 'academy-manager' ),
			'status_now'           => __( 'Right now', 'academy-manager' ),
			'status_to_mark'       => __( 'To record', 'academy-manager' ),
			'trial'                => __( 'Trial lesson', 'academy-manager' ),
			'makeup'               => __( 'Makeup lesson', 'academy-manager' ),
			'taught'               => __( 'Taught', 'academy-manager' ),
			'not_taught'           => __( 'Not taught', 'academy-manager' ),
			'cannot_teach'         => __( 'I cannot teach / request a substitute', 'academy-manager' ),
			'no_lessons_today'     => __( 'No lessons today.', 'academy-manager' ),
			'no_lessons_week'      => __( 'No lessons this week.', 'academy-manager' ),
			'back'                 => __( 'Back', 'academy-manager' ),
			'today'                => __( 'Today', 'academy-manager' ),
			'why_not_taught'       => __( 'Why was there no lesson?', 'academy-manager' ),
			'note_optional'        => __( 'Note (optional)', 'academy-manager' ),
			'save'                 => __( 'Save', 'academy-manager' ),
			'attendance_hint'      => __( 'Whether the lesson is paid is decided by the admin according to the configured rules.', 'academy-manager' ),
			'choose_reason'        => __( 'Choose a reason.', 'academy-manager' ),
			'recorded'             => __( 'Recorded', 'academy-manager' ),
			'lesson_note_optional' => __( 'Lesson note (optional)', 'academy-manager' ),
			'back_to_today'        => __( 'Back to today', 'academy-manager' ),
			'done_hint'            => __( 'The lesson is counted automatically. You do not need to fill in or send anything.', 'academy-manager' ),
			'my_week'              => __( 'My week', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'lessons_count'        => __( 'Lessons: %s', 'academy-manager' ),
			'previous_week'        => __( 'Previous week', 'academy-manager' ),
			'next_week'            => __( 'Next week', 'academy-manager' ),
			'lesson_detail'        => __( 'Lesson detail', 'academy-manager' ),
			'previous_note'        => __( 'Note from the previous lesson', 'academy-manager' ),
			'add_note'             => __( 'Add a lesson note', 'academy-manager' ),
			'edit_note'            => __( 'Edit the lesson note', 'academy-manager' ),
			'notes'                => __( 'Notes', 'academy-manager' ),
			'this_lesson_note'     => __( 'Note for this lesson', 'academy-manager' ),
			'save_note'            => __( 'Save note', 'academy-manager' ),
			'previous_notes'       => __( 'Previous notes', 'academy-manager' ),
			'notes_hint'           => __( 'Only you and the admin see notes. They have nothing to do with pay.', 'academy-manager' ),
			'profile'              => __( 'Profile', 'academy-manager' ),
			/* translators: %s: username. */
			'user_label'           => __( 'user %s', 'academy-manager' ),
			'app_language'         => __( 'App language', 'academy-manager' ),
			'my_students'          => __( 'My students', 'academy-manager' ),
			'my_students_hint'     => __( 'The admin assigns students to you.', 'academy-manager' ),
			'open'                 => __( 'Open', 'academy-manager' ),
			'mode_school_studio'   => __( 'School / studio', 'academy-manager' ),
			'mode_home'            => __( 'At home', 'academy-manager' ),
			'change_password'      => __( 'Change password', 'academy-manager' ),
			'current_password'     => __( 'Current password', 'academy-manager' ),
			'new_password'         => __( 'New password (at least 10 characters)', 'academy-manager' ),
			'password_changed'     => __( 'Password changed. Your other devices were signed out.', 'academy-manager' ),
			'sign_out'             => __( 'Sign out', 'academy-manager' ),
			'substitute_title'     => __( 'I cannot teach', 'academy-manager' ),
			'calendar_title'       => __( 'My calendar', 'academy-manager' ),
			'coming_soon'          => __( 'This part is coming in the next version of the app.', 'academy-manager' ),
			'saved'                => __( 'Saved', 'academy-manager' ),
			'error_generic'        => __( 'Something went wrong. Please try again.', 'academy-manager' ),
			'error_offline'        => __( 'No connection. Check the internet and try again.', 'academy-manager' ),
		];
	}
}
