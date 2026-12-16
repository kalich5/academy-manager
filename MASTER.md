# Academy Manager — Project Identity

This project is named **Academy Manager**.

Canonical technical identifiers:
- Project name: `Academy Manager`
- Plugin slug: `academy-manager`
- Plugin directory: `wp-content/plugins/academy-manager/`
- Main plugin file: `academy-manager.php`
- Text domain: `academy-manager`
- PHP namespace: `AcademyManager`
- GitHub repository: `kalich5/academy-manager`

These identifiers are canonical. Claude Code must not introduce `teaching-manager` as a new plugin slug, namespace, text domain, directory or repository name.

# Academy Manager — Master Specification for Claude Code

## Project identity

- Project: Academy Manager
- GitHub: `kalich5/academy-manager`
- Repository: `https://github.com/kalich5/academy-manager`
- Plugin slug: `academy-manager`
- Plugin directory: `wp-content/plugins/academy-manager/`
- Main plugin file: `academy-manager.php`
- Text domain: `academy-manager`
- PHP namespace: `AcademyManager`
- Final install ZIP: `academy-manager.zip`
- Repository root is the plugin root.
- Never create `academy-manager/academy-manager/`.

## Mission

Build a production-quality custom WordPress plugin for approximately 5 teachers and 50 students. It must run on WordPress.com without a VPS or separate backend.

Use WordPress/PHP, `$wpdb`, custom tables, REST API, WordPress admin, WP Cron, WordPress localization and a custom teacher PWA.

Do not use PostgreSQL, Firebase, Supabase, a separate backend, plaintext passwords, or WordPress accounts for every teacher.

## First instruction to Claude Code

Before implementation:

1. Inspect the entire repository and existing work.
2. Do not overwrite existing work blindly.
3. Create/update the documentation structure.
4. Produce the architecture, database/ER model, API and security plan.
5. Identify ambiguities instead of silently inventing business rules.
6. Implement in phases.
7. Test after each phase.
8. Keep documentation synchronized with code.

## Documentation

Maintain:

```text
docs/
├── MASTER.md
├── 01-architecture.md
├── 02-database.md
├── 03-authentication.md
├── 04-authorization.md
├── 05-localization.md
├── 06-calendar.md
├── 07-scheduling.md
├── 08-lessons.md
├── 09-attendance.md
├── 10-substitutions.md
├── 11-teacher-requests.md
├── 12-pwa.md
├── 13-payroll.md
├── 14-notifications.md
├── 15-security.md
├── 16-privacy.md
├── 17-testing.md
└── 18-deployment.md
```

## Multilingual system — mandatory from V1

Supported teacher languages:

- Czech `cs`
- Polish `pl`
- Slovak `sk`
- German `de`
- English `en`

Each teacher has a `language` property. Example:

```text
Anna   → cs
Kasia  → pl
Petra  → sk
Maria  → de
Emily  → en
```

The teacher PWA automatically uses the teacher's configured language after login. Admin can change it.

Teacher language is independent of WordPress/admin language.

Use WordPress gettext/localization. Every user-facing string must be translatable. Do not hardcode UI strings in PHP or JavaScript.

Prepare translations/resources for:

```text
languages/
├── academy-manager-cs_CZ.po
├── academy-manager-cs_CZ.mo
├── academy-manager-pl_PL.po
├── academy-manager-pl_PL.mo
├── academy-manager-sk_SK.po
├── academy-manager-sk_SK.mo
├── academy-manager-de_DE.po
└── academy-manager-en_US.po
```

Use the proper WordPress translation workflow. Czech is the fallback.

Translate the entire UI: login, menus, dashboard, calendar, students, lessons, attendance, cancellations, substitutions, requests, approvals, notes, notifications, errors, confirmations, settings, PWA and future emails.

Architecture must allow adding more languages without code changes.

## Authentication

Admin uses normal WordPress authentication.

Teachers are NOT WordPress users. They are custom plugin accounts.

Teacher record includes at least:

- ID
- username
- password hash
- first name
- last name
- language
- active/inactive
- timestamps

Use secure password hashing. Never store plaintext passwords.

Use secure HTTPS-only, HttpOnly, SameSite sessions/cookies, expiration, logout/revocation, disabled-account handling, brute-force/rate limiting and generic login errors.

## Teachers and students

Students store minimum necessary data:

- ID
- first name
- last name
- active/inactive
- timestamps

Do not collect address, date of birth, parent contact details or health data unless explicitly required later.

Teacher-student assignments use a separate table and should support historical `valid_from` / `valid_to`. Teachers cannot change their own assignments; admin can.

## Recurring schedules

A recurring schedule is a rule, not a lesson.

Example:

```text
Emma → Anna → Monday → 16:00–16:45
```

Store student, scheduled teacher, weekday, local start/end, validity dates and active state.

Use WordPress timezone configuration. Recurring local time such as Monday 16:00 must remain 16:00 through DST changes.

## Holidays, public holidays and school vacations

Critical rule:

**Holiday/vacation means NO TEACHING.**

Therefore no concrete lesson is generated during:

- public holidays
- school vacations
- configured school closures/special no-teaching days

No attendance, cancellation or payroll record is created for those dates.

Calendar must support country, region/canton/state and school year. Initial target: Switzerland / Zürich, but architecture must support other regions.

External calendar data must be cached locally in plugin DB. Normal UI must not depend on a live API every time.

## Concrete lessons

A concrete lesson is a historical occurrence generated from a recurring schedule.

Keep separate:

- `scheduled_teacher_id`
- `actual_teacher_id`

Include at least:

- student
- scheduled teacher
- actual teacher
- date
- local start/end
- lesson status
- cancellation reason/source
- note
- makeup/replacement relation
- `is_makeup`
- payroll status
- timestamps

Changing a recurring schedule must never rewrite historical lessons.

## Lesson generation

Default horizon: 12 months, configurable.

Generation must be:

- idempotent
- duplicate-safe
- timezone-aware
- holiday-aware
- collision-aware

Future unprocessed lessons may be regenerated when explicitly allowed. Never rewrite processed/past lessons or closed payroll.

## Individual lesson exceptions

Admin can move/change one concrete lesson without changing the recurring rule.

Example: regular Monday 16:00, one occurrence moved to Thursday 17:00.

Keep audit history.

## Collision detection

Detect overlaps for the same teacher and same student.

Check on:

- schedule creation/change
- lesson generation
- moving a lesson
- substitution approval
- makeup creation

Do not silently create conflicts.

## Attendance

Teacher mobile flow:

- ODUČENO
- NEODUČENO

If not taught, select a configurable reason:

- child absent
- cancelled by parent
- cancelled by teacher
- other

Teacher does not manually enter start/end in V1.

Audit who/when changed attendance and old/new state/reason.

## Cancellations and payroll rules

Keep separate:

### Lesson status
Examples: scheduled, completed, not_attended, cancelled.

### Payroll status
Examples: pending, payable, non_payable, included, locked.

Support:

- cancelled without payment
- configurable repeated-cancellation rule that can eventually become payable
- teacher cancellation with replacement
- child absence
- parent cancellation
- school cancellation

The exact threshold/payment rules must be configurable, never hardcoded.

## Teacher substitution

Teacher can initiate a substitution request. Teacher cannot finalize it.

Example:

Anna cannot teach Emma on 15.12. Anna chooses “Nemohu učit / Požádat o zástup” and may propose Petr.

Admin sees the request and can:

- approve proposed substitute
- reject
- choose another substitute
- resolve without substitute where appropriate

Only admin approval changes `actual_teacher_id`.

Statuses:

```text
NONE
REQUESTED
APPROVED
REJECTED
CANCELLED
```

After approval the substitute sees the lesson in their PWA.

Collision detection is mandatory before approval.

## Makeup lessons

A makeup/replacement lesson is a new concrete lesson:

```text
is_makeup = true
replacement_for_lesson_id = original lesson ID
```

Never overwrite the original. Both remain in history.

## Teacher requests

Generic requests for:

- substitution
- lesson issue
- schedule change
- other admin request

Fields:

- teacher
- type
- lesson nullable
- message
- status
- timestamps
- resolved_by

Teachers see their own requests; admin sees/resolves all.

## Notes

Teacher can add a short lesson note, e.g. what was practiced or homework. Keep notes separate from system metadata and payroll.

## PWA

Mobile-first PWA for iPhone and Android.

Screens:

1. Login
2. Today
3. Schedule
4. Lesson detail
5. Attendance
6. Substitution request
7. Notes
8. Profile

Workflow:

`Open → see → teach → click → done`

Online-first in V1. No full offline sync, but architecture should allow it later.

Teacher PWA must only receive authorized data and must use the teacher's language.


## Calendar subscription / iCal / ICS — mandatory

Each teacher must be able to subscribe to their own Academy Manager calendar from Apple Calendar, Google Calendar, Outlook or another standards-compatible calendar application.

### Personal ICS feed

Every teacher gets a private, unique ICS subscription URL.

Example UI:

```text
Můj kalendář
[ Přidat do kalendáře ]
[ Kopírovat odkaz ]
[ Vygenerovat nový odkaz ]
```

The feed must contain only lessons the authenticated teacher is authorized to see.

Do not use a predictable teacher ID in the public URL.

Use a cryptographically random, sufficiently long subscription token. Store only a secure representation of the token where practical.

Example concept:

```text
/academy-manager/calendar/ics/<random-secret-token>.ics
```

The token acts as a private bearer credential. If a teacher regenerates the calendar link, the previous token must immediately become invalid.

### Calendar contents

The ICS feed should be based on concrete lesson records, not only recurring schedule rules.

It must reflect:

- normal scheduled lessons
- moved individual lessons
- approved substitutions
- makeup/replacement lessons
- cancelled lessons according to the chosen calendar policy
- future schedule changes

Each concrete lesson must have a stable iCalendar `UID`, so moving/updating a lesson updates the existing calendar event instead of creating a duplicate.

Use correct:

- `UID`
- `DTSTART`
- `DTEND`
- `DTSTAMP`
- `SUMMARY`
- `DESCRIPTION` where appropriate
- timezone information
- escaping according to RFC 5545

Do not expose unnecessary personal information in the ICS feed.

### Holidays and vacations

Public holidays, school vacations and configured no-teaching days must not appear as lessons.

There should be no fake "cancelled lesson" event for a school vacation unless this is explicitly added as a future configurable feature.

### Substitution behavior

When a substitution is approved:

- the substitute's ICS feed must contain the lesson
- the original teacher's future ICS feed must no longer present that lesson as their active teaching assignment, according to the configured calendar policy
- the lesson's `scheduled_teacher_id` and `actual_teacher_id` remain distinct in the database

When a substitution is rejected, no unauthorized change should appear in the teacher calendar.

### Cancellation behavior

Design ICS cancellation behavior carefully.

The system should distinguish between:

1. lesson does not exist because it falls during a holiday/vacation
2. lesson exists but was cancelled
3. lesson exists and has been moved
4. lesson has a replacement/makeup lesson

For already-published calendar events, use stable UIDs and appropriate iCalendar update semantics.

The exact visual behavior of cancelled events may vary by calendar client, so document the chosen policy.

### Timezone and DST

ICS output must use the configured WordPress/site timezone and correct timezone definitions.

A recurring local lesson at 16:00 must remain at 16:00 local time through daylight-saving transitions.

Do not blindly output server UTC times without correct timezone semantics.

### Platform baseline and mandatory testing

Academy Manager is intentionally written for **WordPress 7.0 or newer** and **PHP 8.3 or newer**.

PHP 8.3 is the minimum development/runtime target. WordPress 7.0 is the minimum supported WordPress version.

### Mandatory tests after every change

**Every code change must be followed by tests.** A task is not complete merely because the code looks correct.

After each implementation change:
1. run PHP syntax/lint checks
2. run relevant unit tests
3. run relevant WordPress integration tests
4. run security/authorization tests when applicable
5. run the full suite before feature completion
6. report exact commands and results

CI must run on every push and pull request.

### Required coverage

Tests must cover activation/deactivation, database upgrades, repositories/services, schedules, lesson generation/idempotency, holidays, moves, attendance, cancellations, substitutions, makeup lessons, collision detection, payroll/locking, iCal/ICS, timezone/DST, localization, REST validation, teacher authorization, admin authorization, sessions, CSRF, rate limiting, token revocation, privacy and audit logging.

### Mandatory authorization regression tests

Prove that:
- Teacher A cannot read or modify Teacher B's students or lessons
- teachers cannot access payroll data
- teachers cannot access another teacher's requests/notifications
- teachers cannot change their own assignments
- REST ID manipulation cannot bypass authorization
- invalid/revoked iCal tokens cannot access another teacher's calendar
- teacher accounts cannot perform admin-only operations

### Reference repository

For test structure and practical conventions, Claude Code should inspect **`kalich5/skaut-drive-documents`** and use it as a reference where useful. Do not blindly copy unrelated architecture or logic.

Also follow current WordPress PHPUnit and Composer-based testing practices.

### CI baseline

The CI matrix must include:
- WordPress 7.0 + PHP 8.3
- current WordPress 7.x + PHP 8.3
- latest supported WordPress + PHP 8.3
- newer supported PHP versions when available

The minimum required green combination is **WordPress 7.0 + PHP 8.3**.


## API/security

The ICS endpoint is a special read-only endpoint authenticated by the private subscription token rather than the normal teacher session.

Requirements:

- HTTPS only
- long cryptographically random token
- token revocation
- token regeneration
- no predictable IDs
- no teacher ID enumeration
- no access to another teacher's feed
- rate limiting where practical
- no sensitive data in URLs, SUMMARY or DESCRIPTION
- appropriate cache headers
- prevent accidental public indexing where applicable

Do not log the raw private ICS token.

### PWA integration

The teacher PWA must include a dedicated calendar section.

It should show:

- calendar subscription status
- add/copy subscription link
- regenerate subscription link
- short instructions for Apple Calendar, Google Calendar and Outlook

The instructions must be localized into all supported teacher languages:

- Czech
- Polish
- Slovak
- German
- English

### Future extensibility

Design the calendar subscription service so it can later support:

- separate student/parent calendars
- multiple calendar feeds
- calendar colors/categories
- filtered feeds
- downloadable `.ics` files
- additional calendar providers

Do not implement parent access in V1 unless explicitly requested.


## API

Version REST API under:

```text
/api/v1/
```

Use separate admin/teacher endpoints.

Teacher-scoped endpoints should include patterns such as:

```text
/me
/me/students
/me/lessons
/me/requests
/me/notifications
```

Never return all records and filter client-side.

Every request requires server-side authorization and input validation.

Teacher changing an ID in the request must not grant access; return 403/appropriate denial.

## Admin dashboard

Show:

- today's lessons
- teachers
- students
- pending substitutions
- unresolved attendance
- collisions
- schedule issues
- calendar status
- payroll status

Keep it simple.

## Payroll

Admin-only. Teachers never see rates, amounts or other teachers' payroll.

Prepare rate fields:

- remuneration type
- rate for 45 min
- rate for 60 min
- note

Payroll is calculated from actual concrete lessons, not recurring schedules.

Include actual teacher, payable cancellations, substitutions, makeup lessons, duration/rate and monthly period.

Support monthly close/lock and explicit audited admin unlock.

Keep exact remuneration/export rules configurable.

## Notifications

Prepare in-app notification infrastructure and future Web Push/email.

Events:

- new substitution request
- approved/rejected substitution
- lesson change
- schedule change
- request resolution

Notification language follows recipient language.

## Security and privacy

Mandatory:

- secure password hashing
- HttpOnly/SameSite cookies
- CSRF protection
- rate limiting
- strict REST permission callbacks
- server-side authorization on every API request
- prepared SQL
- validation
- escaping
- audit log

Teacher A must never access teacher B's students, lessons, requests, notes or payroll.

Collect minimum necessary data. Prefer deactivation/soft delete. Prepare future export, deletion, retention and anonymization.

## Audit log

Audit important actions including:

- security events as appropriate
- teacher/student changes
- assignments
- schedule changes
- lesson changes
- attendance changes
- substitution approval/rejection
- payroll close/unlock

Record actor, action, entity, entity ID, timestamp and structured metadata.

## Database

Use custom tables with `$wpdb->prefix`.

Expected entities:

- teachers
- students
- teacher_assignments
- recurring_schedules
- lessons
- attendance
- substitution_requests
- teacher_requests
- calendar_events
- teacher_rates
- payroll
- payroll_items
- sessions
- notifications
- audit_log
- settings

Do not blindly copy this list. Design the normalized schema, indexes and migrations and document them. Produce an ER diagram/Mermaid ER diagram before implementation.

## Project structure

```text
academy-manager/
├── academy-manager.php
├── uninstall.php
├── readme.txt
├── README.md
├── CHANGELOG.md
├── LICENSE
├── .gitignore
├── docs/
├── src/
│   ├── Plugin.php
│   ├── Database/
│   ├── Models/
│   ├── Repositories/
│   ├── Services/
│   ├── REST/
│   ├── Auth/
│   ├── Authorization/
│   ├── Calendar/
│   ├── Scheduling/
│   ├── Lessons/
│   ├── Attendance/
│   ├── Substitutions/
│   ├── Payroll/
│   ├── Notifications/
│   └── Audit/
├── admin/
│   ├── views/
│   ├── css/
│   └── js/
├── teacher/
│   ├── views/
│   ├── css/
│   └── js/
├── assets/
│   ├── icons/
│   └── images/
├── languages/
└── tests/
    ├── Unit/
    ├── Integration/
    └── Security/
```

Use `$wpdb->prefix`, never hardcode `wp_`.

Use migrations/versioning.

## Development phases

0. Analysis: inspect repo, architecture, DB, API, security, ambiguities.
1. Foundation: bootstrap, DB/migrations, settings, localization.
2. Authentication.
3. Teachers, students, assignments, language.
4. Calendar, holidays, schedules, generation, collisions.
5. Lessons, attendance, notes, exceptions.
6. Substitutions, requests, makeup lessons.
7. Teacher PWA.
8. Payroll.
9. Notifications.
10. Security, QA, documentation, deployment.

Test after every phase.

## Testing

Unit/integration/security tests must cover authentication, authorization, API, calendar, generation, lessons, attendance, substitutions, payroll and localization.

Especially verify:

- teacher A cannot access teacher B data
- teacher cannot access payroll
- teacher cannot approve own substitution
- teacher cannot directly change actual teacher
- disabled accounts cannot authenticate
- invalid sessions are rejected
- CSRF is rejected
- holiday/vacation dates generate no lessons
- repeated generation creates no duplicates
- DST does not move local recurring times

## Installation ZIP

Final ZIP must install through WordPress admin:

`Plugins → Add New → Upload Plugin → academy-manager.zip`

Correct:

```text
academy-manager/
    academy-manager.php
    ...
```

Incorrect:

```text
academy-manager/
    academy-manager/
        academy-manager.php
```

## Acceptance criteria

The implementation is complete only when:

1. Admin can create teachers.
2. Each teacher can use CS/PL/SK/DE/EN.
3. Teacher login works without a WordPress account.
4. PWA automatically uses teacher language.
5. Admin can create students and assignments.
6. Recurring schedules work.
7. Holidays/vacations create no lessons.
8. Historical lessons survive schedule changes.
9. Individual lesson changes do not change recurring rules.
10. Attendance works.
11. Cancellation reasons work.
12. Cancellation/payroll rules are configurable.
13. Teacher can request substitution.
14. Admin approves/rejects/selects substitute.
15. Actual teacher changes only after approval.
16. Makeup lessons preserve original history.
17. Collision detection works.
18. Teacher sees only authorized data.
19. Payroll is admin-only.
20. All five languages are supported.
21. All UI strings are translatable.
22. Security/authorization tests pass.
23. Plugin ZIP installs correctly.
24. Documentation matches implementation.

Build for real use, not just a demo. When requirements are ambiguous, document the ambiguity and choose the safest configurable design rather than hardcoding an assumption.

## Decisions from the UX handoff (2026-12-16) — these override the sections above

Source: `docs/ux/README.md` (screens in `docs/ux/screens/`, confirmed business rules). Visual style, screens and texts follow `docs/ux/`.

1. **A teacher sees their own amounts.** The teacher's monthly report (`MojeHodiny`) shows their own lessons with amounts and total, and their own rates in the table footer. Never another teacher's report or rates. The "My students" screen shows no amounts. This replaces "Teachers never see rates, amounts" in the Payroll section; admin-only remains for everything else in payroll (other teachers, closing, export).
2. **Per-teacher rates:** price per lesson for 30, 45 and 60 minutes, plus a separate trial-lesson price (independent of length), each rate set valid from a date. Price of a lesson = the teacher's rate for its length valid on the lesson date (not pro-rata). Closed months are never recalculated; rate changes are audited.
3. **Lesson type "trial"** (zkušební lekce) in addition to taught, substitution and paid cancellation.
4. **Student mode:** `school_studio` or `home`.
   - school/studio: 1 makeup per semester per weekly lesson (2 lessons a week = 2 makeups). After the entitlement is used, further absences are not made up: the lesson is forfeited from the prepaid lessons and paid to the teacher ("paid cancellation").
   - home: always by agreement with the parent; no automatic limit.
   - A lesson cancelled by the teacher and made up later does not count against the student's limit.
5. **Prepaid lessons:** all students prepay — school/studio per semester, home per number of lessons. The system tracks remaining lessons and warns at 2 or fewer remaining and when the makeup limit is used up. Teachers see this status for their own students.
6. **Semesters:** the admin enters semester dates at the start of each school year and confirms at the start of each semester which students continue.
7. Lesson lengths are 30, 45 or 60 minutes.
