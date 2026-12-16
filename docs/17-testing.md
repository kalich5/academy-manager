# Testing

Unit, integration and security tests. Explicitly test cross-teacher access, payroll isolation, substitution permissions, disabled sessions, calendar exclusion, idempotent generation and DST.

## Supported baseline

- WordPress 7.0+
- PHP 8.3+

PHP 8.3 is the minimum target and WordPress 7.0 is the minimum supported WordPress version.

## Mandatory test discipline

Every code change requires PHP lint, relevant unit tests, relevant WordPress integration tests, and security tests for security-sensitive changes. The full suite is required before feature completion.

CI runs on every push and pull request.

## How to run

```bash
composer install
vendor/bin/phpunit --testsuite unit          # pure PHP, no WordPress or database needed
composer phpcs                               # WordPress coding standards

# Integration tests need MySQL and the WordPress test library:
bash bin/install-wp-tests.sh wordpress_test root root 127.0.0.1 7.0
WP_TESTS_DIR=/tmp/wordpress-develop/tests/phpunit vendor/bin/phpunit
```

CI (`.github/workflows/ci.yml`) runs lint + PHPCS, then the full suite on WP 7.0 + PHP 8.3, latest WP + PHP 8.3 and 8.4, and latest WP + PHP 8.5 (allowed to fail until PHPUnit 9.6 is confirmed on 8.5). WordPress 7.x test tooling uses PHPUnit 9.6 with `yoast/phpunit-polyfills` ^1.1.

## Reference repository

Use `kalich5/skaut-drive-documents` as a practical reference for test organization and conventions where useful. Do not copy unrelated logic.

## Required security regression tests

Include explicit tests for teacher-to-teacher isolation, payroll isolation, REST authorization, session security, CSRF protection and private iCal token isolation.
