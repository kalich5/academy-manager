# Notifications

Prepare in-app notifications and future Web Push/email. Use recipient language.

## Implemented (phase 9)

- Table `notifications` (recipient `teacher`/`admin`, event, JSON params, read_at). `NotificationService::notify()` stores events; texts are rendered when read, in the reader's language, so a teacher who switches language sees old notifications in the new one.
- Events: `request_created` (to admin; also an email to the site admin email when the setting `notify_admin_email` is on, with a link to the requests screen, no student surname), `request_approved` / `request_rejected` (to the requester), `lesson_assigned` (to the substitute or the teacher of a new makeup), `lesson_changed` / `lesson_cancelled` (admin moved or cancelled a lesson), `schedule_changed` (new or ended regular lesson).
- Teacher: `GET /me/notifications` (own only, last 50, unread count), `POST /me/notifications/read` (optional `id`). PWA Today shows a card with the unread count, `#/notifications` lists them and marks them read.
- Admin: `GET /admin/notifications`, `POST /admin/notifications/read`; the WP admin Overview shows them.
- Not in V1: Web Push, emails to teachers.
