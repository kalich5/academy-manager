# Testing

Unit, integration and security tests. Explicitly test cross-teacher access, payroll isolation, substitution permissions, disabled sessions, calendar exclusion, idempotent generation and DST.

## Supported baseline

- WordPress 7.0+
- PHP 8.3+

PHP 8.3 is the minimum target and WordPress 7.0 is the minimum supported WordPress version.

## Mandatory test discipline

Every code change requires PHP lint, relevant unit tests, relevant WordPress integration tests, and security tests for security-sensitive changes. The full suite is required before feature completion.

CI runs on every push and pull request.

## Reference repository

Use `kalich5/skaut-drive-documents` as a practical reference for test organization and conventions where useful. Do not copy unrelated logic.

## Required security regression tests

Include explicit tests for teacher-to-teacher isolation, payroll isolation, REST authorization, session security, CSRF protection and private iCal token isolation.
