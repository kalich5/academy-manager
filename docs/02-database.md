# Database

Status: implemented in Phase 1 (`src/Database/Schema.php` is authoritative for exact column types and keys). Table names below omit the prefix; the real name is `{$wpdb->prefix}am_<name>` (never a hardcoded `wp_`).

## Conventions

- `id BIGINT UNSIGNED AUTO_INCREMENT` primary keys; foreign keys are logical (indexed columns), not MySQL constraints, because `dbDelta` does not manage them.
- `created_at` / `updated_at` are `DATETIME` in **UTC** (audit timestamps).
- Lesson dates/times are **local** (`DATE`, `TIME`) in the site timezone; see [01-architecture.md](01-architecture.md#time-model).
- Money is stored as integer minor units (`*_minor`, e.g. Rappen) with a currency code.
- Enumerations are `VARCHAR` codes validated in PHP, so adding a value needs no migration.
- Soft delete: entities have `is_active`; nothing referenced by a lesson or payroll is hard-deleted.

## Migrations

- Option `academy_manager_db_version` (integer).
- `Database\Migrator` runs on `plugins_loaded` when the stored version is lower than `Migrator::VERSION` (activation hooks do not run on a ZIP update). It applies the full current schema from `Database\Schema` with `dbDelta()`, which creates missing tables and adds missing columns/keys. Data changes, when first needed, become explicit numbered steps (with a lock against parallel requests).
- Any change to `Schema` bumps `Migrator::VERSION`. The integration test asserts that a second migration reports no changes, which catches schema text that dbDelta would re-ALTER on every upgrade.
- Activation runs the migrator too. Uninstall does **not** drop tables (see `uninstall.php`) until a documented uninstall policy exists.

## ER diagram

```mermaid
erDiagram
    teachers ||--o{ teacher_assignments : has
    students ||--o{ teacher_assignments : has
    teachers ||--o{ teacher_rates : has
    students ||--o{ schedules : "is taught by rule"
    teachers ||--o{ schedules : teaches
    schedules ||--o{ lessons : generates
    students ||--o{ lessons : attends
    teachers ||--o{ lessons : "scheduled / actual"
    lessons ||--o| lessons : "replacement_for"
    lessons ||--o{ lesson_notes : has
    lessons ||--o{ requests : "may concern"
    teachers ||--o{ requests : creates
    schedules ||--o{ generation_issues : reports
    cancellation_reasons ||--o{ lessons : explains
    payroll_periods ||--o{ payroll_items : contains
    lessons ||--o| payroll_items : "paid as"
    teachers ||--o{ sessions : has
    teachers ||--o{ calendar_feeds : has
    teachers ||--o{ notifications : receives
```

`no_teaching_days`, `login_attempts` and `audit_log` stand alone.

## Tables

### teachers
`id, username (UNIQUE), password_hash, first_name, last_name, locale (e.g. cs_CZ), is_active, created_at, updated_at`

No e-mail in V1 (minimum data). Add it when e-mail notifications are built.

### students
`id, first_name, last_name, mode (school_studio|home), is_active, created_at, updated_at`
Mode decides the makeup rules (MASTER.md "Decisions from the UX handoff"). Semesters and prepaid lessons: see `semesters` and `student_packages` below (migration v3).

### semesters
`id, school_year (e.g. 2026/27), name, date_from, date_to, created_at, updated_at`. Entered by the admin each school year; never overlap.

### student_packages
`id, student_id, semester_id NULL, lessons_total, date_from, date_to NULL, note, created_at`. A prepaid package: per semester (school/studio, which also confirms the student continues) or a number of lessons from a date (home). Remaining = total minus taught lessons and paid (forfeited) absences in the package range; nothing is stored per lesson.

### teacher_assignments
`id, teacher_id, student_id, valid_from DATE, valid_to DATE NULL, created_by (WP user id), created_at`
Index `(teacher_id, valid_from)`, `(student_id)`. Only admin writes. A teacher "sees" a student while an assignment is valid, or for the lessons where they are `actual_teacher_id` (substitutes).

### teacher_rates
`id, teacher_id, price_30_minor, price_45_minor, price_60_minor, price_trial_minor, currency, note, valid_from, valid_to NULL, created_at`
Price per lesson length plus a trial price (UX handoff). The rate for a lesson is the row valid on the lesson date. Closed payroll keeps its snapshot in `payroll_items`.

### schedules (recurring rules)
`id, student_id, teacher_id, weekday (1=Mon..7=Sun, ISO), start_time TIME, end_time TIME, valid_from DATE, valid_to DATE NULL, is_active, created_at, updated_at`
Index `(teacher_id, weekday)`, `(student_id, weekday)`. Editing a rule never touches existing lessons. A changed rule is "close the old rule (`valid_to`) + create a new one", so history stays readable.

### no_teaching_days
`id, region_code (e.g. CH-ZH), kind (public_holiday|school_vacation|closure), name, date_from DATE, date_to DATE, school_year NULL (e.g. 2026/27), source (manual|import), source_ref NULL, created_at, updated_at`
Index `(region_code, date_from, date_to)`; unique `(region_code, source, source_ref)` for import dedup. Generation skips any date covered by a row of the configured region.

### lessons (concrete occurrences)
| column | note |
|---|---|
| `id` | also the base of the ICS UID |
| `schedule_id NULL` | NULL for makeup/manual lessons |
| `occurrence_date DATE NULL` | the **original** date from the rule; never changes, even when the lesson is moved |
| `student_id` | |
| `scheduled_teacher_id` | from the rule; never changed by substitution |
| `actual_teacher_id` | changed **only** by an approved substitution |
| `lesson_date, start_time, end_time` | actual local date/time; changed by a move |
| `status` | `scheduled, completed, not_attended, cancelled` |
| `cancellation_reason_id NULL`, `cancellation_source NULL` | source: `child, parent, teacher, school, other` |
| `is_makeup`, `replacement_for_lesson_id NULL` | makeup chain; the original row is never overwritten |
| `is_trial` | trial lesson, paid at the teacher's trial price |
| `payroll_status` | `pending, payable, non_payable, included, locked` |
| `ics_sequence INT` | incremented on every change visible in the calendar |
| `created_at, updated_at` | |

- **Idempotency:** `UNIQUE (schedule_id, occurrence_date)`. Re-running generation cannot duplicate, and a moved lesson (different `lesson_date`, same `occurrence_date`) is still recognised as already generated. MySQL allows multiple NULLs, so makeup lessons are not affected.
- Indexes: `(actual_teacher_id, lesson_date)`, `(scheduled_teacher_id, lesson_date)`, `(student_id, lesson_date)`, `(lesson_date)`, `(payroll_status)`, `(replacement_for_lesson_id)`.
- Attendance has no separate table: it is the lesson's status + reason, and every change is written to `audit_log` with old/new values (covers "who/when, old/new state/reason").

### cancellation_reasons
`id, code (UNIQUE), applies_to (not_attended|cancelled|both), payroll_rule (non_payable|payable|threshold), threshold_count NULL, threshold_window NULL, labels JSON NULL, is_active, sort_order`
Defaults (seeded by migration v2, existing rows kept): `child_absent` (threshold), `cancelled_by_parent` (threshold), `cancelled_by_teacher` (non_payable), `other` (non_payable). `threshold` leaves the lesson `pending` for payroll, which applies the school/studio makeup limit; `payable`/`non_payable` decide at once. Admin can change `payroll_rule` and `is_active`. Built-in codes get labels from gettext; admin-added reasons store per-locale labels in `labels` (open question Q6).

### lesson_notes
`id, lesson_id, teacher_id, body TEXT, created_at, updated_at`. Unique `(lesson_id, teacher_id)`: one note per teacher per lesson. Separate from lesson metadata and payroll.

### requests (teacher requests incl. substitutions)
`id, teacher_id, type (substitution|lesson_issue|schedule_change|other), lesson_id NULL, message TEXT, status (requested|approved|rejected|cancelled|resolved), proposed_teacher_id NULL, assigned_teacher_id NULL, resolved_by NULL (WP user id), resolved_at NULL, resolution_note NULL, created_at, updated_at`
Index `(teacher_id, status)`, `(status)`, `(lesson_id)`. Substitution state "NONE" = no open substitution request for the lesson. At most one open substitution request per lesson (checked in the service). MASTER.md's separate `substitution_requests` entity is merged here because a substitution is one request type.

### generation_issues
`id, schedule_id, occurrence_date, issue (teacher_collision|student_collision), conflicting_lesson_id NULL, created_at, resolved_at NULL`
Unique `(schedule_id, occurrence_date, issue)`. Generation does not create a conflicting lesson; it records the issue for the admin dashboard (open question Q7).

### payroll_periods
`id, period CHAR(7) UNIQUE (YYYY-MM), status (open|locked), locked_at, locked_by, unlocked_at NULL, unlocked_by NULL, created_at`

### payroll_items
`id, payroll_period_id, lesson_id (UNIQUE), teacher_id, duration_minutes, rate_minor, amount_minor, currency, basis (completed|payable_cancellation|makeup|substitution), created_at`
Snapshot written when a period is locked; recomputed only after an audited unlock.

### sessions
`id, teacher_id, token_hash CHAR(64) UNIQUE, created_at, last_seen_at, expires_at, revoked_at NULL, user_agent VARCHAR(255) NULL`
The raw token lives only in the cookie. The CSRF token is derived from it (HMAC), so it needs no column. See [03-authentication.md](03-authentication.md).

### login_attempts
`id, key_hash CHAR(64) UNIQUE (hash of username or IP), failures, window_started_at, locked_until NULL`
A table rather than transients, because the object cache may evict entries.

### calendar_feeds
As in [19-calendar-ics.md](19-calendar-ics.md): `id, teacher_id, token_hash UNIQUE, token_encrypted NULL (open question Q1), is_active, created_at, last_used_at, revoked_at NULL`.

### notifications
`id, recipient_type (teacher|admin), recipient_id, event (substitution_requested|substitution_approved|...), params JSON, read_at NULL, created_at`
Stores the event code + parameters, not text, so it renders in the recipient's language at read time.

### audit_log
`id, actor_type (admin|teacher|system), actor_id NULL, action, entity_type, entity_id NULL, metadata JSON, created_at`
Index `(entity_type, entity_id)`, `(created_at)`. Never stores passwords, raw tokens or session ids.

## Settings

One option `academy_manager_settings` (array): region code, generation horizon (default 12 months), supported locales, fallback locale, session lifetime, ICS cancellation policy, login rate-limit values. MASTER.md's `settings` entity maps to this option; a table is unnecessary.
