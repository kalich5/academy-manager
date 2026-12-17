# Calendar Subscription — iCal / ICS

## Goal

Each teacher can subscribe to their own Academy Manager calendar from Apple Calendar, Google Calendar, Outlook, or another RFC 5545-compatible calendar application.

## Personal private feed

Each teacher receives a unique private ICS subscription URL.

Example:

`/academy-manager/calendar/ics/<random-secret-token>.ics`

The token is a bearer secret and must be cryptographically random, sufficiently long, revocable, and regenerable.

Requirements:
- never use a predictable teacher ID in the public feed URL
- regenerate immediately invalidates the old token
- do not log raw tokens
- feed identity is derived from the token, never from an arbitrary `teacher_id`
- only the token owner's authorized lessons are returned
- invalid/revoked tokens must not reveal whether a teacher exists

Prefer a dedicated calendar feed table for future extensibility:
- id
- teacher_id
- token_hash
- active
- created_at
- last_used_at
- revoked_at

## Feed content

Use concrete lesson records, not recurring schedule rules.

Include:
- normal lessons
- individually moved lessons
- approved substitutions
- makeup lessons
- future changes
- cancellations according to the configured cancellation policy

Every lesson must have a stable iCalendar UID based on the internal lesson identity, so calendar clients update an existing event rather than create duplicates.

Use valid RFC 5545 fields such as:
- UID
- DTSTAMP
- DTSTART
- DTEND
- SUMMARY
- DESCRIPTION where appropriate
- STATUS when appropriate
- timezone information

Escape commas, semicolons, backslashes and line breaks correctly and fold long lines according to RFC 5545.

## Substitutions

The calendar represents the teacher's current teaching obligations.

After an approved substitution:
- the substitute teacher receives the lesson in their feed
- the original teacher no longer receives it as an active teaching obligation, according to the cancellation/update policy
- the database retains `scheduled_teacher_id` and `actual_teacher_id`

Rejected substitutions must not change calendar ownership.

## Cancellations

Distinguish:
1. no lesson because of holiday/vacation/closure
2. an existing lesson that was cancelled
3. an existing lesson that was moved
4. a lesson that has a makeup/replacement

For already-published events, prefer stable UID + iCalendar update semantics, including `STATUS:CANCELLED` where appropriate, so clients can remove/update the existing event reliably.

## Holidays and vacations

No lesson event is generated for public holidays, school vacations or configured no-teaching days.

Do not create artificial cancellation events for days where no lesson exists.

## Timezone and DST

Use the configured WordPress/site timezone and correct iCalendar timezone semantics.

A recurring local lesson at 16:00 must remain 16:00 local time across daylight-saving changes.

Never rely blindly on the server timezone.

## PWA

Teacher PWA must provide:
- Můj kalendář
- subscription status
- copy subscription link
- regenerate/revoke link
- short Apple Calendar instructions
- short Google Calendar instructions
- short Outlook instructions

All text must be localized for:
- cs
- pl
- sk
- de
- en

## Privacy

The feed URL itself is a secret. Treat it as sensitive:
- HTTPS only
- no raw token logging
- appropriate cache headers
- avoid unnecessary personal data
- no public indexing where applicable

Student names in SUMMARY/DESCRIPTION must be limited to the minimum necessary for the teacher's work.

## Performance

Support ETag/Last-Modified and sensible caching where safe. Avoid expensive regeneration on every request when possible, while ensuring calendar changes become visible within a reasonable cache window.

## Future extensibility

Architecture should allow future:
- student/parent calendars
- multiple feed types
- filtered feeds
- downloadable `.ics`
- calendar categories/colors
- additional providers

Parent calendars are not V1.

## Implemented (V1)

- Feed `GET /wp-json/academy-manager/v1/calendar/{token}.ics` (public route, the 64-hex token is the only credential). Only the SHA-256 hash of the token is stored; the token itself is kept encrypted (AES-256-GCM, key from the site's auth salt) so the PWA can show the link again. Unknown or revoked tokens give 404; `ETag` / `304`, `Cache-Control: private, no-cache`.
- Content: lessons where the teacher is the actual or the scheduled teacher, 90 days back to the generation horizon, in the teacher's language. UID `lesson-{id}@{host}`, `SEQUENCE` grows with changes, times in UTC converted from Europe/Zurich local time (DST-safe). A lesson handed to a substitute stays in the original teacher's feed as `STATUS:CANCELLED` "Covered by a substitute"; cancelled lessons appear cancelled when `ics_show_cancelled` is on. Only the student's first name and surname initial.
- Teacher: `GET /me/calendar-feed`, `POST /me/calendar-feed/regenerate` (old link stops at once), `POST /me/calendar-feed/revoke`. PWA `#/calendar` with webcal link, copy, regenerate, revoke and Apple/Google/Outlook steps.
- Admin: `POST /admin/teachers/{id}/calendar-feed/revoke`; deactivating a teacher also revokes the feed. `src/Calendar/Ics.php` writes RFC 5545 text (escaping, 75-octet folding, CRLF).
