# Test Strategy

Academy Manager is written specifically for WordPress 7.0+ and PHP 8.3+.

Testing is mandatory for every change.

## Test layers

1. Static checks: PHP syntax, coding standards/lint, Composer validation and frontend lint where configured.
2. Unit tests: domain services, validators, repositories and calculations.
3. WordPress integration tests: real WordPress test environment and test database.
4. REST/API tests: validation, authentication, authorization and error handling.
5. Security tests: deliberate cross-teacher access and privilege-escalation attempts.
6. Calendar tests: RFC 5545 formatting, stable UIDs, escaping, substitutions, cancellations, timezone and DST.
7. Regression tests: every bug fix gets a regression test.

## CI baseline

At minimum:
- WordPress 7.0 + PHP 8.3
- current WordPress 7.x + PHP 8.3
- latest supported WordPress + PHP 8.3
- newer supported PHP versions when available

## Development rule

After every code modification:
1. run the smallest relevant test set
2. fix failures
3. run the complete affected-feature suite
4. run the full suite before marking the task complete
5. report the result

Claude Code must never silently skip tests because a change appears small.

## Reference

Use `kalich5/skaut-drive-documents` as inspiration for repository-specific test organization where useful, together with current WordPress PHPUnit practices.
