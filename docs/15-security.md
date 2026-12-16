# Security

Status: Phase 0 design. Details: [03-authentication.md](03-authentication.md), [04-authorization.md](04-authorization.md), [19-calendar-ics.md](19-calendar-ics.md).

## Threats and controls

| Threat | Control | Regression test (tests/Security) |
|---|---|---|
| Teacher A reads/changes Teacher B's lessons or students by changing an ID | identity from session only; SQL scoped by teacher; object check in policy | `TeacherIsolationTest` (lessons, students, notes, attendance with foreign IDs → 404/403) |
| Teacher reads another teacher's payroll or rates | own report/rates only (UX handoff decision 1), scoped by session teacher id; explicit response field lists | `PayrollIsolationTest` (teacher A never sees teacher B amounts/rates; `MojiZaci` data has no amounts; admin routes → 401/403) |
| Teacher reads another teacher's requests/notifications | scoped queries | `RequestIsolationTest`, `NotificationIsolationTest` |
| Teacher approves own substitution / sets actual teacher | no such teacher route; service refuses a non-admin actor | `SubstitutionPrivilegeTest` |
| Teacher changes own assignments/schedules | admin-only routes | `AdminOnlyOperationsTest` (every `/admin/*` route with a teacher session → 401/403) |
| Stolen/forged session | 256-bit random token, hash stored, HttpOnly/Secure/SameSite, expiry, revocation | `SessionTest` (expired, revoked, unknown, inactive teacher → 401) |
| CSRF on teacher writes | `X-AM-CSRF` header token bound to the session | `CsrfTest` (missing/wrong header → 403) |
| Password guessing | rate limit per username and IP, generic errors, dummy verify | `LoginRateLimitTest`, `LoginEnumerationTest` |
| ICS token guessing / reuse after regenerate | 256-bit token, hash lookup, revocation | `CalendarTokenTest` (invalid, revoked; other teacher's lessons absent) |
| Cached teacher data served to someone else | no teacher data in HTML; `Cache-Control: no-store, private` on teacher REST and ICS | `NoStoreHeadersTest` |
| SQL injection | `$wpdb->prepare()` everywhere; table names only from code | PHPCS WordPress ruleset + review |
| XSS | escape on output (`esc_html` etc.) in admin; the PWA renders data with `textContent`, never `innerHTML` | PHPCS + JS review |
| Sensitive data in logs | audit metadata whitelist; never raw tokens/passwords | `AuditLogRedactionTest` |

## Other rules

- All input validated by REST `args` schemas (type, enum, format) plus service-level checks.
- HTTPS required: the login and ICS routes refuse plain HTTP (`is_ssl()`), except when a local-test flag is set.
- Teacher routes and the ICS route send `X-Robots-Tag: noindex`.
- Minimum personal data (see [16-privacy.md](16-privacy.md)).
- Audit log for security events: login lockout, password change/reset, session revocation, ICS token regeneration, payroll unlock.
