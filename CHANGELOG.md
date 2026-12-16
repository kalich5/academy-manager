# Changelog

## Unreleased

Initial Claude Code project specification.

## Added
- Phase 0 design docs: architecture, database/ER model, authentication, authorization/API, security, open questions.
- Phase 1 foundation: plugin bootstrap with own PSR-4 autoloader, all custom tables via versioned dbDelta migration, settings option with typed defaults, supported teacher locales with Czech fallback, text domain loading.
- PHPUnit unit + WordPress integration tests, PHPCS (WordPress-Extra) and GitHub Actions CI.
- Phase 2 authentication: teacher login (`POST /auth/login`), logout and `GET /me` under `/wp-json/academy-manager/v1`; hashed session tokens in an HttpOnly/Secure/SameSite=Strict cookie with sliding expiry; session-bound CSRF header; login rate limiting per username and IP; audit log writer; `no-store`/`noindex` headers on all plugin REST responses; security regression tests.
- Private per-teacher iCal/ICS calendar subscription specification.
- Stable lesson UIDs, substitution-aware feeds, cancellation semantics, timezone/DST rules and PWA calendar controls.

- WordPress 7.0+ and PHP 8.3+ are now the project baseline; tests are mandatory after every code change, with CI and security regression coverage.
