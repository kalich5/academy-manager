<?php
/**
 * Database schema in dbDelta format. See docs/02-database.md.
 *
 * @package AcademyManager
 */

namespace AcademyManager\Database;

/**
 * Table definitions.
 *
 * dbDelta is strict: one column per line, two spaces after PRIMARY KEY, KEY instead of INDEX.
 */
final class Schema {

	/**
	 * Full table name for a short name, e.g. "lessons" -> "wp_am_lessons".
	 *
	 * @param string $prefix $wpdb->prefix.
	 * @param string $name   Short table name.
	 */
	public static function table( string $prefix, string $name ): string {
		return $prefix . 'am_' . $name;
	}

	/**
	 * Short names of all tables.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		return array_keys( self::columns() );
	}

	/**
	 * CREATE TABLE statements for dbDelta.
	 *
	 * @param string $prefix          $wpdb->prefix.
	 * @param string $charset_collate $wpdb->get_charset_collate().
	 * @return string[]
	 */
	public static function create_statements( string $prefix, string $charset_collate ): array {
		$statements = [];
		foreach ( self::columns() as $name => $body ) {
			$statements[] = 'CREATE TABLE ' . self::table( $prefix, $name ) . " (\n"
				. "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,\n"
				. trim( $body ) . "\n"
				. ") $charset_collate;";
		}
		return $statements;
	}

	/**
	 * Table bodies without the id column, keyed by short name.
	 *
	 * @return array<string,string>
	 */
	private static function columns(): array {
		return [
			'teachers'             => '
username varchar(60) NOT NULL,
password_hash varchar(255) NOT NULL,
first_name varchar(100) NOT NULL,
last_name varchar(100) NOT NULL,
locale varchar(10) NOT NULL,
is_active tinyint(1) NOT NULL DEFAULT 1,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY username (username)',

			'students'             => '
first_name varchar(100) NOT NULL,
last_name varchar(100) NOT NULL,
mode varchar(20) NOT NULL DEFAULT \'school_studio\',
is_active tinyint(1) NOT NULL DEFAULT 1,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id)',

			'teacher_assignments'  => '
teacher_id bigint(20) unsigned NOT NULL,
student_id bigint(20) unsigned NOT NULL,
valid_from date NOT NULL,
valid_to date DEFAULT NULL,
created_by bigint(20) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY teacher_valid (teacher_id,valid_from),
KEY student_id (student_id)',

			'teacher_rates'        => '
teacher_id bigint(20) unsigned NOT NULL,
price_30_minor int(10) unsigned NOT NULL,
price_45_minor int(10) unsigned NOT NULL,
price_60_minor int(10) unsigned NOT NULL,
price_trial_minor int(10) unsigned NOT NULL,
currency char(3) NOT NULL,
note text DEFAULT NULL,
valid_from date NOT NULL,
valid_to date DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY teacher_valid (teacher_id,valid_from)',

			'semesters'            => '
school_year varchar(9) NOT NULL,
name varchar(50) NOT NULL,
date_from date NOT NULL,
date_to date NOT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY dates (date_from,date_to)',

			'student_packages'     => '
student_id bigint(20) unsigned NOT NULL,
semester_id bigint(20) unsigned DEFAULT NULL,
lessons_total smallint(5) unsigned NOT NULL,
date_from date NOT NULL,
date_to date DEFAULT NULL,
note text DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY student_from (student_id,date_from)',

			'schedules'            => '
student_id bigint(20) unsigned NOT NULL,
teacher_id bigint(20) unsigned NOT NULL,
weekday tinyint(3) unsigned NOT NULL,
start_time time NOT NULL,
end_time time NOT NULL,
valid_from date NOT NULL,
valid_to date DEFAULT NULL,
is_active tinyint(1) NOT NULL DEFAULT 1,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY teacher_weekday (teacher_id,weekday),
KEY student_weekday (student_id,weekday)',

			'no_teaching_days'     => '
region_code varchar(20) NOT NULL,
kind varchar(20) NOT NULL,
name varchar(191) NOT NULL,
date_from date NOT NULL,
date_to date NOT NULL,
school_year varchar(9) DEFAULT NULL,
source varchar(20) NOT NULL,
source_ref varchar(191) DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY source_ref (region_code,source,source_ref),
KEY region_dates (region_code,date_from,date_to)',

			'lessons'              => '
schedule_id bigint(20) unsigned DEFAULT NULL,
occurrence_date date DEFAULT NULL,
student_id bigint(20) unsigned NOT NULL,
scheduled_teacher_id bigint(20) unsigned NOT NULL,
actual_teacher_id bigint(20) unsigned NOT NULL,
lesson_date date NOT NULL,
start_time time NOT NULL,
end_time time NOT NULL,
status varchar(20) NOT NULL,
cancellation_reason_id bigint(20) unsigned DEFAULT NULL,
cancellation_source varchar(20) DEFAULT NULL,
is_makeup tinyint(1) NOT NULL DEFAULT 0,
is_trial tinyint(1) NOT NULL DEFAULT 0,
replacement_for_lesson_id bigint(20) unsigned DEFAULT NULL,
payroll_status varchar(20) NOT NULL,
ics_sequence int(10) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY schedule_occurrence (schedule_id,occurrence_date),
KEY actual_teacher_date (actual_teacher_id,lesson_date),
KEY scheduled_teacher_date (scheduled_teacher_id,lesson_date),
KEY student_date (student_id,lesson_date),
KEY lesson_date (lesson_date),
KEY payroll_status (payroll_status),
KEY replacement_for (replacement_for_lesson_id)',

			'cancellation_reasons' => '
code varchar(50) NOT NULL,
applies_to varchar(20) NOT NULL,
payroll_rule varchar(20) NOT NULL,
threshold_count smallint(5) unsigned DEFAULT NULL,
threshold_window varchar(20) DEFAULT NULL,
labels longtext DEFAULT NULL,
is_active tinyint(1) NOT NULL DEFAULT 1,
sort_order smallint(5) NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY code (code)',

			'lesson_notes'         => '
lesson_id bigint(20) unsigned NOT NULL,
teacher_id bigint(20) unsigned NOT NULL,
body text NOT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY lesson_teacher (lesson_id,teacher_id),
KEY teacher_id (teacher_id)',

			'requests'             => '
teacher_id bigint(20) unsigned NOT NULL,
type varchar(30) NOT NULL,
lesson_id bigint(20) unsigned DEFAULT NULL,
message text DEFAULT NULL,
status varchar(20) NOT NULL,
proposed_teacher_id bigint(20) unsigned DEFAULT NULL,
assigned_teacher_id bigint(20) unsigned DEFAULT NULL,
resolved_by bigint(20) unsigned DEFAULT NULL,
resolved_at datetime DEFAULT NULL,
resolution_note text DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY teacher_status (teacher_id,status),
KEY status (status),
KEY lesson_id (lesson_id)',

			'generation_issues'    => '
schedule_id bigint(20) unsigned NOT NULL,
occurrence_date date NOT NULL,
issue varchar(30) NOT NULL,
conflicting_lesson_id bigint(20) unsigned DEFAULT NULL,
created_at datetime NOT NULL,
resolved_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY schedule_occurrence_issue (schedule_id,occurrence_date,issue)',

			'payroll_periods'      => '
period char(7) NOT NULL,
status varchar(20) NOT NULL,
locked_at datetime DEFAULT NULL,
locked_by bigint(20) unsigned DEFAULT NULL,
unlocked_at datetime DEFAULT NULL,
unlocked_by bigint(20) unsigned DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY period (period)',

			'payroll_items'        => '
payroll_period_id bigint(20) unsigned NOT NULL,
lesson_id bigint(20) unsigned NOT NULL,
teacher_id bigint(20) unsigned NOT NULL,
duration_minutes smallint(5) unsigned NOT NULL,
rate_minor int(10) unsigned NOT NULL,
amount_minor int(10) unsigned NOT NULL,
currency char(3) NOT NULL,
basis varchar(30) NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY lesson_id (lesson_id),
KEY period_teacher (payroll_period_id,teacher_id)',

			'sessions'             => '
teacher_id bigint(20) unsigned NOT NULL,
token_hash char(64) NOT NULL,
created_at datetime NOT NULL,
last_seen_at datetime NOT NULL,
expires_at datetime NOT NULL,
revoked_at datetime DEFAULT NULL,
user_agent varchar(255) DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY token_hash (token_hash),
KEY teacher_id (teacher_id),
KEY expires_at (expires_at)',

			'login_attempts'       => '
key_hash char(64) NOT NULL,
failures smallint(5) unsigned NOT NULL DEFAULT 0,
window_started_at datetime NOT NULL,
locked_until datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY key_hash (key_hash)',

			'calendar_feeds'       => '
teacher_id bigint(20) unsigned NOT NULL,
token_hash char(64) NOT NULL,
token_encrypted text DEFAULT NULL,
is_active tinyint(1) NOT NULL DEFAULT 1,
created_at datetime NOT NULL,
last_used_at datetime DEFAULT NULL,
revoked_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY token_hash (token_hash),
KEY teacher_id (teacher_id)',

			'notifications'        => '
recipient_type varchar(20) NOT NULL,
recipient_id bigint(20) unsigned NOT NULL,
event varchar(50) NOT NULL,
params longtext DEFAULT NULL,
read_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY recipient (recipient_type,recipient_id,read_at)',

			'audit_log'            => '
actor_type varchar(20) NOT NULL,
actor_id bigint(20) unsigned DEFAULT NULL,
action varchar(50) NOT NULL,
entity_type varchar(50) NOT NULL,
entity_id bigint(20) unsigned DEFAULT NULL,
metadata longtext DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY entity (entity_type,entity_id),
KEY created_at (created_at)',
		];
	}
}
