# Teacher Requests

Generic request system for substitutions, lesson issues, schedule changes and other admin requests.

## Implemented (phase 6)

Table `requests`. Types: `substitution`, `cancel_reschedule` (both need a lesson), `lesson_issue`, `schedule_change`, `other` (lesson optional). Statuses: `requested` → `approved` | `rejected` (admin) | `cancelled` (teacher withdrew, `POST /me/requests/{id}/withdraw`). Resolving is atomic (`WHERE status = 'requested'`), so a request is resolved once.

Teachers list only their own requests (`GET /me/requests`, no admin ids); a foreign request id answers 404. Admin: `GET /admin/requests?status=`. Every create, withdrawal and resolution is audited.
