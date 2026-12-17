# Changelog

## Unreleased

Initial Claude Code project specification.

## Added
- Phase 0 design docs: architecture, database/ER model, authentication, authorization/API, security, open questions.
- Phase 1 foundation: plugin bootstrap with own PSR-4 autoloader, all custom tables via versioned dbDelta migration, settings option with typed defaults, supported teacher locales with Czech fallback, text domain loading.
- PHPUnit unit + WordPress integration tests, PHPCS (WordPress-Extra) and GitHub Actions CI.
- Phase 2 authentication: teacher login (`POST /auth/login`), logout and `GET /me` under `/wp-json/academy-manager/v1`; hashed session tokens in an HttpOnly/Secure/SameSite=Strict cookie with sliding expiry; session-bound CSRF header; login rate limiting per username and IP; audit log writer; `no-store`/`noindex` headers on all plugin REST responses; security regression tests.
- UX handoff saved in `docs/ux/`; its business decisions recorded in MASTER.md (teacher sees own amounts, per-teacher 30/45/60/trial prices, student mode, semester makeup limit, prepaid lessons). Schema: `students.mode`, per-length prices in `teacher_rates`, `lessons.is_trial`.
- Phase 3 backend: admin REST for teachers (create, edit, deactivate → sessions end, password reset), students (with mode) and dated teacher-student assignments with overlap check; teacher `PATCH /me` password change and `GET /me/students`; audit of all changes; isolation tests.
- Phase 4: recurring rules (weekday, local time, 30/45/60 min, validity; assignment must cover the rule; teacher/student collisions rejected), manually entered holidays/vacations/closures for the configured region, and lesson generation (daily WP-Cron + admin "Run now", 12-month horizon, idempotent via unique key, skips no-teaching days, records collisions in `generation_issues` instead of creating them, lock against parallel runs). Ending a rule or adding a no-teaching day removes only untouched future lessons.
- Phase 5: teacher lessons (`/me/lessons`, detail, attendance taught / not taught with reason only after the lesson start, own note), admin lesson list, one-off and trial lessons, moving one occurrence (rule and occurrence_date untouched; length, holiday, collision and locked-month checks), admin status/cancellation with source. Configurable cancellation reasons seeded by migration v2; payroll status follows from the reason's rule. Every change audited with old/new values; locked payroll months are read-only; teacher responses carry no payroll fields.
- Phase 7 (moved ahead) teacher PWA at `/academy-manager/app/` per `docs/ux`: login, Today with taught / not-taught buttons, reason form, recorded screen with note, week view, lesson detail with the previous note, notes, profile with language switch and password change, my students. Public `GET /i18n/{locale}` with gettext texts; teacher REST responses in the teacher's language; Czech, Polish, Slovak and German translations; `bin/i18n.php` to build `.pot` / `.l10n.php` without wp-cli.
- Phase 6: teacher requests (substitution with a proposed colleague, cancel and make up later, other) with withdrawal; admin approve (optionally another substitute, collision-checked) / reject; only approval changes the actual teacher; makeup lessons as new lessons linked to the original. PWA Substitute screen. PWA asset URLs now change with every asset change.
- Phase 8: teacher rates (30/45/60/trial, valid from a date), semesters and prepaid packages (migration v3), semester makeup limit for school/studio (1 per weekly lesson; further absences paid to the teacher), admin decision for home absences, monthly payroll report per teacher, close with snapshot and lock, audited unlock, CSV export. PWA "My hours" (own lessons and amounts) and makeup/prepaid status on "My students".
- Phase 9: in-app notifications for teachers and admin (requests, approvals, substitutions, moved/cancelled lessons, schedule changes), stored as events and rendered in the reader's language; optional admin email on new requests. PWA notifications screen and unread card on Today.
- ICS calendar: private per-teacher feed with hashed token, regenerate/revoke, substitution-aware cancellations, ETag; PWA calendar screen with Apple/Google/Outlook steps.
- WP admin screens per `docs/ux`: Overview, Schedule and lessons (week grid, lesson panel: move, status, makeup, absence decision; regular lessons; one-off/trial; generation), Substitutions and requests, Payroll (close/reopen, problems, CSV/Excel), Teacher reports (print, Excel), Teacher rates, Students and packages, Makeup rules with editable absence reasons, Teachers (language, password, sign out everywhere, revoke calendar, deactivate), Holidays, Settings with semesters and the change log.
- Excel (.xlsx) payroll export without external libraries; admin overview, settings, audit-log and session-revoke endpoints.
- ZIP build via `git archive` (`.gitattributes`), WordPress.com install steps in `docs/18-deployment.md`.
- Private per-teacher iCal/ICS calendar subscription specification.
- Stable lesson UIDs, substitution-aware feeds, cancellation semantics, timezone/DST rules and PWA calendar controls.

- WordPress 7.0+ and PHP 8.3+ are now the project baseline; tests are mandatory after every code change, with CI and security regression coverage.
