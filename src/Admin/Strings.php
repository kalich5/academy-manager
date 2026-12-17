<?php
/**
 * Texts of the admin screens, through gettext. The teacher PWA strings are reused for shared words.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Admin;

/**
 * Key => translated text for the current locale. "%s" and "%1$s" are filled in by admin.js.
 */
final class Strings {

	/**
	 * All strings: PWA strings plus admin-only ones.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		return self::admin() + \AcademyManager\Pwa\Strings::all();
	}

	/**
	 * Admin-only strings.
	 *
	 * @return array<string,string>
	 */
	private static function admin(): array {
		return [
			'menu_overview'           => __( 'Overview', 'academy-manager' ),
			'menu_schedule'           => __( 'Schedule and lessons', 'academy-manager' ),
			'menu_requests'           => __( 'Substitutions and requests', 'academy-manager' ),
			'menu_payroll'            => __( 'Payroll', 'academy-manager' ),
			'menu_reports'            => __( 'Teacher reports', 'academy-manager' ),
			'menu_rates'              => __( 'Teacher rates', 'academy-manager' ),
			'menu_students'           => __( 'Students and packages', 'academy-manager' ),
			'menu_rules'              => __( 'Makeup rules', 'academy-manager' ),
			'menu_teachers'           => __( 'Teachers', 'academy-manager' ),
			'menu_holidays'           => __( 'Holidays and closures', 'academy-manager' ),
			'menu_settings'           => __( 'Settings', 'academy-manager' ),
			'loading'                 => __( 'Loading…', 'academy-manager' ),
			'nothing_here'            => __( 'Nothing here yet.', 'academy-manager' ),
			'none'                    => __( 'None.', 'academy-manager' ),
			'close'                   => __( 'Close', 'academy-manager' ),
			'edit'                    => __( 'Edit', 'academy-manager' ),
			'delete'                  => __( 'Delete', 'academy-manager' ),
			'delete_confirm'          => __( 'Delete this entry?', 'academy-manager' ),
			'show'                    => __( 'Show', 'academy-manager' ),
			'handle'                  => __( 'Handle', 'academy-manager' ),
			'resolve'                 => __( 'Resolve', 'academy-manager' ),
			'print'                   => __( 'Print', 'academy-manager' ),
			'actions'                 => __( 'Actions', 'academy-manager' ),
			'active'                  => __( 'Active', 'academy-manager' ),
			'inactive'                => __( 'Inactive', 'academy-manager' ),
			'activate'                => __( 'Activate', 'academy-manager' ),
			'deactivate'              => __( 'Deactivate', 'academy-manager' ),
			'teacher'                 => __( 'Teacher', 'academy-manager' ),
			'student'                 => __( 'Student', 'academy-manager' ),
			'status'                  => __( 'Status', 'academy-manager' ),
			'time'                    => __( 'Time', 'academy-manager' ),
			'date'                    => __( 'Date', 'academy-manager' ),
			'day'                     => __( 'Day', 'academy-manager' ),
			'start'                   => __( 'Start', 'academy-manager' ),
			'end'                     => __( 'End', 'academy-manager' ),
			'length'                  => __( 'Length (min)', 'academy-manager' ),
			'weekday'                 => __( 'Weekday', 'academy-manager' ),
			'type'                    => __( 'Type', 'academy-manager' ),
			'lesson'                  => __( 'Lesson', 'academy-manager' ),
			'note'                    => __( 'Note', 'academy-manager' ),
			'name'                    => __( 'Name', 'academy-manager' ),
			'kind'                    => __( 'Kind', 'academy-manager' ),
			'mode'                    => __( 'Mode', 'academy-manager' ),
			'amount'                  => __( 'Amount', 'academy-manager' ),
			'reason'                  => __( 'Reason', 'academy-manager' ),
			'first_name'              => __( 'First name', 'academy-manager' ),
			'last_name'               => __( 'Last name', 'academy-manager' ),
			'language'                => __( 'Language', 'academy-manager' ),
			'valid_from'              => __( 'Valid from', 'academy-manager' ),
			'valid_to'                => __( 'Valid to', 'academy-manager' ),
			'date_from'               => __( 'From', 'academy-manager' ),
			'date_to'                 => __( 'To', 'academy-manager' ),
			'semester'                => __( 'Semester', 'academy-manager' ),
			'school_year'             => __( 'School year', 'academy-manager' ),
			'substitute'              => __( 'Substitute', 'academy-manager' ),
			'lesson_30'               => __( '30 min lesson', 'academy-manager' ),
			'lesson_45'               => __( '45 min lesson', 'academy-manager' ),
			'lesson_60'               => __( '60 min lesson', 'academy-manager' ),
			'lessons_total'           => __( 'Lessons', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'lessons_n'               => __( '%s lessons', 'academy-manager' ),

			// Overview.
			'overview_sub'            => __( 'what needs your attention today', 'academy-manager' ),
			'today_lessons'           => __( 'Lessons today', 'academy-manager' ),
			'waiting_substitute'      => __( 'Waiting for a decision', 'academy-manager' ),
			'unrecorded_attendance'   => __( 'Attendance not recorded', 'academy-manager' ),
			'schedule_collisions'     => __( 'Schedule collisions', 'academy-manager' ),
			'calendars_active'        => __( 'Teachers with a calendar link', 'academy-manager' ),
			'needs_attention'         => __( 'Needs attention', 'academy-manager' ),
			'all_done'                => __( 'All done. Nothing is waiting.', 'academy-manager' ),
			/* translators: %s: number of open requests. */
			'open_requests_count'     => __( 'Open teacher requests: %s', 'academy-manager' ),
			/* translators: %s: date. */
			'collision_on'            => __( 'Schedule collision on %s', 'academy-manager' ),
			'collision_explain'       => __( 'A regular lesson could not be generated because the teacher or student already has a lesson at that time.', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'unrecorded_count'        => __( 'Lessons without recorded attendance: %s', 'academy-manager' ),
			/* translators: %s: list of student names. */
			'low_prepaid_list'        => __( 'Prepaid lessons running out: %s', 'academy-manager' ),
			'month_closed'            => __( 'The month is closed.', 'academy-manager' ),
			'month_open_hint'         => __( 'The month is still open. Close it after the last lesson.', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'lessons_so_far'          => __( 'Lessons so far: %s', 'academy-manager' ),
			'open_payroll'            => __( 'Open payroll', 'academy-manager' ),
			'mark_read'               => __( 'Mark all as read', 'academy-manager' ),

			// Schedule.
			'schedule_sub'            => __( 'Week view of all lessons. Click a lesson to move it, change its status or plan a makeup.', 'academy-manager' ),
			/* translators: %s: date range. */
			'week_of'                 => __( 'Week %s', 'academy-manager' ),
			/* translators: %s: first name of the planned teacher. */
			'for_teacher'             => __( 'for %s', 'academy-manager' ),
			/* translators: %s: name of the planned teacher. */
			'planned_teacher'         => __( 'planned: %s', 'academy-manager' ),
			'new_rule'                => __( 'New regular lesson', 'academy-manager' ),
			'rule_hint'               => __( 'Lessons are generated automatically for the coming months. Holidays and closures are skipped.', 'academy-manager' ),
			'one_off_lesson'          => __( 'One-off or trial lesson', 'academy-manager' ),
			'generation_hint'         => __( 'Generation runs every night. Run it now after bigger changes.', 'academy-manager' ),
			'run_generation'          => __( 'Generate lessons now', 'academy-manager' ),
			'generation_done'         => __( 'Lessons generated.', 'academy-manager' ),
			'rules'                   => __( 'Regular lessons', 'academy-manager' ),
			'no_rules'                => __( 'No regular lessons yet.', 'academy-manager' ),
			'end_rule'                => __( 'End', 'academy-manager' ),
			'move_lesson'             => __( 'Move lesson', 'academy-manager' ),
			'change_status'           => __( 'Change status', 'academy-manager' ),
			'cancelled_by'            => __( 'Cancelled by', 'academy-manager' ),
			'source_child'            => __( 'Child', 'academy-manager' ),
			'source_parent'           => __( 'Parent', 'academy-manager' ),
			'source_teacher'          => __( 'Teacher', 'academy-manager' ),
			'source_school'           => __( 'School', 'academy-manager' ),
			'source_other'            => __( 'Other', 'academy-manager' ),
			'create_makeup'           => __( 'Plan a makeup lesson', 'academy-manager' ),
			'payroll_status'          => __( 'Payroll', 'academy-manager' ),
			'payroll_pending'         => __( 'Waiting for a decision', 'academy-manager' ),
			'payroll_payable'         => __( 'Paid', 'academy-manager' ),
			'payroll_non_payable'     => __( 'Not paid', 'academy-manager' ),
			'decide_absence'          => __( 'Decide this absence', 'academy-manager' ),
			'decide_hint'             => __( 'Either the student gets a makeup and the teacher is not paid, or the teacher is paid as a paid cancellation.', 'academy-manager' ),
			'decide_makeup'           => __( 'Makeup, not paid', 'academy-manager' ),
			'decide_pay'              => __( 'Pay the teacher', 'academy-manager' ),

			// Requests.
			/* translators: %s: number of requests. */
			'waiting_count'           => __( 'Waiting for your decision: %s', 'academy-manager' ),
			/* translators: %s: teacher's first name. */
			'cannot_teach_title'      => __( '%s sent a request', 'academy-manager' ),
			'waiting'                 => __( 'Waiting', 'academy-manager' ),
			'message_label'           => __( 'Message', 'academy-manager' ),
			'proposed_substitute'     => __( 'Proposed substitute', 'academy-manager' ),
			'no_proposal'             => __( 'none proposed', 'academy-manager' ),
			'note_for_teacher'        => __( 'Note for the teacher', 'academy-manager' ),
			'approve'                 => __( 'Approve', 'academy-manager' ),
			'approve_substitute'      => __( 'Approve substitute', 'academy-manager' ),
			'reject'                  => __( 'Reject', 'academy-manager' ),
			'no_open_requests'        => __( 'No open requests.', 'academy-manager' ),
			'how_substitution_works'  => __( 'How a substitution works', 'academy-manager' ),
			'sub_step1'               => __( 'The teacher asks for a substitute in the app and may propose a colleague.', 'academy-manager' ),
			'sub_step2'               => __( 'You approve it and choose the substitute, or reject it.', 'academy-manager' ),
			'sub_step3'               => __( 'The lesson moves to the substitute, who sees it in the app and calendar.', 'academy-manager' ),
			'sub_step4'               => __( 'The substitute is paid for the lesson, the original teacher is not.', 'academy-manager' ),
			'sub_history'             => __( 'The original teacher stays recorded on the lesson for history.', 'academy-manager' ),
			'history'                 => __( 'History', 'academy-manager' ),

			// Payroll and reports.
			'payroll_sub'             => __( 'Lessons to pay per teacher. Close the month to lock it and export it.', 'academy-manager' ),
			'lessons_to_pay'          => __( 'Lessons to pay', 'academy-manager' ),
			'total_to_pay'            => __( 'Total to pay', 'academy-manager' ),
			'month_state'             => __( 'Month', 'academy-manager' ),
			'month_open'              => __( 'Open', 'academy-manager' ),
			'month_locked'            => __( 'Closed', 'academy-manager' ),
			'line_taught'             => __( 'Taught', 'academy-manager' ),
			'line_substitution'       => __( 'Substitution', 'academy-manager' ),
			'type_substitution_line'  => __( 'Substitution', 'academy-manager' ),
			'line_makeup'             => __( 'Makeup', 'academy-manager' ),
			'line_trial'              => __( 'Trial', 'academy-manager' ),
			'line_paid_cancelled'     => __( 'Paid cancellation', 'academy-manager' ),
			'no_payroll_lessons'      => __( 'No lessons to pay in this month.', 'academy-manager' ),
			'paid_cancelled_why'      => __( 'Paid cancellations and why', 'academy-manager' ),
			'before_closing'          => __( 'Before closing the month', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'problem_unrecorded'      => __( 'Lessons without attendance: %s', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'problem_undecided'       => __( 'Absences waiting for a decision: %s', 'academy-manager' ),
			/* translators: %s: number of lessons. */
			'problem_missing_rate'    => __( 'Lessons of a teacher without a rate: %s', 'academy-manager' ),
			'payroll_steps_title'     => __( 'Closing the month:', 'academy-manager' ),
			'payroll_steps'           => __( 'record all attendance, decide the absences, then close. A closed month is locked and can be exported for the accountant.', 'academy-manager' ),
			'close_month'             => __( 'Close month', 'academy-manager' ),
			'close_confirm'           => __( 'Close the month? Lessons in it can no longer be changed.', 'academy-manager' ),
			'unlock_month'            => __( 'Reopen month', 'academy-manager' ),
			'unlock_confirm'          => __( 'Reopen the month? The export may change.', 'academy-manager' ),
			'export_excel'            => __( 'Download Excel', 'academy-manager' ),
			'export_csv'              => __( 'Download CSV', 'academy-manager' ),
			'reports_sub'             => __( 'Lessons of one teacher by day, ready to print or download.', 'academy-manager' ),
			'lessons_in_month'        => __( 'Lessons in the month', 'academy-manager' ),
			'taught_time'             => __( 'Time taught', 'academy-manager' ),
			'of_which_trial'          => __( 'Of which trial', 'academy-manager' ),
			'total_month'             => __( 'Total for the month', 'academy-manager' ),
			/* translators: %s: teacher's first name. */
			'rates_of'                => __( 'Rates of %s:', 'academy-manager' ),
			'edit_rates'              => __( 'Edit rates', 'academy-manager' ),
			'by_length'               => __( 'By length:', 'academy-manager' ),
			'by_length_hint'          => __( 'Each lesson is paid by its length.', 'academy-manager' ),

			// Rates.
			'rates_sub'               => __( 'Price per lesson for each teacher. A change applies from its date.', 'academy-manager' ),
			/* translators: %s: date. */
			'current_from'            => __( 'current since %s', 'academy-manager' ),
			'no_rate'                 => __( 'No rate yet', 'academy-manager' ),
			'how_rates_apply'         => __( 'How rates apply', 'academy-manager' ),
			'rates_apply_text'        => __( 'A lesson is paid by the rate valid on its date and by its length (30, 45 or 60 minutes). A trial lesson has its own price.', 'academy-manager' ),
			'rate_change'             => __( 'Changing a rate', 'academy-manager' ),
			'rate_change_text'        => __( 'Saving creates a new rate from the chosen date. Older lessons keep the old rate, closed months never change.', 'academy-manager' ),

			// Students.
			'students_sub'            => __( 'Makeups used this semester and prepaid lessons left.', 'academy-manager' ),
			'active_students'         => __( 'Active students', 'academy-manager' ),
			'makeups_exhausted_count' => __( 'Makeups used up', 'academy-manager' ),
			'prepaid_running_out'     => __( 'Prepaid lessons running out', 'academy-manager' ),
			'no_students'             => __( 'No students yet.', 'academy-manager' ),
			'new_student'             => __( 'New student', 'academy-manager' ),
			'inactive_students'       => __( 'Inactive students', 'academy-manager' ),
			'new_package'             => __( 'Prepaid lessons', 'academy-manager' ),
			'package_by_count'        => __( 'No semester, from a date', 'academy-manager' ),
			'package_hint'            => __( 'A new package replaces the current one from its start.', 'academy-manager' ),
			'packages'                => __( 'Packages', 'academy-manager' ),
			'assign_teacher'          => __( 'Teacher of the student', 'academy-manager' ),
			'end_today'               => __( 'End today', 'academy-manager' ),

			// Rules.
			'rules_sub'               => __( 'How absences are made up and paid.', 'academy-manager' ),
			'fixed_rule'              => __( 'Fixed rule', 'academy-manager' ),
			'rule_school_1'           => __( 'Each semester the student may miss as many lessons as they have per week; those are made up and the teacher is not paid.', 'academy-manager' ),
			'rule_school_2'           => __( 'Further absences are paid to the teacher as paid cancellations and use a prepaid lesson.', 'academy-manager' ),
			'rule_school_3'           => __( 'Without a semester for the date, you decide each absence.', 'academy-manager' ),
			'rule_home_1'             => __( 'Lessons at home are arranged with the family.', 'academy-manager' ),
			'rule_home_2'             => __( 'You decide each absence: makeup or paid cancellation.', 'academy-manager' ),
			'rule_home_3'             => __( 'Undecided absences block closing the month.', 'academy-manager' ),
			'rule_prepaid_1'          => __( 'A package holds a number of lessons for a semester or from a date.', 'academy-manager' ),
			'rule_prepaid_2'          => __( 'Taught lessons and paid cancellations use it up.', 'academy-manager' ),
			'rule_prepaid_3'          => __( 'When few lessons remain, the student is marked as running out.', 'academy-manager' ),
			'teacher_cancels'         => __( 'When the teacher cancels', 'academy-manager' ),
			'rule_teacher_1'          => __( 'A lesson cancelled by the teacher is not paid and does not count toward the makeup limit.', 'academy-manager' ),
			'rule_teacher_2'          => __( 'Plan a makeup lesson or let a substitute teach it.', 'academy-manager' ),
			/* translators: 1: semester name, 2: start date, 3: end date. */
			'current_semester'        => __( 'Current semester: %1$s (%2$s – %3$s)', 'academy-manager' ),
			'no_semester'             => __( 'No semester set', 'academy-manager' ),
			'set_semesters'           => __( 'Set semesters', 'academy-manager' ),
			'cancellation_reasons'    => __( 'Reasons for absence', 'academy-manager' ),
			'reasons_hint'            => __( 'What each reason means for payroll. Inactive reasons are hidden in the app.', 'academy-manager' ),
			'payroll_rule'            => __( 'Payroll', 'academy-manager' ),
			'rule_threshold'          => __( 'By makeup limit', 'academy-manager' ),
			'rule_payable'            => __( 'Always paid', 'academy-manager' ),
			'rule_non_payable'        => __( 'Never paid', 'academy-manager' ),

			// Teachers.
			/* translators: %s: address of the teacher app. */
			'teachers_sub'            => __( 'Teachers sign in to the app at %s, not to WordPress.', 'academy-manager' ),
			'set_password'            => __( 'Set password', 'academy-manager' ),
			'sign_out_everywhere'     => __( 'Sign out everywhere', 'academy-manager' ),
			'revoke_calendar'         => __( 'Revoke calendar link', 'academy-manager' ),
			'deactivate_confirm'      => __( 'Deactivate the teacher? They are signed out and can no longer sign in.', 'academy-manager' ),
			'new_teacher'             => __( 'New teacher', 'academy-manager' ),
			'teacher_hint'            => __( 'Give the teacher the username, password and app address. At least 10 characters for the password.', 'academy-manager' ),
			'no_teachers'             => __( 'No teachers yet.', 'academy-manager' ),

			// Holidays.
			/* translators: %s: region code, e.g. CH-ZH. */
			'holidays_sub'            => __( 'No lessons are generated on these days. Region: %s.', 'academy-manager' ),
			'kind_public_holiday'     => __( 'Public holiday', 'academy-manager' ),
			'kind_school_vacation'    => __( 'School holidays', 'academy-manager' ),
			'kind_closure'            => __( 'Closure', 'academy-manager' ),
			'no_holidays'             => __( 'No holidays entered.', 'academy-manager' ),
			'new_holiday'             => __( 'Add days off', 'academy-manager' ),
			'holiday_hint'            => __( 'Future lessons on these days that nobody has changed yet are removed.', 'academy-manager' ),

			// Settings.
			'general'                 => __( 'General', 'academy-manager' ),
			'region_code'             => __( 'Region (canton)', 'academy-manager' ),
			'currency'                => __( 'Currency', 'academy-manager' ),
			'horizon_months'          => __( 'Generate lessons for months ahead', 'academy-manager' ),
			'session_days'            => __( 'Teacher stays signed in (days)', 'academy-manager' ),
			'fallback_locale'         => __( 'Default language', 'academy-manager' ),
			'notify_admin_email'      => __( 'Email me about new teacher requests', 'academy-manager' ),
			'ics_show_cancelled'      => __( 'Show cancelled lessons in teacher calendars', 'academy-manager' ),
			/* translators: %s: address of the teacher app. */
			'app_link'                => __( 'Teacher app: %s', 'academy-manager' ),
			'semesters'               => __( 'Semesters', 'academy-manager' ),
			'semesters_hint'          => __( 'Needed for the makeup limit and semester packages.', 'academy-manager' ),
			'add_semester'            => __( 'Add semester', 'academy-manager' ),
			'audit_log'               => __( 'Change log', 'academy-manager' ),
			'when'                    => __( 'When', 'academy-manager' ),
			'who'                     => __( 'Who', 'academy-manager' ),
			'action'                  => __( 'Action', 'academy-manager' ),
			'record'                  => __( 'Record', 'academy-manager' ),
			'details'                 => __( 'Details', 'academy-manager' ),
		];
	}
}
