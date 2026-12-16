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
- Private per-teacher iCal/ICS calendar subscription specification.
- Stable lesson UIDs, substitution-aware feeds, cancellation semantics, timezone/DST rules and PWA calendar controls.

- WordPress 7.0+ and PHP 8.3+ are now the project baseline; tests are mandatory after every code change, with CI and security regression coverage.
