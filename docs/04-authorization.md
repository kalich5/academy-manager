# Authorization and REST API

Status: Phase 0 design.

## Principles

- Every route has a real `permission_callback`. Only `auth/login` and the ICS route use an open callback, because they authenticate inside the handler.
- Teacher identity comes **only** from the session, never from a request parameter. Teacher routes have no `teacher_id` parameter at all.
- Object-level checks run in the service layer (`Authorization\Policy`), not only in the route, e.g. "lesson 42 belongs to the current teacher". Failure → `404` for objects the teacher may not know exist (no enumeration), `403` for known-but-forbidden actions.
- Queries are scoped in SQL (`WHERE actual_teacher_id = %d`); the API never returns all rows for the client to filter.
- Responses use explicit field lists, so payroll/rate fields can never leak into teacher responses.

## What a teacher may see

| Data | Rule |
|---|---|
| Lessons | `actual_teacher_id = me`. Lessons where `scheduled_teacher_id = me` but taught by a substitute: visible as "covered by substitute" (status only), per open question Q3. |
| Students | first + last name of students with a valid assignment to me, or in one of my lessons |
| Requests | `teacher_id = me` |
| Notifications | `recipient_type = teacher AND recipient_id = me` |
| Notes | notes on lessons I may see; I may edit only my own notes |
| Other teachers | for the substitute picker: id + display name of active teachers only |
| Own monthly report with amounts, own current rates | yes, only their own (UX handoff decision 1) |
| Other teachers' reports/rates, payroll closing/export, audit log, settings | never |

## Endpoints (`/wp-json/academy-manager/v1`)

### Public / special
| Method | Route | Auth |
|---|---|---|
| POST | `/auth/login` | none (rate-limited) |
| POST | `/auth/logout` | session + CSRF |
| GET | `/calendar/{token}.ics` | ICS token |
| GET | `/i18n/{locale}` | none: only the PWA's own UI texts, needed before login |

### Teacher (session; CSRF on writes)
| Method | Route | Purpose |
|---|---|---|
| GET | `/me` | profile, locale, CSRF token |
| PATCH | `/me` | change password (current password required) |
| GET | `/me/lessons?from&to` | my lessons in range |
| GET | `/me/lessons/{id}` | detail (object check) |
| POST | `/me/lessons/{id}/attendance` | `completed` / `not_attended` + reason |
| PUT | `/me/lessons/{id}/note` | create/update my note |
| GET | `/me/students` | my students |
| GET | `/me/requests` | my requests |
| POST | `/me/requests` | new request (a substitution needs a lesson I teach) |
| POST | `/me/requests/{id}/cancel` | withdraw my open request |
| GET | `/me/notifications` | my notifications |
| POST | `/me/notifications/{id}/read` | mark read |
| GET | `/me/teachers` | substitute picker list |
| GET | `/me/calendar-feed` | feed status (+ URL if Q1 allows) |
| POST | `/me/calendar-feed/regenerate` | revoke old token, issue new |

Attendance rules: only the actual teacher; only for lessons that have started (local time); not in a locked payroll period.

### Admin (`manage_options` + WP REST nonce)
Implemented (Phase 3, `src/REST/AdminController.php`): `GET/POST /admin/teachers`, `PATCH /admin/teachers/{id}`, `POST /admin/teachers/{id}/password`, `GET/POST /admin/students`, `PATCH /admin/students/{id}`, `GET/POST /admin/assignments`, `PATCH /admin/assignments/{id}` (end date only). Phase 4: `GET/POST /admin/schedules`, `PATCH /admin/schedules/{id}` (valid_to, is_active), `GET/POST /admin/no-teaching-days`, `DELETE /admin/no-teaching-days/{id}`, `POST /admin/generation/run`, `GET /admin/generation-issues`. Phase 5: `GET/POST /admin/lessons` (one-off/trial), `PATCH /admin/lessons/{id}` (move one occurrence; status + reason + source), `GET /admin/cancellation-reasons`, `PATCH /admin/cancellation-reasons/{id}` (payroll_rule, is_active). Teacher side: `PATCH /me` (password and/or `locale`), `GET /me/students`, `GET /me/lessons`, `GET /me/lessons/{id}` (adds the teacher's own `previous_notes` for that student), `POST /me/lessons/{id}/attendance`, `PUT /me/lessons/{id}/note`, `GET /me/cancellation-reasons`. Phase 6: admin `POST /admin/lessons/{id}/makeup`, `GET /admin/requests`, `POST /admin/requests/{id}/approve`, `POST /admin/requests/{id}/reject`; teacher `GET /me/colleagues` (names only), `GET/POST /me/requests`, `POST /me/requests/{id}/withdraw`. Phase 8: admin `GET /admin/rates?date`, `GET/POST /admin/teachers/{id}/rates`, `GET/POST /admin/semesters`, `GET /admin/students/status`, `GET/POST /admin/students/{id}/packages`, `POST /admin/lessons/{id}/payroll` (decide an absence), `GET /admin/payroll/{YYYY-MM}`, `GET /admin/payroll/{YYYY-MM}/teachers/{id}`, `POST /admin/payroll/{YYYY-MM}/close`, `POST /admin/payroll/{YYYY-MM}/unlock`, `GET /admin/payroll/{YYYY-MM}/export` (CSV of a closed month); teacher `GET /me/hours?month` (own lines, amounts and own rate only) and `status` (makeups, prepaid; no amounts) on `GET /me/students`. Phase 9–10: admin `GET /admin/overview`, `GET/PATCH /admin/settings`, `GET /admin/audit-log?page&entity_type&entity_id&action`, `GET /admin/notifications`, `POST /admin/notifications/read`, `POST /admin/teachers/{id}/sessions/revoke`, `POST /admin/teachers/{id}/calendar-feed/revoke`, `GET /admin/payroll/{YYYY-MM}/export?format=csv|xlsx&teacher_id` (whole closed month, or one teacher's decided lines); teacher `GET /me/notifications`, `POST /me/notifications/read`, `GET /me/calendar-feed`, `POST /me/calendar-feed/regenerate`, `POST /me/calendar-feed/revoke`; public `GET /calendar/{token}.ics`. WP admin screens (`src/Admin/Menu.php`, `assets/admin/admin.js`) use only these routes with the `wp_rest` nonce and `manage_options`.

Planned: `/admin/audit-log`, `/admin/settings`, `/admin/teachers/{id}/sessions` (revoke).

Admin pages may call services directly instead of these routes; either way the same policy and validation code runs.

## Never allowed to a teacher

Approving any request (including their own substitution), changing `actual_teacher_id`, changing assignments or schedules, moving lessons, any payroll/rate access, any admin route. Each has a security regression test ([15-security.md](15-security.md)).
